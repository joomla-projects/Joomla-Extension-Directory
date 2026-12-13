<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Mail\ImapFetcher;
use Jed\Component\Vel\Administrator\Task\Portion;
use Jed\Component\Vel\Administrator\Task\RunBudget;
use PHPUnit\Framework\TestCase;

/**
 * The VEL scheduled tasks can run inside a web request, so each run does a bounded portion of
 * the work and the next run goes on where it stopped.
 *
 * @since __DEPLOY_VERSION__
 */
final class TaskPortionTest extends TestCase
{
    public function testTheBudgetIsUsedUpAtTheDeadline(): void
    {
        $now    = 1000.0;
        $budget = new RunBudget(20, static function () use (&$now): float {
            return $now;
        });

        $this->assertFalse($budget->isUsedUp());
        $this->assertSame(20, $budget->remainingSeconds());

        $now = 1019.5;
        $this->assertFalse($budget->isUsedUp());
        $this->assertFalse(($budget->timeUp())());
        $this->assertSame(1, $budget->remainingSeconds());

        $now = 1020.0;
        $this->assertTrue($budget->isUsedUp());
        $this->assertTrue(($budget->timeUp())());
        $this->assertSame(1, $budget->remainingSeconds(), 'A service given the rest still does one unit.');
    }

    public function testTheBudgetComesFromTheTaskParametersWithinItsRange(): void
    {
        $clock = static fn (): float => 0.0;

        $this->assertSame(RunBudget::DEFAULT_SECONDS, RunBudget::fromParams((object) [], $clock)->remainingSeconds());
        $this->assertSame(RunBudget::DEFAULT_SECONDS, RunBudget::fromParams(null, $clock)->remainingSeconds());
        $this->assertSame(RunBudget::DEFAULT_SECONDS, RunBudget::fromParams((object) ['time_budget' => ''], $clock)->remainingSeconds());
        $this->assertSame(40, RunBudget::fromParams((object) ['time_budget' => '40'], $clock)->remainingSeconds());
        $this->assertSame(RunBudget::MIN_SECONDS, RunBudget::fromParams((object) ['time_budget' => 0], $clock)->remainingSeconds());
        $this->assertSame(RunBudget::MAX_SECONDS, RunBudget::fromParams((object) ['time_budget' => 100000], $clock)->remainingSeconds());
    }

    public function testTheBatchSizeIsCapped(): void
    {
        $this->assertSame(25, RunBudget::batch(null, 25, 100));
        $this->assertSame(25, RunBudget::batch('', 25, 100));
        $this->assertSame(100, RunBudget::batch(500, 25, 100));
        $this->assertSame(1, RunBudget::batch(0, 25, 100));
        $this->assertSame(7, RunBudget::batch('7', 25, 100));
    }

    public function testAWalkStopsWhenTheBudgetIsUsedUpAndTheNextRunGoesOnAfterTheLastId(): void
    {
        $now    = 0.0;
        $budget = new RunBudget(10, static function () use (&$now): float {
            return $now;
        });
        $seen = [];

        // Each id takes 4 seconds: ids are started at 0, 4 and 8 s; at 12 s the budget is gone.
        $handle = static function (int $id) use (&$now, &$seen): bool {
            $seen[] = $id;
            $now += 4.0;

            return $id % 2 === 0;
        };

        $first = Portion::walk([9, 3, '5', 1, 7, 3], 0, $budget, $handle);

        $this->assertSame([1, 3, 5], $seen, 'Ascending, each id once.');
        $this->assertSame(['handled' => 3, 'counted' => 0, 'last' => 5, 'finished' => false], $first);

        // The next run has a fresh budget and skips what is done.
        $seen   = [];
        $now    = 100.0;
        $budget = new RunBudget(10, static function () use (&$now): float {
            return $now;
        });

        $second = Portion::walk([1, 3, 5, 7, 8, 9], $first['last'], $budget, $handle);

        $this->assertSame([7, 8, 9], $seen);
        $this->assertSame(['handled' => 3, 'counted' => 1, 'last' => 9, 'finished' => true], $second);
    }

    public function testAWalkWithNothingLeftIsFinishedAndAUsedUpBudgetStillMovesOnByOne(): void
    {
        $budget = new RunBudget(10, static fn (): float => 0.0);

        $this->assertSame(['handled' => 0, 'counted' => 0, 'last' => 4, 'finished' => true], Portion::walk([1, 2, 4], 4, $budget, static fn (): bool => true));

        $gone = new RunBudget(5, static function (): float {
            static $calls = 0;

            // Created at 0, then every check is past the deadline.
            return $calls++ === 0 ? 0.0 : 60.0;
        });

        $this->assertSame(['handled' => 1, 'counted' => 1, 'last' => 1, 'finished' => false], Portion::walk([1, 2], 0, $gone, static fn (): bool => true));
    }

    public function testTheResumePointIsMadeSafe(): void
    {
        $phases = ['purge', 'embargo', 'reconcile'];

        $this->assertSame(['phase' => 'purge', 'after' => 0], Portion::resumePoint(null, $phases));
        $this->assertSame(['phase' => 'purge', 'after' => 0], Portion::resumePoint('junk', $phases));
        $this->assertSame(['phase' => 'purge', 'after' => 0], Portion::resumePoint(['phase' => 'other', 'after' => 9], $phases));
        $this->assertSame(['phase' => 'embargo', 'after' => 12], Portion::resumePoint(['phase' => 'embargo', 'after' => '12'], $phases));
        $this->assertSame(['phase' => 'reconcile', 'after' => 0], Portion::resumePoint((object) ['phase' => 'reconcile', 'after' => -3], $phases));
    }

    public function testMailIsFetchedAgainSoonOnlyWhenARunMadeProgressAndLeftWork(): void
    {
        // Stopped by the time budget after handling some.
        $this->assertTrue(ImapFetcher::workLeft(['fetched' => 3, 'failed' => 0, 'stopped' => true], 25));
        // Batch full: more may be waiting.
        $this->assertTrue(ImapFetcher::workLeft(['fetched' => 25, 'failed' => 2, 'stopped' => false], 25));
        // Fewer than the batch: the folder is empty.
        $this->assertFalse(ImapFetcher::workLeft(['fetched' => 10, 'failed' => 0, 'stopped' => false], 25));
        // Every message failed: they stay unseen, and running again at once would only repeat that.
        $this->assertFalse(ImapFetcher::workLeft(['fetched' => 25, 'failed' => 25, 'stopped' => false], 25));
        // Nothing handled before the budget ran out.
        $this->assertFalse(ImapFetcher::workLeft(['fetched' => 0, 'failed' => 0, 'stopped' => true], 25));
    }
}
