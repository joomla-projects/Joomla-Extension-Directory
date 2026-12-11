<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Parser;

use Jed\Component\Jed\Administrator\Parser\Github;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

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
}
