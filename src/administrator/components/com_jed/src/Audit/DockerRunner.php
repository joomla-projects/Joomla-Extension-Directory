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

/**
 * Runs the `jed-audit` Docker image against one job's input/output workspace.
 *
 * The container is started with `--network none`: it unzips and statically
 * analyzes untrusted third-party extension code, and everything it needs
 * (jorobo, phpstan, a Joomla core copy) is baked into the image at build time, so
 * no runtime network access is required or permitted.
 *
 * @since 4.0.0
 */
class DockerRunner
{
    /**
     * Resource limits for one audit container.
     *
     * @since 4.0.0
     */
    public const MEMORY    = '2g';
    public const CPUS      = '2';
    public const PIDS      = '512';
    public const WORK_SIZE = '1500m';

    /**
     * The container engines the audit may run, by file name.
     *
     * @since __DEPLOY_VERSION__
     */
    public const ALLOWED_BINARIES = ['docker', 'podman'];

    /**
     * The binary to run for a configured value: "docker", "podman", or the absolute path of an
     * existing executable file called docker or podman. Anything else falls back to "docker"
     * (looked up on the PATH), so the option cannot be used to run an arbitrary program.
     *
     * @param string $configured The `docker_binary_path` option.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    public static function resolveBinary(string $configured): string
    {
        $configured = trim($configured);

        if (\in_array($configured, self::ALLOWED_BINARIES, true)) {
            return $configured;
        }

        $normalised = str_replace('\\', '/', $configured);
        $isAbsolute = str_starts_with($normalised, '/') || preg_match('#^[A-Za-z]:/#', $normalised) === 1;
        $name       = preg_replace('/\.exe$/', '', strtolower(basename($normalised)));

        if (
            $isAbsolute
            && !\in_array('..', explode('/', $normalised), true)
            && \in_array($name, self::ALLOWED_BINARIES, true)
            && is_file($configured)
            && is_executable($configured)
        ) {
            return $configured;
        }

        return 'docker';
    }

    /**
     * The `uid:gid` the container runs as; empty to leave it to the image.
     *
     * @since __DEPLOY_VERSION__
     */
    private readonly string $containerUser;

    /**
     * @param ProcessRunner $processRunner  Runs the `docker` CLI.
     * @param string        $dockerBinary   Path to the docker binary.
     * @param string        $image          The audit image tag.
     * @param string|null   $containerUser  `uid:gid` to run the container as. Null: the user this
     *                                      PHP process runs as, where that can be found out.
     *
     * @since 4.0.0
     */
    public function __construct(
        private readonly ProcessRunner $processRunner,
        private readonly string $dockerBinary = 'docker',
        private readonly string $image = 'jed-audit:latest',
        ?string $containerUser = null
    ) {
        $this->containerUser = $containerUser ?? self::hostUser();
    }

    /**
     * The `uid:gid` of the user this PHP process runs as (the web or CLI user), so that whatever
     * the container writes to the output folder belongs to that user and can be deleted by it.
     * Empty when it cannot be found out (no posix extension, e.g. on Windows) or when PHP runs
     * as root, where a container user would gain nothing.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    public static function hostUser(): string
    {
        if (!\function_exists('posix_geteuid') || !\function_exists('posix_getegid')) {
            return '';
        }

        $uid = posix_geteuid();

        return $uid === 0 ? '' : $uid . ':' . posix_getegid();
    }

    /**
     * Run the audit container.
     *
     * @param string $inputDir       Host directory bind-mounted read-only at /audit/input (must contain extension.zip).
     * @param string $outputDir      Host directory bind-mounted read-write at /audit/output.
     * @param int    $timeoutSeconds Maximum time to allow the container to run.
     *
     * @return ProcessResult
     *
     * @since 4.0.0
     */
    public function runAuditContainer(string $inputDir, string $outputDir, int $timeoutSeconds = 900): ProcessResult
    {
        $command = [
            $this->dockerBinary,
            'run',
            '--rm',
            '--network', 'none',
            // The package is untrusted code: bound what it can take from the host and what it can
            // do inside the container. The working copy lives on a size-capped tmpfs, so an archive
            // that expands past it fails inside the container instead of filling the host disk.
            '--memory', self::MEMORY,
            '--memory-swap', self::MEMORY,
            '--cpus', self::CPUS,
            '--pids-limit', self::PIDS,
            '--cap-drop', 'ALL',
            '--security-opt', 'no-new-privileges',
            '--read-only',
            '--tmpfs', '/audit/work:rw,exec,nosuid,size=' . self::WORK_SIZE,
            '--tmpfs', '/tmp:rw,nosuid,size=256m',
            '-v', $inputDir . ':/audit/input:ro',
            '-v', $outputDir . ':/audit/output',
        ];

        if ($this->containerUser !== '') {
            // Files the container leaves behind must be deletable by the host process afterwards.
            array_push($command, '--user', $this->containerUser, '-e', 'HOME=/tmp');
        }

        $command[] = $this->image;

        return $this->processRunner->run($command, null, $timeoutSeconds);
    }
}
