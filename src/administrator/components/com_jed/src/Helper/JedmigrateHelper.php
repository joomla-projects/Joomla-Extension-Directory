<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects


use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use UnexpectedValueException;

use function defined;

/**
 * JED Helper
 *
 * @package JED
 * @since   4.0.0
 */
class JedmigrateHelper
{
    /**
     * What a JED3 database name or table prefix may contain: it goes into SQL as an identifier.
     *
     * @since __DEPLOY_VERSION__
     */
    public const IDENTIFIER_PATTERN = '/^[A-Za-z0-9_]+$/D';

    /**
     * Whether a configured JED3 database name or table prefix is acceptable.
     *
     * @param string $name The configured value.
     *
     * @return boolean
     *
     * @since __DEPLOY_VERSION__
     */
    public static function isValidIdentifier(string $name): bool
    {
        return preg_match(self::IDENTIFIER_PATTERN, $name) === 1;
    }

    /**
     * Point every `<placeholder>table` reference in migration SQL at the configured JED3 database
     * and prefix, as quoted identifiers: `database`.`prefix_table`.
     *
     * @param string            $sql         The migration SQL.
     * @param string            $placeholder The table prefix the SQL is written with, e.g. "wqyh6_".
     * @param string            $database    The configured JED3 database name.
     * @param string            $prefix      The configured JED3 table prefix, without the underscore.
     * @param DatabaseInterface $db          For quoting the identifiers.
     *
     * @return string
     *
     * @throws UnexpectedValueException If the database name or prefix is not a plain identifier.
     *
     * @since __DEPLOY_VERSION__
     */
    public static function rewriteSourceTables(string $sql, string $placeholder, string $database, string $prefix, DatabaseInterface $db): string
    {
        if (!self::isValidIdentifier($database) || !self::isValidIdentifier($prefix)) {
            throw new UnexpectedValueException('The JED3 database name and table prefix may contain only letters, digits and underscores.');
        }

        return (string) preg_replace_callback(
            '/(?<![A-Za-z0-9_`.])' . preg_quote($placeholder, '/') . '([A-Za-z0-9_]+)/',
            static fn (array $match): string => $db->quoteName($database) . '.' . $db->quoteName($prefix . '_' . $match[1]),
            $sql
        );
    }

    /**
     * @param $params
     * @param string $sql
     *
     * @since 4.0.0
     */
    public static function doSql($params, string $sql)
    {
        /*$jed3_db_host     = $params->get('jed3_db_host');
        $jed3_db_database_name = $params->get('jed3_db_database_name');
        $jed3_db_user     = $params->get('jed3_db_user');
        $jed3_db_password = $params->get('jed3_db_password');
        $jed3_db_prefix   = $params->get('jed3_db_prefix');*/
        $db = Factory::getContainer()->get('DatabaseDriver');

        /* Rearrange Query */
        $sql = self::rewriteSourceTables(
            $sql,
            'wqyh6_',
            (string) $params->get('jed3_db_database_name'),
            (string) $params->get('jed3_db_prefix'),
            $db
        );

        try {
            $query = $db->getQuery(true);
            $query->setQuery($sql);
            $db->setQuery($query);
            $db->execute();
        } catch (Exception) {
            throw new \RuntimeException(Text::sprintf('COM_JED_MIGRATE_SQL_FAILED', $sql));
        }
    }
}
