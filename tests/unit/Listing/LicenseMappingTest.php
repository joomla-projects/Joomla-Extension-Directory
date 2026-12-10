<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Listing;

use Jed\Component\Jed\Site\Model\NewextensionModel;
use PHPUnit\Framework\TestCase;

/**
 * A manifest's free-text <license> mapped onto the listing form's licence options.
 *
 * @since 4.0.0
 */
final class LicenseMappingTest extends TestCase
{
    public static function licences(): array
    {
        return [
            'Joomla header'     => ['GNU General Public License version 2 or later; see LICENSE.txt', 'GPLv2 or later'],
            'short form'        => ['GPLv2 or later', 'GPLv2 or later'],
            'SPDX'              => ['GPL-2.0+', 'GPLv2 or later'],
            'GPL v2 only'       => ['GNU/GPL version 2', ''],
            'GPL v3'            => ['GNU GPL v3', ''],
            'Lesser'            => ['GNU Lesser General Public License v2.1 or later', 'LGPL'],
            'LGPL'              => ['LGPL', 'LGPL'],
            'Affero'            => ['GNU Affero General Public License', 'AGPL'],
            'not a GPL licence' => ['MIT', ''],
            'empty'             => ['', ''],
        ];
    }

    /**
     * @dataProvider licences
     */
    public function testLicenceIsMapped(string $manifest, string $expected): void
    {
        $this->assertSame($expected, NewextensionModel::mapLicense($manifest));
    }
}
