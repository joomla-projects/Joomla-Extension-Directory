<?php

/**
 * @package JED
 *
 * @subpackage VEL
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Vel\Administrator\Task;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * One portion of a routine that works through a list of row ids, and where the next run goes on.
 *
 * The ids are handled in ascending order, after the id the last run stopped at, while the time
 * budget lasts - at least one per walk, so a run that starts with little time left (a slow query
 * before it) still moves on and the task can never resume for ever without progress.
 *
 * The resume point (`phase` and `after`) is kept between runs by the caller; a list that is walked
 * to its end starts the next phase from the beginning.
 *
 * @since __DEPLOY_VERSION__
 */
final class Portion
{
    /**
     * Handle the ids after `$after` while the budget lasts.
     *
     * @param array<int|string>    $ids    The row ids (any order).
     * @param int                  $after  The last id a previous run handled; 0 to start.
     * @param RunBudget            $budget Checked before each id after the first.
     * @param callable(int): bool  $handle Handles one id; returns whether it counts (changed, published, ...).
     *
     * @return array{handled: int, counted: int, last: int, finished: bool}
     *         `last` is the id to resume after; `finished` says every id was handled.
     *
     * @since __DEPLOY_VERSION__
     */
    public static function walk(array $ids, int $after, RunBudget $budget, callable $handle): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > $after)));
        sort($ids);

        $result = ['handled' => 0, 'counted' => 0, 'last' => $after, 'finished' => true];

        foreach ($ids as $id) {
            if ($result['handled'] > 0 && $budget->isUsedUp()) {
                $result['finished'] = false;

                break;
            }

            if ($handle($id)) {
                $result['counted']++;
            }

            $result['handled']++;
            $result['last'] = $id;
        }

        return $result;
    }

    /**
     * The resume point kept between runs, made safe: an unknown phase or a missing value starts
     * from the first phase.
     *
     * @param mixed    $raw    What was stored (array or object with `phase` and `after`), or null.
     * @param string[] $phases The phases in order.
     *
     * @return array{phase: string, after: int}
     *
     * @since __DEPLOY_VERSION__
     */
    public static function resumePoint(mixed $raw, array $phases): array
    {
        $raw   = \is_object($raw) ? (array) $raw : (\is_array($raw) ? $raw : []);
        $phase = (string) ($raw['phase'] ?? '');

        if (!\in_array($phase, $phases, true)) {
            return ['phase' => (string) reset($phases), 'after' => 0];
        }

        return ['phase' => $phase, 'after' => max(0, (int) ($raw['after'] ?? 0))];
    }
}
