<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Audit;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use FilesystemIterator;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailTemplate;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\Folder;
use Jed\Component\Jed\Administrator\Url\SafeHttpFetcher;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Orchestrates one `extension.audit` queue job: downloads the extension, runs it
 * through the sandboxed Docker/phpstan/Claude pipeline, persists both reports, and
 * emails them to the extension's developer via the `com_jed.audit_report` mail
 * template.
 *
 * @since 4.0.0
 */
class AuditPipeline
{
    /**
     * Largest extension zip the pipeline will audit (50 MB). One byte more is fetched, so a larger
     * package is refused instead of being audited as its first 50 MB.
     *
     * @since 4.0.0
     */
    public const MAX_ZIP_BYTES = 52428800;

    private readonly SafeHttpFetcher $fetcher;

    /**
     * @param DatabaseInterface    $db                    The database connector object.
     * @param DockerRunner         $dockerRunner          Runs the sandboxed audit container.
     * @param ClaudeAuditor        $claudeAuditor         Runs the Claude security review.
     * @param string               $workspaceRoot         Directory for transient per-job input/output.
     * @param string               $reportsRoot           Directory where persisted reports are written.
     * @param int                  $dockerTimeoutSeconds  Maximum time to allow the audit container to run.
     * @param SafeHttpFetcher|null $fetcher               The guarded ZIP downloader.
     *
     * @since 4.0.0
     */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly DockerRunner $dockerRunner,
        private readonly ClaudeAuditor $claudeAuditor,
        private readonly string $workspaceRoot,
        private readonly string $reportsRoot,
        private readonly int $dockerTimeoutSeconds = 900,
        ?SafeHttpFetcher $fetcher = null
    ) {
        $this->fetcher = $fetcher ?? new SafeHttpFetcher(self::MAX_ZIP_BYTES + 1, 60);
    }

    /**
     * Run the pipeline for one queued audit job.
     *
     * @param object $job The `#__jed_queue_jobs` row (id, extension_id, history_id, payload).
     *
     * @return array{phpstan_report_path: string, claude_report_path: string, docker_exit_code: int}
     *
     * @throws RuntimeException If the extension cannot be loaded or has no download URL.
     *
     * @since 4.0.0
     */
    public function run(object $job): array
    {
        $extensionId = (int) $job->extension_id;
        $extension   = $this->loadExtension($extensionId);

        if ($extension === null) {
            throw new RuntimeException(\sprintf('Extension #%d not found for audit job #%d.', $extensionId, $job->id));
        }

        $payload = $job->payload ? json_decode((string) $job->payload, true) : [];
        $version = $payload['version'] ?? $extension->extension_version;

        // The workspace holds the developer's unpacked source: never somewhere the web server serves.
        $workspaceRoot = rtrim($this->workspaceRoot, '/\\');

        if (!is_dir($workspaceRoot)) {
            Folder::create($workspaceRoot, 0700);
        }

        if (self::isInsideWebRoot($workspaceRoot)) {
            throw new RuntimeException(\sprintf('The audit workspace %s is inside the web root; refusing to unpack an extension there.', $workspaceRoot));
        }

        $jobWorkspace = $workspaceRoot . '/' . (int) $job->id . '-' . bin2hex(random_bytes(8));
        $inputDir     = $jobWorkspace . '/input';
        $outputDir    = $jobWorkspace . '/output';

        Folder::create($inputDir);
        Folder::create($outputDir);

        try {
            $this->downloadExtensionZip((string) $extension->download_url, $inputDir . '/extension.zip');

            $dockerResult = $this->dockerRunner->runAuditContainer($inputDir, $outputDir, $this->dockerTimeoutSeconds);

            $phpstanReportText = is_file($outputDir . '/phpstan.txt')
                ? (string) file_get_contents($outputDir . '/phpstan.txt')
                : trim($dockerResult->stdout . "\n" . $dockerResult->stderr);

            $sourceFiles  = $this->collectSourceFiles($outputDir . '/src');
            $claudeResult = $this->claudeAuditor->audit((string) $extension->name, (string) $version, $sourceFiles, $phpstanReportText);

            // The AI review reads the developer's own code, so it can be steered by it: it is
            // advice for the team, never a verdict, and the report says so at the top.
            $claudeReport = $this->text('COM_JED_AUDIT_CLAUDE_ADVISORY') . "\n\n" . $claudeResult->reportMarkdown;

            $reportDir = rtrim($this->reportsRoot, '/\\') . '/' . $job->id;
            Folder::create($reportDir);
            $this->denyWebAccess(rtrim($this->reportsRoot, '/\\'));

            $phpstanReportPath = $reportDir . '/phpstan.txt';
            file_put_contents($phpstanReportPath, $phpstanReportText);

            $claudeReportPath = $reportDir . '/claude-security-report.md';
            file_put_contents($claudeReportPath, $claudeReport);

            $this->sendReportEmail($extension, (string) $version, $phpstanReportText, $claudeReport);

            return [
                'phpstan_report_path' => $phpstanReportPath,
                'claude_report_path'  => $claudeReportPath,
                'docker_exit_code'    => $dockerResult->exitCode,
            ];
        } finally {
            $this->deleteWorkspace($jobWorkspace, (int) $job->id);
        }
    }

    /**
     * Where the per-job workspaces go by default: the system temp folder, which is outside the
     * web root (Joomla's own tmp folder often is not).
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    public static function defaultWorkspaceRoot(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . '/jed-audit-workspace';
    }

    /**
     * Whether a folder is the site root or lies under it.
     *
     * @param string $path An existing folder.
     *
     * @return boolean
     *
     * @since __DEPLOY_VERSION__
     */
    public static function isInsideWebRoot(string $path): bool
    {
        $real = realpath($path);
        $root = realpath(JPATH_ROOT);

        if ($real === false || $root === false) {
            // Cannot tell: treat it as unsafe.
            return true;
        }

        $normalise = static function (string $dir): string {
            $dir = rtrim(str_replace('\\', '/', $dir), '/') . '/';

            return DIRECTORY_SEPARATOR === '\\' ? strtolower($dir) : $dir;
        };

        return str_starts_with($normalise($real), $normalise($root));
    }

    /**
     * Remove a job's workspace, and log it when that does not work: the folder holds a
     * developer's source and must not stay behind unnoticed.
     *
     * @param string $jobWorkspace The job's workspace folder.
     * @param int    $jobId        The queue job id, for the log.
     *
     * @return boolean  True when the folder is gone.
     *
     * @since __DEPLOY_VERSION__
     */
    private function deleteWorkspace(string $jobWorkspace, int $jobId): bool
    {
        $error = '';

        try {
            Folder::delete($jobWorkspace);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        clearstatcache();

        if (!is_dir($jobWorkspace)) {
            return true;
        }

        Log::add(
            \sprintf('Audit job #%d could not delete its workspace %s; remove it by hand. %s', $jobId, $jobWorkspace, $error),
            Log::ERROR,
            'com_jed'
        );

        return false;
    }

    /**
     * Reports describe unpatched vulnerabilities in third-party extensions: keep the folder
     * out of reach of the web server.
     *
     * @param string $dir The reports root.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function denyWebAccess(string $dir): void
    {
        $rules = [
            '.htaccess'  => "Require all denied\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' . "\n",
        ];

        foreach ($rules as $name => $content) {
            if (!is_file($dir . '/' . $name)) {
                file_put_contents($dir . '/' . $name, $content);
            }
        }
    }

    /**
     * @param int $id The extension id.
     *
     * @return object|null
     *
     * @since 4.0.0
     */
    private function loadExtension(int $id): ?object
    {
        $db = $this->db;

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__jed_extensions'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * @param string $url         The extension zip download URL.
     * @param string $destination The host-side path to save it to.
     *
     * @return void
     *
     * @throws RuntimeException If the URL is empty or the download fails.
     *
     * @since 4.0.0
     */
    private function downloadExtensionZip(string $url, string $destination): void
    {
        if ($url === '') {
            throw new RuntimeException(Text::_('COM_JED_AUDIT_NO_DOWNLOAD_URL'));
        }

        // The URL comes from a developer's own update feed: same guard as every other outbound fetch.
        $result = $this->fetcher->fetch($url);

        if ($result->refused) {
            throw new RuntimeException(\sprintf('Refused to download extension zip: %s', $result->reason));
        }

        if (!$result->isOk()) {
            throw new RuntimeException(\sprintf($this->text('COM_JED_AUDIT_DOWNLOAD_FAILED'), $result->status));
        }

        // The fetcher stops one byte past the cap: a body that long is a larger package, which is
        // refused rather than audited as its first part.
        if (\strlen($result->body) > self::MAX_ZIP_BYTES) {
            throw new RuntimeException(\sprintf($this->text('COM_JED_AUDIT_PACKAGE_TOO_LARGE'), (int) (self::MAX_ZIP_BYTES / 1048576)));
        }

        file_put_contents($destination, $result->body);
    }

    /**
     * A component string, not yet formatted. The audit runs from the queue worker, outside
     * the administrator, so the component's strings are loaded here first.
     *
     * @param string $key The language key.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    private function text(string $key): string
    {
        $language = Factory::getApplication()->getLanguage();
        $language->load('com_jed', JPATH_ADMINISTRATOR . '/components/com_jed');

        return $language->_($key);
    }

    /**
     * Read back the extension source the container copied to /audit/output/src.
     *
     * @param string $sourceDir The host-side path to the container's output/src directory.
     *
     * @return string[] Map of relative file path => file contents.
     *
     * @since 4.0.0
     */
    private function collectSourceFiles(string $sourceDir): array
    {
        if (!is_dir($sourceDir)) {
            return [];
        }

        $files    = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            // A symlink in a developer's zip must never be followed out of the sandbox output.
            if ($file->isLink() || !$file->isFile()) {
                continue;
            }

            $relative          = ltrim(str_replace($sourceDir, '', $file->getPathname()), '/\\');
            $files[$relative]  = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }

    /**
     * Email the combined reports to the extension's developer via the
     * `com_jed.audit_report` mail template. Failures are logged, not thrown, so a
     * mail-transport problem doesn't fail an otherwise-successful audit job.
     *
     * @param object $extension            The live extension row.
     * @param string $version              The audited version.
     * @param string $phpstanReportText    The phpstan report text.
     * @param string $claudeReportMarkdown The Claude security report Markdown.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function sendReportEmail(object $extension, string $version, string $phpstanReportText, string $claudeReportMarkdown): void
    {
        if (empty($extension->developer_email)) {
            return;
        }

        $app      = Factory::getApplication();
        $language = $app->getLanguage()->getTag();

        try {
            $mailer = new MailTemplate('com_jed.audit_report', $language);
            $mailer->addRecipient($extension->developer_email, $extension->name ?: $extension->developer_email);
            $mailer->addTemplateData([
                'sitename'         => $app->get('sitename'),
                'extensionname'    => $extension->name,
                'extensionversion' => $version,
                'phpstanreport'    => $phpstanReportText,
                'claudereport'     => $claudeReportMarkdown,
            ]);
            $mailer->addUnsafeTags(['phpstanreport', 'claudereport']);
            $mailer->send();
        } catch (Throwable $e) {
            Log::add(
                \sprintf('Failed to send audit report email for extension #%d: %s', $extension->id, $e->getMessage()),
                Log::WARNING,
                'com_jed'
            );
        }
    }
}
