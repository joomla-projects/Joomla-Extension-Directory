<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;

/**
 * The listing the front-end extension form saves to is the one it was opened for.
 *
 * `com_jed.edit.extension.id` holds that listing. Only the extension form (and the new-listing
 * flow that hands over to it) may write the key; the review form and the listing page keep their
 * own. And the save compares the id the form posts with the held one, so a key changed in the
 * meantime is refused rather than followed.
 *
 * The models need a session and a database, so their source is asserted, as in
 * ReviewformModelSaveTest.
 *
 * @since __DEPLOY_VERSION__
 */
final class ExtensionformSessionKeyTest extends TestCase
{
    private function source(string $file): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3) . '/src/components/com_jed/' . $file);
    }

    public function testOnlyTheExtensionFormFlowWritesItsKey(): void
    {
        foreach (['src/Model/ReviewformModel.php', 'src/Model/ExtensionModel.php'] as $file) {
            $this->assertStringNotContainsString("'com_jed.edit.extension.id'", $this->source($file), $file);
        }

        $this->assertStringContainsString("setUserState('com_jed.edit.reviewform.extension_id'", $this->source('src/Model/ReviewformModel.php'));
    }

    public function testTheSaveComparesThePostedIdWithTheHeldOne(): void
    {
        $source = $this->source('src/Model/ExtensionformModel.php');
        $start  = strpos($source, 'public function save(array $data): bool');
        $this->assertNotFalse($start);
        $body = substr($source, $start, (int) strpos($source, "\n    }", $start) - $start);

        $this->assertMatchesRegularExpression(
            '/\$extensionId\s*=\s*\(int\) \$app->getUserState\(\x27com_jed\.edit\.extension\.id\x27\);/',
            $body
        );
        $this->assertMatchesRegularExpression(
            '/if \(\(int\) \(\$data\[\x27id\x27\] \?\? 0\) !== \$extensionId\) \{\s*throw/',
            $body
        );
    }

    public function testTheFormPostsTheListingItWasOpenedFor(): void
    {
        $this->assertStringContainsString(
            "task=extensionform.save&id=' . (int) \$this->item->extension_id",
            $this->source('tmpl/extensionform/default.php')
        );
    }
}
