<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Task;

use Jed\Component\Jed\Administrator\Queue\QueueService;
use Jed\Component\Jed\Administrator\Service\ExtensionVersionUpdater;
use Jed\Component\Jed\Administrator\Service\UpdateCheckService;
use Jed\Component\Jed\Administrator\Task\RunBudget;
use Jed\Component\Jed\Administrator\Update\UpdateServerXmlParser;
use Jed\Component\Jed\Administrator\Url\SafeHttpFetcher;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use PHPUnit\Framework\TestCase;

/**
 * Scheduled tasks can run inside a web request, so each run does a bounded portion of the work:
 * a time budget, a capped batch, and audits only from the command line.
 *
 * @since __DEPLOY_VERSION__
 */
final class RunBudgetTest extends TestCase
{
    public function testTheBudgetIsUsedUpAtTheDeadline(): void
    {
        $now    = 1000.0;
        $budget = new RunBudget(20, static function () use (&$now): float {
            return $now;
        });

        $this->assertSame(1020.0, $budget->deadline());
        $this->assertFalse($budget->isUsedUp());

        $now = 1019.9;
        $this->assertFalse($budget->isUsedUp());

        $now = 1020.0;
        $this->assertTrue($budget->isUsedUp());
    }

    public function testTheBudgetStaysWithinItsRange(): void
    {
        $this->assertSame(RunBudget::MIN_SECONDS, RunBudget::seconds(0));
        $this->assertSame(RunBudget::MAX_SECONDS, RunBudget::seconds(100000));
        $this->assertSame(20, RunBudget::seconds(20));
    }

    public function testTheBudgetComesFromTheTaskParametersWithADefault(): void
    {
        $budget = RunBudget::fromParams((object) []);
        $this->assertEqualsWithDelta(microtime(true) + RunBudget::DEFAULT_SECONDS, $budget->deadline(), 1.0);

        $budget = RunBudget::fromParams((object) ['time_budget' => '30']);
        $this->assertEqualsWithDelta(microtime(true) + 30, $budget->deadline(), 1.0);
    }

    public function testBatchSizesAreCapped(): void
    {
        $this->assertSame(50, RunBudget::batch(null, 50, 500));
        $this->assertSame(500, RunBudget::batch('100000', 50, 500));
        $this->assertSame(1, RunBudget::batch(-5, 50, 500));
        $this->assertSame(1, RunBudget::batch(0, 50, 500));
    }

    public function testAuditsAreOnlyClaimedFromTheCommandLine(): void
    {
        $this->assertContains('extension.audit', QueueService::excludedTypes(false));
        $this->assertSame([], QueueService::excludedTypes(true));
    }

    public function testTheUpdateCheckStartsNoCheckAfterTheDeadline(): void
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('getQuery')->willReturnCallback(static fn () => new class ($db) extends DatabaseQuery {
            public function groupConcat($expression, $separator = ',')
            {
                return 'GROUP_CONCAT(' . $expression . ')';
            }

            public function processLimit($query, $limit, $offset = 0)
            {
                return $query;
            }
        });
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadObjectList')->willReturn([
            (object) ['id' => 1, 'update_url' => 'https://example.com/a.xml', 'extension_version' => '1.0'],
            (object) ['id' => 2, 'update_url' => 'https://example.com/b.xml', 'extension_version' => '1.0'],
        ]);

        $fetcher = $this->createMock(SafeHttpFetcher::class);
        $fetcher->expects($this->never())->method('fetch');

        $language    = $this->createStub(Language::class);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getLanguage')->willReturn($language);
        $previous             = Factory::$application;
        Factory::$application = $application;

        try {
            $service = new UpdateCheckService(
                $db,
                $fetcher,
                $this->createStub(UpdateServerXmlParser::class),
                $this->createStub(ExtensionVersionUpdater::class),
                $this->createStub(QueueService::class)
            );

            $result = $service->run(50, true, microtime(true) - 1);
        } finally {
            Factory::$application = $previous;
        }

        $this->assertSame(0, $result['checked']);
        $this->assertTrue($result['stopped']);
    }
}
