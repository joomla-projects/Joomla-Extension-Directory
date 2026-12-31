<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Migration;

use Jed\Component\Jed\Administrator\Helper\JedmigrateHelper;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The JED3 database name and table prefix come from the component options and go into the
 * migration SQL as identifiers: only plain names are accepted, and they are quoted.
 *
 * @since __DEPLOY_VERSION__
 */
final class SourceTableRewriteTest extends TestCase
{
    private function database(): DatabaseInterface
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnCallback(static fn ($name) => '`' . str_replace('`', '``', $name) . '`');

        return $db;
    }

    public function testSourceTablesBecomeQuotedDatabaseAndTableNames(): void
    {
        $sql = 'INSERT INTO #__jed_tags SELECT t.id, wqyh6_jed_extensions_favoured.x FROM wqyh6_tags t, (wqyh6_ucm_content)';

        $this->assertSame(
            'INSERT INTO #__jed_tags SELECT t.id, `jed3`.`old_jed_extensions_favoured`.x FROM `jed3`.`old_tags` t, (`jed3`.`old_ucm_content`)',
            JedmigrateHelper::rewriteSourceTables($sql, 'wqyh6_', 'jed3', 'old', $this->database())
        );
    }

    /** @dataProvider invalidNames */
    public function testANameThatIsNotAPlainIdentifierIsRefused(string $database, string $prefix): void
    {
        $this->expectException(UnexpectedValueException::class);

        JedmigrateHelper::rewriteSourceTables('SELECT * FROM wqyh6_tags', 'wqyh6_', $database, $prefix, $this->database());
    }

    public static function invalidNames(): array
    {
        return [
            'statement in the database name' => ['jed3; DROP TABLE x; --', 'wqyh6'],
            'quote in the prefix'            => ['jed3', 'a`b'],
            'dot in the database name'       => ['jed3.mysql', 'wqyh6'],
            'space in the prefix'            => ['jed3', 'wq yh6'],
            'empty prefix'                   => ['jed3', ''],
        ];
    }

    public function testPlainNamesAreValid(): void
    {
        $this->assertTrue(JedmigrateHelper::isValidIdentifier('bl_j3_mar22'));
        $this->assertTrue(JedmigrateHelper::isValidIdentifier('wqyh6'));
        $this->assertFalse(JedmigrateHelper::isValidIdentifier("wqyh6\n"));
    }
}
