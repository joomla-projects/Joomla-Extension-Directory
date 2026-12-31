<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Parser;

use Jed\Component\Jed\Administrator\Parser\Github;
use Jed\Component\Jed\Administrator\Parser\SafeZip;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Which address of the latest GitHub release becomes the listing's download link.
 *
 * @since 4.0.0
 */
final class GithubReleaseDownloadTest extends TestCase
{
    private function downloadUrl(object $release): string
    {
        $class  = new ReflectionClass(Github::class);
        $parser = $class->newInstanceWithoutConstructor();

        return $class->getMethod('releaseDownloadUrl')->invoke($parser, $release);
    }

    public function testTheZipAssetOfTheReleaseIsPreferred(): void
    {
        $release = (object) [
            'html_url' => 'https://github.com/owner/repo/releases/tag/v1.0.0',
            'assets'   => [
                (object) ['name' => 'checksums.txt', 'browser_download_url' => 'https://github.com/owner/repo/releases/download/v1.0.0/checksums.txt'],
                (object) ['name' => 'mod_probe.zip', 'browser_download_url' => 'https://github.com/owner/repo/releases/download/v1.0.0/mod_probe.zip'],
            ],
        ];

        $this->assertSame('https://github.com/owner/repo/releases/download/v1.0.0/mod_probe.zip', $this->downloadUrl($release));
    }

    public function testWithoutAZipAssetTheReleasePageIsUsed(): void
    {
        $release = (object) ['html_url' => 'https://github.com/owner/repo/releases/tag/v1.0.0', 'assets' => []];

        $this->assertSame('https://github.com/owner/repo/releases/tag/v1.0.0', $this->downloadUrl($release));
    }

    /**
     * Run the private download() against a local file, with a small limit.
     */
    private function download(string $source, int $maxBytes): string
    {
        $class  = new ReflectionClass(Github::class);
        $parser = $class->newInstanceWithoutConstructor();

        return $class->getMethod('download')->invoke($parser, $source, $maxBytes);
    }

    /**
     * The temporary files the downloads left behind.
     *
     * @return array<int, string>
     */
    private function leftovers(): array
    {
        return glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jed_github_*.zip') ?: [];
    }

    public function testADownloadIsCopiedToATemporaryFile(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'jedsrc');
        file_put_contents($source, str_repeat('x', 100));

        try {
            $file = $this->download($source, 100);

            $this->assertFileExists($file);
            $this->assertSame(100, filesize($file));
            unlink($file);
        } finally {
            unlink($source);
        }
    }

    public function testADownloadOverTheLimitIsRefusedAndRemoved(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'jedsrc');
        file_put_contents($source, str_repeat('x', 101));
        $before = $this->leftovers();

        // The refusal is translated; a stub keeps Joomla from building a real language.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $previous          = Factory::$language;
        Factory::$language = $language;

        try {
            $this->download($source, 100);
            $this->fail('a download over the limit must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('COM_JED_PARSER_GITHUB_TOO_LARGE', $e->getMessage());
            $this->assertSame($before, $this->leftovers(), 'the partial download must be removed');
        } finally {
            Factory::$language = $previous;
            unlink($source);
        }
    }

    public function testTheDownloadLimitIsBelowTheExtractionLimit(): void
    {
        $this->assertLessThan(SafeZip::MAX_BYTES, Github::MAX_DOWNLOAD_BYTES);
    }
}
