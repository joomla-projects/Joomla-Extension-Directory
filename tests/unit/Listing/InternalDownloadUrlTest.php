<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Listing;

use PHPUnit\Framework\TestCase;

/**
 * `internal_download_url` is the JED's own copy of a package, which the JED Checker prefers over
 * the public download. Only the team sets it: the public forms cannot, and approving a revision
 * never copies it to the live row.
 *
 * The models need a database, a session and an identity, so - as in ReviewformModelSaveTest -
 * their source is read and the guarantees are asserted against it.
 *
 * @since __DEPLOY_VERSION__
 */
final class InternalDownloadUrlTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../src';

    /**
     * The source of one method, from its signature to the next method.
     */
    private function methodBody(string $file, string $signature): string
    {
        $source = (string) file_get_contents(self::ROOT . $file);
        $start  = strpos($source, $signature);

        $this->assertNotFalse($start, $signature . ' not found in ' . $file);

        $next = strpos($source, "\n    public function ", $start + \strlen($signature));

        return $next === false ? substr($source, $start) : substr($source, $start, $next - $start);
    }

    public function testTheSiteFormDropsAPostedValue(): void
    {
        $xml    = simplexml_load_file(self::ROOT . '/components/com_jed/forms/extensionform.xml');
        $fields = $xml->xpath('//field[@name="internal_download_url"]');

        $this->assertNotEmpty($fields);

        foreach ($fields as $field) {
            $this->assertSame('unset', (string) $field['filter']);
        }
    }

    public function testTheSiteEditSaveTakesTheValueFromTheLiveRow(): void
    {
        $body = $this->methodBody('/components/com_jed/src/Model/ExtensionformModel.php', 'public function save(array $data): bool');

        $this->assertMatchesRegularExpression(
            '/\$data\[\x27internal_download_url\x27\]\s*=\s*\(string\)\s*\(\$live->internal_download_url/',
            $body
        );
    }

    public function testTheNewListingSaveDropsTheValue(): void
    {
        $body = $this->methodBody('/components/com_jed/src/Model/NewextensionModel.php', 'public function save(array $data): int');

        $this->assertMatchesRegularExpression('/unset\([^;]*\$data\[\x27internal_download_url\x27\][^;]*\);/', $body);
    }

    public function testApprovingARevisionDoesNotPromoteTheValue(): void
    {
        $body = $this->methodBody(
            '/administrator/components/com_jed/src/Model/ExtensionModel.php',
            'public function approve(int $extensionId, int $historyId): void'
        );

        $this->assertMatchesRegularExpression('/unset\([^;]*\$liveData\[\x27internal_download_url\x27\][^;]*\);/s', $body);
    }
}
