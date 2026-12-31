<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Helper;

use PHPUnit\Framework\TestCase;

/**
 * Site moderation of reviews and tickets is decided by com_jed's ACL actions, never by direct
 * membership of the stock groups 7 and 8 (JedHelper::isAdminOrSuperUser()).
 *
 * @since __DEPLOY_VERSION__
 */
final class SiteModerationAclTest extends TestCase
{
    public function testNoSiteCodeAuthorisesByGroupId(): void
    {
        $root  = \dirname(__DIR__, 3) . '/src/components/com_jed';
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'JedHelper.php')) {
                continue;
            }

            if (str_contains((string) file_get_contents($file->getPathname()), 'isAdminOrSuperUser(')) {
                $found[] = substr($file->getPathname(), \strlen($root) + 1);
            }
        }

        $this->assertSame([], $found, 'isAdminOrSuperUser() decides access in these files');
    }

    public function testTheReviewModelAsksTheMatchingAction(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/components/com_jed/src/Model/ReviewModel.php');

        $this->assertStringContainsString("authorise('core.delete', 'com_jed')", $this->body($source, 'public function delete('));
        $this->assertStringContainsString("authorise('core.edit.state', 'com_jed')", $this->body($source, 'public function softDeleteOwn('));
        $this->assertStringContainsString("authorise('core.edit.state', 'com_jed')", $this->body($source, 'public function deleteOwnResponse('));
    }

    private function body(string $source, string $signature): string
    {
        $start = strpos($source, $signature);
        $this->assertNotFalse($start, $signature . ' not found');

        return substr($source, $start, (int) strpos($source, "\n    }", $start) - $start);
    }
}
