<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Score;

use Joomla\Plugin\Jed\ScoreAvg\Extension\ScoreAvg;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../src/plugins/jed/score_avg/src/Extension/ScoreAvg.php';

/**
 * The default score algorithm: unscored dimensions do not count as 0.
 *
 * @since __DEPLOY_VERSION__
 */
final class ScoreAvgTest extends TestCase
{
    /**
     * A review row as ScoreCalculationService hands it over.
     *
     * @param mixed $functionality Functionality score.
     * @param mixed $easeOfUse     Ease of use score.
     * @param mixed $support       Support score.
     * @param mixed $documentation Documentation score.
     * @param mixed $valueForMoney Value for money score.
     *
     * @return object
     *
     * @since __DEPLOY_VERSION__
     */
    private static function review($functionality, $easeOfUse = null, $support = null, $documentation = null, $valueForMoney = null): object
    {
        return (object) [
            'functionality_score'   => $functionality,
            'ease_of_use_score'     => $easeOfUse,
            'support_score'         => $support,
            'documentation_score'   => $documentation,
            'value_for_money_score' => $valueForMoney,
        ];
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testOneDimensionScoredGivesThatScoreOverall(): void
    {
        $result = ScoreAvg::average([self::review('5.0')]);

        $this->assertEqualsWithDelta(5.0, $result['score_overall'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $result['score_functionality'], 0.0001);
        $this->assertSame(0, $result['score_support']);
        $this->assertSame(1, $result['score_count']);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testEachDimensionIsAveragedOverTheReviewsThatScoredIt(): void
    {
        $result = ScoreAvg::average([
            self::review('4.0', '2.0'),
            self::review('2.0', null, '3.0'),
            self::review(null, '', '5.0'),
        ]);

        $this->assertEqualsWithDelta(3.0, $result['score_functionality'], 0.0001);
        $this->assertEqualsWithDelta(2.0, $result['score_ease_of_use'], 0.0001);
        $this->assertEqualsWithDelta(4.0, $result['score_support'], 0.0001);
        $this->assertSame(0, $result['score_documentation']);
        $this->assertEqualsWithDelta(3.0, $result['score_overall'], 0.0001);
        $this->assertSame(3, $result['score_count']);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAFullyScoredReviewIsThePlainMean(): void
    {
        $result = ScoreAvg::average([self::review('5.0', '4.0', '3.0', '2.0', '1.0')]);

        $this->assertEqualsWithDelta(3.0, $result['score_overall'], 0.0001);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testNoReviewsAndNoScoresGiveZero(): void
    {
        $this->assertSame(0, ScoreAvg::average([])['score_overall']);
        $this->assertSame(0, ScoreAvg::average([])['score_count']);

        $result = ScoreAvg::average([self::review(null), self::review('-1')]);

        $this->assertSame(0, $result['score_overall']);
        $this->assertSame(2, $result['score_count']);
    }
}
