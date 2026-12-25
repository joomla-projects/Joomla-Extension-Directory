<?php

/**
 * @package JED
 *
 * @subpackage Abandonware
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Abandonware\Administrator\Log;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Jed\Administrator\Log\JedActionLog;
use Joomla\CMS\Language\Text;

/**
 * Sends abandonware decisions to the User Actions Log, through the same
 * `onJedAdministrativeDecision` event com_jed raises (see {@see JedActionLog}).
 *
 * @since __DEPLOY_VERSION__
 */
abstract class DecisionLog
{
    /**
     * @since __DEPLOY_VERSION__
     */
    public const CONTACT = JedActionLog::ABANDONWARE_CONTACT;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const MARK = JedActionLog::ABANDONWARE_MARK;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const RESOLVE = JedActionLog::ABANDONWARE_RESOLVE;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const CASE_STATE = JedActionLog::ABANDONWARE_CASE_STATE;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const CASE_DELETE = JedActionLog::ABANDONWARE_CASE_DELETE;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const REPORT_STATE = JedActionLog::ABANDONWARE_REPORT_STATE;

    /**
     * @since __DEPLOY_VERSION__
     */
    public const REPORT_DELETE = JedActionLog::ABANDONWARE_REPORT_DELETE;

    /**
     * Record one decision about one case or report.
     *
     * @param string               $action  One of the constants above.
     * @param string               $context `com_abandonware.case` or `com_abandonware.report`.
     * @param int                  $itemId  The case or report id.
     * @param array<string, mixed> $data    Message placeholders; `title` at least.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public static function record(string $action, string $context, int $itemId, array $data): void
    {
        JedActionLog::record($action, $context, $itemId, $data);
    }

    /**
     * Record a state change for each of the given items.
     *
     * @param string             $context The context.
     * @param string             $action  The action.
     * @param array<int, string> $titles  Id => name of the items that changed.
     * @param int                $value   The new state.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public static function state(string $context, string $action, array $titles, int $value): void
    {
        $status = Text::_(match ($value) {
            1       => 'JPUBLISHED',
            2       => 'JARCHIVED',
            -2      => 'JTRASHED',
            default => 'JUNPUBLISHED',
        });

        foreach ($titles as $id => $title) {
            self::record($action, $context, (int) $id, ['title' => self::title((int) $id, (string) $title), 'status' => $status]);
        }
    }

    /**
     * Record the deletion of each of the given items.
     *
     * @param string             $context The context.
     * @param string             $action  The action.
     * @param array<int, string> $titles  Id => name of the deleted items.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public static function deleted(string $context, string $action, array $titles): void
    {
        foreach ($titles as $id => $title) {
            self::record($action, $context, (int) $id, ['title' => self::title((int) $id, (string) $title)]);
        }
    }

    /**
     * A readable name for an item, also when its name is empty.
     *
     * @param int    $id    The id.
     * @param string $title The stored name.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    public static function title(int $id, string $title): string
    {
        $title = trim($title);

        return $title === '' ? '#' . $id : $title . ' (#' . $id . ')';
    }
}
