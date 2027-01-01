<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Listing;

use Jed\Component\Jed\Administrator\Traits\ExtensionUtilities;
use PHPUnit\Framework\TestCase;

/**
 * Site submissions only use published com_jed categories.
 *
 * @since __DEPLOY_VERSION__
 */
final class SiteCategoryValidationTest extends TestCase
{
    private function allowed(array $posted, array $allowed): array
    {
        $holder = new class () {
            use ExtensionUtilities;
        };

        return $holder::allowedCategoryIds($posted, $allowed);
    }

    public function testOnlyAllowedIdsAreKeptOnceInPostedOrder(): void
    {
        $this->assertSame([12, 9], $this->allowed(['12', 99, '9', 12, 0, 'x', -3], [9, 12, 15]));
    }

    public function testNothingAllowedKeepsNothing(): void
    {
        $this->assertSame([], $this->allowed([1, 2, 3], []));
    }

    public function testBothSiteSavesCheckTheCategoriesBeforeWriting(): void
    {
        $root = \dirname(__DIR__, 3) . '/src/components/com_jed/src/Model/';

        $edit = (string) file_get_contents($root . 'ExtensionformModel.php');
        $this->assertMatchesRegularExpression('/\$this->withPublishedCategories\(\$data\);.*?->storeCategories\(/s', $edit);

        $new = (string) file_get_contents($root . 'NewextensionModel.php');
        $this->assertMatchesRegularExpression('/\$this->withPublishedCategories\(\$data\);\s*\$extensionId = \$this->createExtension\(\$data\);/', $new);
    }
}
