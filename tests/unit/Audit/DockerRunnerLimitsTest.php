<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Audit;

use Jed\Component\Jed\Administrator\Audit\DockerRunner;
use Jed\Component\Jed\Administrator\Audit\ProcessResult;
use Jed\Component\Jed\Administrator\Audit\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * The audit container runs untrusted third-party code. Whatever else changes, its command line
 * has to keep it off the network, bounded in memory, processes and working space, and without
 * privileges.
 *
 * @since 4.0.0
 */
final class DockerRunnerLimitsTest extends TestCase
{
    /**
     * @return string[] The command the runner handed to the process runner.
     */
    private function commandUsed(?string $containerUser = null): array
    {
        $captured = [];
        $process  = $this->createMock(ProcessRunner::class);
        $process->method('run')->willReturnCallback(function (array $command) use (&$captured) {
            $captured = $command;

            return new ProcessResult(0, '', '');
        });

        (new DockerRunner($process, containerUser: $containerUser))->runAuditContainer('/in', '/out');

        return $captured;
    }

    /**
     * The value that follows a flag in the command.
     */
    private function valueOf(array $command, string $flag): ?string
    {
        $index = array_search($flag, $command, true);

        return $index === false ? null : ($command[$index + 1] ?? null);
    }

    public function testTheContainerHasNoNetworkAndIsCappedInMemoryProcessesAndCpu(): void
    {
        $command = $this->commandUsed();

        $this->assertSame('none', $this->valueOf($command, '--network'));
        $this->assertSame(DockerRunner::MEMORY, $this->valueOf($command, '--memory'));
        $this->assertSame(DockerRunner::MEMORY, $this->valueOf($command, '--memory-swap'), 'swap must not extend the memory limit');
        $this->assertSame(DockerRunner::PIDS, $this->valueOf($command, '--pids-limit'));
        $this->assertSame(DockerRunner::CPUS, $this->valueOf($command, '--cpus'));
    }

    public function testTheContainerHasNoPrivilegesAndAReadOnlyFilesystem(): void
    {
        $command = $this->commandUsed();

        $this->assertSame('ALL', $this->valueOf($command, '--cap-drop'));
        $this->assertSame('no-new-privileges', $this->valueOf($command, '--security-opt'));
        $this->assertContains('--read-only', $command);
    }

    public function testTheWorkingCopyLivesOnASizeCappedTmpfsSmallerThanTheMemoryLimit(): void
    {
        $command = $this->commandUsed();
        $tmpfs   = array_values(array_filter($command, static fn ($part) => str_starts_with((string) $part, '/audit/work:')));

        $this->assertCount(1, $tmpfs);
        $this->assertStringContainsString('size=' . DockerRunner::WORK_SIZE, $tmpfs[0]);

        // A tmpfs is charged to the container's memory: a cap above the memory limit would end in
        // the OOM killer instead of a plain "disk full" failure.
        $toMegabytes = static fn (string $size): int => (int) $size * (str_ends_with($size, 'g') ? 1024 : 1);

        $this->assertLessThan($toMegabytes(DockerRunner::MEMORY), $toMegabytes(DockerRunner::WORK_SIZE));
    }

    public function testTheContainerRunsAsTheGivenUserSoItsFilesCanBeDeleted(): void
    {
        $command = $this->commandUsed('33:33');

        $this->assertSame('33:33', $this->valueOf($command, '--user'));
        $this->assertSame('jed-audit:latest', end($command), 'the image comes after all options');
    }

    public function testWithoutAKnownUserNoUserOptionIsPassed(): void
    {
        $command = $this->commandUsed('');

        $this->assertNotContains('--user', $command);
        $this->assertSame('jed-audit:latest', end($command));
    }

    public function testOnlyDockerOrPodmanCanBeConfiguredAsTheBinary(): void
    {
        $dir  = sys_get_temp_dir() . '/jed-docker-test-' . bin2hex(random_bytes(6));
        $ext  = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
        $good = $dir . '/docker' . $ext;
        $bad  = $dir . '/evil' . $ext;
        mkdir($dir);
        // Windows only reports real executables as executable: copy the PHP binary there.
        copy(DIRECTORY_SEPARATOR === '\\' ? PHP_BINARY : __FILE__, $good);
        copy(DIRECTORY_SEPARATOR === '\\' ? PHP_BINARY : __FILE__, $bad);
        chmod($good, 0755);
        chmod($bad, 0755);

        try {
            $this->assertSame('docker', DockerRunner::resolveBinary('docker'));
            $this->assertSame('podman', DockerRunner::resolveBinary(' podman '));
            $this->assertSame($good, DockerRunner::resolveBinary($good));

            $this->assertSame('docker', DockerRunner::resolveBinary($bad), 'another program');
            $this->assertSame('docker', DockerRunner::resolveBinary('sh'), 'a bare name other than docker/podman');
            $this->assertSame('docker', DockerRunner::resolveBinary('bin/docker'), 'a relative path');
            $this->assertSame('docker', DockerRunner::resolveBinary($dir . '/missing/docker'), 'a file that does not exist');
            $this->assertSame('docker', DockerRunner::resolveBinary($dir . '/../' . basename($dir) . '/docker' . $ext), 'a path with ..');
            $this->assertSame('docker', DockerRunner::resolveBinary(''));
        } finally {
            unlink($good);
            unlink($bad);
            rmdir($dir);
        }
    }
}
