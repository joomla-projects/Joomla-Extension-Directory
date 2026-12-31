<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Task.jed
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Task\Jed\Extension;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Abandonware\Administrator\Service\SignalScanner;
use Jed\Component\Jed\Administrator\Hit\HitAggregator;
use Jed\Component\Jed\Administrator\Link\LinkCheckService;
use Jed\Component\Jed\Administrator\Privacy\PrivacyRetentionService;
use Jed\Component\Jed\Administrator\Queue\JobHandlerRegistry;
use Jed\Component\Jed\Administrator\Queue\QueueService;
use Jed\Component\Jed\Administrator\Service\UpdateCheckService;
use Jed\Component\Jed\Administrator\Task\RunBudget;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status as TaskStatus;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * Task plugin offering the two com_jed background routines:
 * - `jed.updatecheck`: polls extensions' update-server URLs and applies detected
 *   version bumps directly to the live row, enqueueing an `extension.audit` job.
 * - `jed.queueworker`: drains `#__jed_queue_jobs` of any type each run - this is
 *   what lets the queue run "arbitrary tasks": a new job type only needs a new
 *   registered {@see \Jed\Component\Jed\Administrator\Queue\JobHandlerInterface},
 *   never a new task plugin routine.
 *
 * Every routine works in portions (see {@see RunBudget}): a time budget and a capped batch per
 * run, and Status::WILL_RESUME when work is left, so a run started by the lazy scheduler stays
 * within the web server's limits and the next tick goes on where it stopped.
 *
 * There is deliberately no scheduled score-recalculation routine here - that job
 * type is only ever enqueued manually, per extension (see
 * {@see \Jed\Component\Jed\Administrator\Queue\ScoreRecalcJobHandler}).
 *
 * @since 4.0.0
 */
final class Jed extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    /**
     * @var array<string, array<string, string>>
     *
     * @since 4.0.0
     */
    protected const TASKS_MAP = [
        'jed.updatecheck' => [
            'langConstPrefix' => 'PLG_TASK_JED_UPDATECHECK',
            'form'            => 'updatecheck',
            'method'          => 'checkForUpdates',
        ],
        'jed.queueworker' => [
            'langConstPrefix' => 'PLG_TASK_JED_QUEUEWORKER',
            'form'            => 'queueworker',
            'method'          => 'drainQueue',
        ],
        'jed.linkcheck' => [
            'langConstPrefix' => 'PLG_TASK_JED_LINKCHECK',
            'form'            => 'linkcheck',
            'method'          => 'checkLinks',
        ],
        'jed.hitaggregate' => [
            'langConstPrefix' => 'PLG_TASK_JED_HITAGGREGATE',
            'form'            => 'hitaggregate',
            'method'          => 'aggregateHits',
        ],
        'jed.privacyprune' => [
            'langConstPrefix' => 'PLG_TASK_JED_PRIVACYPRUNE',
            'form'            => 'privacyprune',
            'method'          => 'pruneExpiredData',
        ],
        'jed.abandonware' => [
            'langConstPrefix' => 'PLG_TASK_JED_ABANDONWARE',
            'form'            => 'abandonware',
            'method'          => 'scanAbandonware',
        ],
    ];

    /**
     * @var boolean
     *
     * @since 4.0.0
     */
    protected $autoloadLanguage = true;

    /**
     * Largest batch per run, per routine, whatever the task parameters say.
     *
     * @since __DEPLOY_VERSION__
     */
    private const MAX_UPDATECHECK_BATCH = 500;
    private const MAX_LINKCHECK_BATCH   = 1000;
    private const MAX_QUEUE_BATCH       = 20;
    private const MAX_ABANDONWARE_BATCH = 500;

    /**
     * @param array               $config             An optional associative array of configuration settings.
     * @param UpdateCheckService  $updateCheckService  Checks extensions' update servers.
     * @param QueueService        $queueService        Drains and completes/fails jobs from #__jed_queue_jobs.
     * @param JobHandlerRegistry  $jobHandlerRegistry  Maps a job's `type` to the handler that processes it.
     * @param LinkCheckService    $linkCheckService    The periodic half of link checking (P1-09).
     * @param HitAggregator       $hitAggregator       Rolls the raw hit log into daily buckets (P1-12).
     * @param SignalScanner       $signalScanner       Collects the three abandonware signals into cases (P1-19).
     *
     * @since 4.0.0
     */
    public function __construct(
        array $config,
        private readonly UpdateCheckService $updateCheckService,
        private readonly QueueService $queueService,
        private readonly JobHandlerRegistry $jobHandlerRegistry,
        private readonly LinkCheckService $linkCheckService,
        private readonly HitAggregator $hitAggregator,
        private readonly SignalScanner $signalScanner,
        private readonly PrivacyRetentionService $retentionService
    ) {
        parent::__construct($config);
    }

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
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'executeRoutine',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Run one of this plugin's routines, with the components' language strings loaded.
     *
     * The routines run services from com_jed, com_vel and com_abandonware, and those write their
     * messages with Text::_() - into the task log and into the database (an update check's
     * last_update_check_error, a case's ticket). A scheduled task runs outside those components,
     * where only this plugin's own language file is loaded, so every message came out as its raw
     * key. Loaded from the administrator side, which carries the full set of strings.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return void
     *
     * @since 4.0.0
     */
    public function executeRoutine(ExecuteTaskEvent $event): void
    {
        if (\array_key_exists($event->getRoutineId(), self::TASKS_MAP)) {
            $language = $this->getApplication()->getLanguage();

            foreach (['com_jed', 'com_vel', 'com_abandonware'] as $component) {
                $language->load($component, JPATH_ADMINISTRATOR)
                    || $language->load($component, JPATH_ADMINISTRATOR . '/components/' . $component);
            }
        }

        $this->standardRoutineHandler($event);
    }

    /**
     * `jed.updatecheck` routine: poll update servers and apply any newer versions.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function checkForUpdates(ExecuteTaskEvent $event): int
    {
        $params    = $event->getArgument('params');
        $batchSize = RunBudget::batch($params->batch_size ?? null, 50, self::MAX_UPDATECHECK_BATCH);
        $force     = !empty($params->force);
        $budget    = RunBudget::fromParams($params);

        try {
            $result = $this->updateCheckService->run($batchSize, $force, $budget->deadline());
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ROUTINE_FAILED', 'jed.updatecheck', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_JED_LOG_UPDATECHECK_RESULT',
            $result['checked'],
            $result['updated'],
            $result['errors']
        ));

        if ($result['checked'] > 0 && $result['errors'] === $result['checked']) {
            return TaskStatus::KNOCKOUT;
        }

        return $this->portionStatus('jed.updatecheck', $result['stopped'], $result['checked'] < $batchSize, $force);
    }

    /**
     * `jed.queueworker` routine: drain a batch of `#__jed_queue_jobs` of any type.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function drainQueue(ExecuteTaskEvent $event): int
    {
        $params     = $event->getArgument('params');
        $batchSize  = RunBudget::batch($params->batch_size ?? null, 2, self::MAX_QUEUE_BATCH);
        $jobTimeout = max(30, (int) ($params->job_timeout ?? 900));
        $budget     = RunBudget::fromParams($params);

        // Audits run a container for minutes: never inside a web request (lazy scheduler, web
        // cron, Run Test), where they would run into the server's time limit.
        $excluded = QueueService::excludedTypes($this->runsFromCli());
        $handled  = 0;
        $failures = 0;

        // One job at a time, so a job is only claimed when there is time to run it: a claimed job
        // that is not run stays 'running' until the job timeout reclaims it.
        while ($handled < $batchSize && !$budget->isUsedUp()) {
            $jobs = $this->queueService->claimBatch(1, $jobTimeout, $excluded);

            if ($jobs === []) {
                break;
            }

            $job = $jobs[0];
            $handled++;

            try {
                $handler = $this->jobHandlerRegistry->get($job->type);
                $result  = $handler->handle($job);
                $this->queueService->markCompleted((int) $job->id, $result);
            } catch (Throwable $e) {
                $failures++;
                $this->queueService->markFailed((int) $job->id, $e->getMessage());
                $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_QUEUE_JOB_FAILED', (int) $job->id, (string) $job->type, $e->getMessage()), 'error');
            }
        }

        $pending  = $this->queueService->countPendingByType();
        $deferred = array_sum(array_intersect_key($pending, array_flip($excluded)));
        $left     = array_sum($pending) - $deferred;

        if ($handled > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_QUEUEWORKER_RESULT', $handled, $failures));
        }

        if ($deferred > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_QUEUE_CLI_ONLY', $deferred, implode(', ', $excluded)), 'warning');
        }

        if ($handled > 0 && $failures === $handled) {
            return TaskStatus::KNOCKOUT;
        }

        if ($left > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_WILL_RESUME', 'jed.queueworker', $left));

            return TaskStatus::WILL_RESUME;
        }

        if ($handled > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ALL_DONE', 'jed.queueworker'));
        }

        return TaskStatus::OK;
    }

    /**
     * Whether this run comes from the command line (`php cli/joomla.php scheduler:run`), rather
     * than from a web request.
     *
     * @return boolean
     *
     * @since __DEPLOY_VERSION__
     */
    private function runsFromCli(): bool
    {
        return \PHP_SAPI === 'cli';
    }

    /**
     * The exit status of a routine that works through what is due, and the matching log line.
     *
     * Work is left when the time budget ran out before the batch was done. Then the scheduler runs
     * the task again on its next tick. A forced run (a one-off sweep that ignores the interval)
     * always has work "left", so it does not resume: it would never stop. A run that finished its
     * batch with more due does not resume either: the batch size and the cadence together set the
     * load on the sites being checked.
     *
     * @param string $routine    The routine id, for the log.
     * @param bool   $stopped    The time budget ran out before the batch was done.
     * @param bool   $nothingDue The batch was not even filled: nothing else is due.
     * @param bool   $force      The run ignored the interval.
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    private function portionStatus(string $routine, bool $stopped, bool $nothingDue, bool $force): int
    {
        if ($stopped && !$force) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_TIME_BUDGET_USED', $routine));

            return TaskStatus::WILL_RESUME;
        }

        if ($nothingDue && !$stopped) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ALL_DONE', $routine));
        }

        return TaskStatus::OK;
    }

    /**
     * `jed.linkcheck` routine: check a batch of the links that are due.
     *
     * The default batch of 200 with the routine running every 30 minutes is roughly 9,600 checks
     * a day, which rotates the ~29,000 live URLs in about three days - the interval the state
     * table is written against. Raising the batch shortens the cycle and raises the load on the
     * sites being checked in equal measure; both ends are deliberately in the task's parameters
     * rather than in the code.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function checkLinks(ExecuteTaskEvent $event): int
    {
        $params    = $event->getArgument('params');
        $batchSize = RunBudget::batch($params->batch_size ?? null, 200, self::MAX_LINKCHECK_BATCH);
        $force     = !empty($params->force);
        $budget    = RunBudget::fromParams($params);

        try {
            $result = $this->linkCheckService->run($batchSize, $force, $budget->deadline());
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ROUTINE_FAILED', 'jed.linkcheck', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_JED_LOG_LINKCHECK_RESULT',
            $result['checked'],
            $result['ok'],
            $result['hard'],
            $result['soft'],
            $result['semantic'],
            $result['notified'],
            $result['escalated'],
            $result['recovered']
        ));

        return $this->portionStatus('jed.linkcheck', $result['stopped'], $result['checked'] < $batchSize, $force);
    }

    /**
     * `jed.hitaggregate` routine: roll the raw hit log into daily buckets, then prune it.
     *
     * Meant to run once a day, after midnight. It recomputes the last couple of days rather than
     * only yesterday, so a run that was missed repairs itself on the next one and a day that was
     * still receiving hits when it ran is completed afterwards. That is only safe because the
     * aggregation replaces a day rather than adding to it.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function aggregateHits(ExecuteTaskEvent $event): int
    {
        $params = $event->getArgument('params');
        $days   = max(1, (int) ($params->days ?? 2));

        try {
            $result = $this->hitAggregator->run($days);
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ROUTINE_FAILED', 'jed.hitaggregate', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_JED_LOG_HITAGGREGATE_RESULT',
            $result['days'],
            $result['rows'],
            $result['pruned']
        ));

        return TaskStatus::OK;
    }

    /**
     * `jed.privacyprune` routine: apply the retention periods (`P1-18` item 5, 8.17).
     *
     * The counterpart to the privacy plugin rather than a duplicate of it. That one answers
     * requests; this one removes what nobody will ever ask about - the address a review was
     * submitted from, the recipient lookup log, old form-time URL checks - on a timer. A
     * retention period that only exists in a policy document is not a retention period.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function pruneExpiredData(ExecuteTaskEvent $event): int
    {
        $params = $event->getArgument('params');

        try {
            $result = $this->retentionService->prune(
                isset($params->review_ip_days) ? (int) $params->review_ip_days : null,
                isset($params->transfer_lookup_days) ? (int) $params->transfer_lookup_days : null,
                isset($params->url_check_days) ? (int) $params->url_check_days : null
            );
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ROUTINE_FAILED', 'jed.privacyprune', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_JED_LOG_PRIVACYPRUNE_RESULT',
            $result['review_ips'],
            $result['transfer_lookups'],
            $result['url_checks']
        ));

        return TaskStatus::OK;
    }

    /**
     * `jed.abandonware` routine: collect the automated signals into cases, and age the open ones.
     *
     * Meant to run daily. The three signals it reads all change on a scale of weeks - a link that
     * has been dead long enough for `P1-09` to escalate it, an update server failing for two
     * months, a listing untouched for three years - so a faster cadence buys nothing and only
     * makes a batch that finds nothing new run more often.
     *
     * It is deliberately incapable of concluding anything. Every signal opens or joins a case for
     * a person to work, and the marker at the end of that process is a decision a human takes with
     * `abandonware.mark`. That is what makes running this unattended over ~15,000 listings
     * acceptable: the worst outcome is a queue that is too long.
     *
     * @param ExecuteTaskEvent $event The `onExecuteTask` event.
     *
     * @return int The routine exit code.
     *
     * @since 4.0.0
     */
    protected function scanAbandonware(ExecuteTaskEvent $event): int
    {
        $params    = $event->getArgument('params');
        // Database work only (no outbound requests), so a capped batch keeps a run short.
        $batchSize = RunBudget::batch($params->batch_size ?? null, 50, self::MAX_ABANDONWARE_BATCH);

        try {
            $result       = $this->signalScanner->run($batchSize);
            $transferred  = $this->signalScanner->closeTransferredCases();
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_JED_LOG_ROUTINE_FAILED', 'jed.abandonware', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_JED_LOG_ABANDONWARE_RESULT',
            $result['linkcheck'],
            $result['updatecheck'],
            $result['inactivity'],
            $result['expired'],
            $transferred,
            $result['errors']
        ));

        return TaskStatus::OK;
    }
}
