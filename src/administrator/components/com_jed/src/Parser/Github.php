<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Parser;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Joomla\Github\Github as GithubClient;
use Joomla\Registry\Registry;
use Joomla\CMS\Language\Text;
use RuntimeException;
use SimpleXMLElement;

/**
 * Parser that reads a Joomla extension manifest from the latest GitHub release.
 *
 * @since 4.0.0
 */
class Github extends Parser
{
    private string $repositoryUrl = '';

    private string $downloadUrl = '';

    private SimpleXMLElement $xml;

    private string $tempDir;

    /**
     * @param string $url      GitHub repository URL (e.g. https://github.com/owner/repo)
     * @param Registry|null $options Optional options passed to the GitHub client (e.g. token)
     *
     * @throws RuntimeException
     * @since  4.0.0
     */
    public function __construct(string $url, ?Registry $options = null)
    {
        ['owner' => $owner, 'repo' => $repo] = $this->parseGithubUrl($url);

        $client  = new GithubClient($options ?? new Registry());
        $release = $client->repositories->releases->getLatest($owner, $repo);

        if (empty($release->zipball_url)) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_NO_RELEASE', $owner, $repo));
        }

        $this->repositoryUrl = 'https://github.com/' . $owner . '/' . $repo;
        $this->downloadUrl   = $this->releaseDownloadUrl($release);

        $zipFile = $this->download($release->zipball_url);

        try {
            $this->tempDir = $this->extract($zipFile);
        } finally {
            @unlink($zipFile);
        }

        try {
            $this->loadManifest($this->tempDir);
        } catch (\Throwable $e) {
            // See Parser\File: a throwing constructor never reaches __destruct().
            $this->removeDirectory($this->tempDir);

            throw $e;
        }
    }

    public function __destruct()
    {
        if (!empty($this->tempDir) && is_dir($this->tempDir)) {
            $this->removeDirectory($this->tempDir);
        }
    }

    public function getOwner(): string
    {
        return (string) $this->xml->author;
    }

    public function getName(): string
    {
        return (string) $this->xml->name;
    }

    public function getChangelogUrl(): string
    {
        return (string) $this->xml->changelogurl;
    }

    public function getUpdateServerUrl(): string
    {
        return (string) ($this->xml->updateservers->server[0] ?? '');
    }

    public function getVersion(): string
    {
        return (string) $this->xml->version;
    }

    public function getAuthorUrl(): string
    {
        return (string) $this->xml->authorUrl;
    }

    public function getAuthorEmail(): string
    {
        return (string) $this->xml->authorEmail;
    }

    /**
     * The repository the data was read from.
     *
     * @since 4.0.0
     */
    public function getRepositoryUrl(): string
    {
        return $this->repositoryUrl;
    }

    /**
     * The latest release's own .zip asset, else its release page (the source zipball is not a package).
     *
     * @since 4.0.0
     */
    public function getDownloadUrl(): string
    {
        return $this->downloadUrl;
    }

    public function getLicense(): string
    {
        return trim((string) $this->xml->license);
    }

    public function getDescription(): string
    {
        return trim((string) $this->xml->description);
    }

    public function getExtensionTypes(): array
    {
        $types = [];

        if (isset($this->xml->files->file)) {
            foreach ($this->xml->files->file as $file) {
                $type = (string) ($file['type'] ?? '');

                if ($type !== '') {
                    $types[] = $type;
                }
            }
        }

        if (empty($types)) {
            $rootType = (string) ($this->xml['type'] ?? '');

            if ($rootType !== '') {
                $types[] = $rootType;
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @return array{owner: string, repo: string}
     * @throws RuntimeException
     */
    private function releaseDownloadUrl(object $release): string
    {
        foreach ((array) ($release->assets ?? []) as $asset) {
            if (str_ends_with(strtolower((string) ($asset->name ?? '')), '.zip') && !empty($asset->browser_download_url)) {
                return (string) $asset->browser_download_url;
            }
        }

        return (string) ($release->html_url ?? '');
    }

    private function parseGithubUrl(string $url): array
    {
        $path  = parse_url($url, PHP_URL_PATH) ?? '';
        $parts = array_values(array_filter(explode('/', $path)));

        if (\count($parts) < 2) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_URL_INVALID', $url));
        }

        return ['owner' => $parts[0], 'repo' => $parts[1]];
    }

    /**
     * The largest release zip that is downloaded, in bytes (50 MiB).
     *
     * Far below SafeZip::MAX_BYTES, which limits what an archive may *expand* to: this is what one
     * logged-in request may make the server fetch. A Joomla extension package is a few MB; a
     * release larger than this is not one the detection needs to read.
     *
     * @since __DEPLOY_VERSION__
     */
    public const MAX_DOWNLOAD_BYTES = 52428800;

    /**
     * Downloads a URL to a temporary zip file and returns the file path.
     *
     * Copied to disk in chunks, never read into memory as a whole, and stopped one byte past the
     * limit.
     *
     * @param string $zipUrl   The address of the zip.
     * @param int    $maxBytes The largest download accepted.
     *
     * @return string
     *
     * @throws RuntimeException
     */
    private function download(string $zipUrl, int $maxBytes = self::MAX_DOWNLOAD_BYTES): string
    {
        $context = stream_context_create([
            'http' => [
                'follow_location' => 1,
                'max_redirects'   => 10,
                'timeout'         => 30,
                'user_agent'      => 'Joomla-JED/1.0',
            ],
        ]);

        $handle = @fopen($zipUrl, 'rb', false, $context);

        if ($handle === false) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_DOWNLOAD_FAILED', $zipUrl));
        }

        $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jed_github_' . bin2hex(random_bytes(8)) . '.zip';
        $out     = @fopen($tmpFile, 'wb');

        if ($out === false) {
            fclose($handle);

            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_DOWNLOAD_FAILED', $zipUrl));
        }

        // One byte past the limit is enough to know the release is too large.
        $copied = stream_copy_to_stream($handle, $out, $maxBytes + 1);

        fclose($handle);
        fclose($out);

        if ($copied === false) {
            @unlink($tmpFile);

            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_DOWNLOAD_FAILED', $zipUrl));
        }

        if ($copied > $maxBytes) {
            @unlink($tmpFile);

            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_TOO_LARGE', (int) round($maxBytes / 1048576)));
        }

        return $tmpFile;
    }

    /**
     * Extracts a zip file to a temporary directory and returns the directory path.
     *
     * @throws RuntimeException
     */
    private function extract(string $zipFile): string
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jed_github_' . bin2hex(random_bytes(8));

        // Through SafeZip, never ZipArchive::extractTo(). The archive is whatever a logged-in
        // user uploaded (or whatever a GitHub release contains): extractTo() writes it however
        // large it expands - a few hundred KB of zeros become gigabytes in the temp folder -
        // and this class also named ZipArchive without importing it, so it resolved to
        // Jed\Component\Jed\Administrator\Parser\ZipArchive and every parse died with a fatal
        // "class not found". SafeZip counts what it writes, caps the entries and skips any
        // entry that would land outside the folder; it removes what it wrote when it refuses.
        try {
            SafeZip::extract($zipFile, $tmpDir);
        } catch (RuntimeException $e) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_ZIP_UNREADABLE', basename($zipFile)) . ' ' . $e->getMessage(), 0, $e);
        }

        return $tmpDir;
    }

    /**
     * Extension types in descending order of preference when multiple manifests are found.
     *
     * @var array<string, int>
     */
    private const TYPE_PRIORITY = [
        'package'   => 0,
        'component' => 1,
        'plugin'    => 2,
        'module'    => 3,
        'template'  => 4,
        'file'      => 5,
    ];

    /**
     * Locates and loads the Joomla manifest XML from the given directory.
     *
     * All XML files in the directory tree are searched for valid Joomla manifests. When more
     * than one is found, the manifest is picked according to self::TYPE_PRIORITY, i.e. a package
     * manifest is preferred over a component manifest, a component manifest over a plugin
     * manifest, and so on down to module, template and file manifests.
     *
     * @throws RuntimeException
     */
    private function loadManifest(string $dir): void
    {
        $dir = Path::clean($dir);

        if (!is_dir($dir)) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_GITHUB_SOURCE_MISSING', $dir));
        }

        $xmlFiles = Folder::files($dir, '.xml$', true, true);

        $bestManifest = null;
        $bestPriority = null;

        foreach ($xmlFiles as $file) {
            $manifest = $this->isManifest($file);

            if ($manifest === null) {
                continue;
            }

            $type     = (string) $manifest['type'];
            $priority = self::TYPE_PRIORITY[$type] ?? count(self::TYPE_PRIORITY);

            if ($bestPriority === null || $priority < $bestPriority) {
                $bestManifest = $manifest;
                $bestPriority = $priority;

                if ($priority === 0) {
                    break;
                }
            }
        }

        if ($bestManifest === null) {
            throw new RuntimeException(Text::sprintf('COM_JED_PARSER_NO_MANIFEST', $dir));
        }

        $this->xml = $bestManifest;
    }

    /**
     * Determines whether the given XML file is a valid Joomla installation manifest file.
     */
    private function isManifest(string $file): ?SimpleXMLElement
    {
        $xml = simplexml_load_file($file);

        if ($xml === false || $xml->getName() !== 'extension') {
            return null;
        }

        return $xml;
    }

    private function removeDirectory(string $dir): void
    {
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $file) {
            $file->isDir() ? rmdir($file->getRealPath()) : unlink($file->getRealPath());
        }

        rmdir($dir);
    }
}
