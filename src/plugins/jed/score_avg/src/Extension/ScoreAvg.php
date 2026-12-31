<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Jed.score_avg
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Jed\ScoreAvg\Extension;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Jed\Administrator\Event\CalculateExtensionScoreEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

/**
 * Default extension scoring algorithm: an unweighted mean across an extension's
 * published `#__jed_reviews` rows.
 *
 * Deliberately a placeholder - a "secret" replacement algorithm can be installed
 * as another `jed`-group plugin with a lower `ordering` (System > Plugins, filtered
 * to the `jed` folder) that unconditionally sets the event's `result` argument.
 * This plugin cooperates by checking `result` is still null before acting, so it
 * becomes a silent no-op once a higher-priority plugin has already produced one.
 *
 * @since 4.0.0
 */
final class ScoreAvg extends CMSPlugin implements SubscriberInterface
{
    /**
     * @inheritDoc
     *
     * @return array<string, string>
     *
     * @since 4.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onJedCalculateExtensionScore' => 'calculateAverage',
        ];
    }

    /**
     * Compute the default score.
     *
     * @param CalculateExtensionScoreEvent $event The event.
     *
     * @return void
     *
     * @since 4.0.0
     */
    public function calculateAverage(CalculateExtensionScoreEvent $event): void
    {
        if ($event->getArgument('result') !== null) {
            return;
        }

        $event->setArgument('result', self::average((array) $event->getArgument('scores', [])));
    }

    /**
     * The unweighted mean of the scored dimensions.
     *
     * A dimension a review left unscored (NULL, empty or negative) is not counted as 0: each
     * dimension is averaged over the reviews that scored it, and the overall score is the mean of
     * the dimensions that have a value. A dimension nobody scored stays 0.
     *
     * @param object[] $scores The published review rows, with `*_score` columns.
     *
     * @return array<string, float|int>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function average(array $scores): array
    {
        $dimensions = [
            'score_functionality'   => 'functionality_score',
            'score_ease_of_use'     => 'ease_of_use_score',
            'score_support'         => 'support_score',
            'score_documentation'   => 'documentation_score',
            'score_value_for_money' => 'value_for_money_score',
        ];

        $result = [];
        $scored = [];

        foreach ($dimensions as $resultKey => $column) {
            $sum   = 0.0;
            $count = 0;

            foreach ($scores as $row) {
                $value = $row->$column ?? null;

                if ($value === null || $value === '' || !is_numeric($value) || (float) $value < 0) {
                    continue;
                }

                $sum += (float) $value;
                $count++;
            }

            $result[$resultKey] = $count > 0 ? $sum / $count : 0;

            if ($count > 0) {
                $scored[] = $result[$resultKey];
            }
        }

        $result['score_overall'] = $scored === [] ? 0 : array_sum($scored) / \count($scored);

        // Each row in $scores is one real review (not a rollup with its own counter column), so
        // the review count is simply how many rows there are.
        $result['score_count'] = \count($scores);

        return $result;
    }
}
