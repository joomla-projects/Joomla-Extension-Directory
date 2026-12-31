<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Task.vel
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Task\Vel\Extension;

\defined('_JEXEC') or die;

use Jed\Component\Vel\Administrator\Enum\AdvisoryState;
use Jed\Component\Vel\Administrator\Enum\FeedSource;
use Jed\Component\Vel\Administrator\Feed\FeedRunner;
use Jed\Component\Vel\Administrator\Mail\ImapFetcher;
use Jed\Component\Vel\Administrator\Service\ReportService;
use Jed\Component\Vel\Administrator\Service\VelService;
use Jed\Component\Vel\Administrator\Task\Portion;
use Jed\Component\Vel\Administrator\Task\RunBudget;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status as TaskStatus;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * The VEL's background routines (VEL2-PRD §6.9.5), owned by the VEL team rather than added to
 * plg_task_jed:
 *
 *  - `vel.feed_cna`     pull the CVE Program feed into the review queue
 *  - `vel.feed_nvd`     pull the NVD feed and enrich our own records
 *  - `vel.mailfetch`    poll the team mailbox over IMAP
 *  - `vel.housekeeping` purge unverified reports, publish on embargo (if allowed), reconcile
 *                       the abandonware status, drop stale caches
 *
 * Every routine works in portions (see {@see RunBudget}): a time budget per run, a capped batch
 * where there is one, and Status::WILL_RESUME when work is left, so a run started inside a web
 * request (lazy scheduler, Run Test, web cron) stays within the server's limits and the next tick
 * goes on where it stopped. The feeds keep their place in their run row
 * (`#__vel_feed_runs.progress`); housekeeping keeps its resume point in the task's own parameters.
 *
 * @since 4.0.0
 */
final class Vel extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    /**
     * @var array<string, array<string, string>>
     *
     * @since 4.0.0
     */
    protected const TASKS_MAP = [
        'vel.feed_cna' => [
            'langConstPrefix' => 'PLG_TASK_VEL_FEED_CNA',
            'form'            => 'feed',
            'method'          => 'feedCna',
        ],
        'vel.feed_nvd' => [
            'langConstPrefix' => 'PLG_TASK_VEL_FEED_NVD',
            'form'            => 'feed',
            'method'          => 'feedNvd',
        ],
        'vel.mailfetch' => [
            'langConstPrefix' => 'PLG_TASK_VEL_MAILFETCH',
            'form'            => 'mailfetch',
            'method'          => 'mailFetch',
        ],
        'vel.housekeeping' => [
            'langConstPrefix' => 'PLG_TASK_VEL_HOUSEKEEPING',
            'form'            => 'housekeeping',
            'method'          => 'housekeeping',
        ],
    ];

    /**
     * @var boolean
     *
     * @since 4.0.0
     */
    protected $autoloadLanguage = true;

    /**
     * Largest number of messages per vel.mailfetch run, whatever the task parameters say.
     *
     * @since __DEPLOY_VERSION__
     */
    private const MAX_MAIL_BATCH = 100;

    /**
     * The housekeeping phases, in the order they run.
     *
     * @since __DEPLOY_VERSION__
     */
    private const HOUSEKEEPING_PHASES = ['purge', 'embargo', 'reconcile'];

    /**
     * The task parameter that holds where housekeeping goes on: `{phase, after}`. Not a form
     * field; saving the task form drops it, which only means the next run starts from the top.
     *
     * @since __DEPLOY_VERSION__
     */
    private const RESUME_KEY = 'vel_resume';

    /**
     * @param array             $config An optional associative array of configuration settings.
     * @param DatabaseInterface $db     The database driver.
     *
     * @since 4.0.0
     */
    public function __construct(array $config, private readonly DatabaseInterface $db)
    {
        parent::__construct($config);
    }

    /**
     * @return array<string, string>
     *
     * @since 4.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * @param ExecuteTaskEvent $event The event.
     *
     * @return int
     *
     * @since 4.0.0
     */
    protected function feedCna(ExecuteTaskEvent $event): int
    {
        return $this->feed(FeedSource::CNA, $event);
    }

    /**
     * @param ExecuteTaskEvent $event The event.
     *
     * @return int
     *
     * @since 4.0.0
     */
    protected function feedNvd(ExecuteTaskEvent $event): int
    {
        return $this->feed(FeedSource::NVD, $event);
    }

    /**
     * @param FeedSource       $source Which feed.
     * @param ExecuteTaskEvent $event  The event.
     *
     * @return int
     *
     * @since 4.0.0
     */
    private function feed(FeedSource $source, ExecuteTaskEvent $event): int
    {
        $routine = 'vel.feed_' . $source->value;
        $budget  = RunBudget::fromParams($event->getArgument('params'));

        if (!ComponentHelper::isEnabled('com_vel')) {
            $this->logTask(Text::_('PLG_TASK_VEL_LOG_COMPONENT_DISABLED'), 'warning');

            return TaskStatus::KNOCKOUT;
        }

        try {
            $this->bootComponent();

            // The browser's request timeout: one request in flight when the budget runs out must
            // not keep the run going for long.
            $runner  = new FeedRunner($this->db, new VelService($this->db), FeedRunner::STEP_HTTP_TIMEOUT);
            $portion = $runner->runPortion($source, $budget->remainingSeconds());
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ROUTINE_FAILED', $routine, $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $run    = $portion['run'];
        $report = $portion['report'];

        if ((string) $run->status === 'running') {
            if ($report['busy']) {
                $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_FEED_BUSY', $routine));
            } else {
                $this->logTask(Text::sprintf(
                    'PLG_TASK_VEL_LOG_FEED_PROGRESS',
                    $routine,
                    (string) $report['activity'],
                    (int) $run->items_seen,
                    (int) $run->items_new,
                    (int) $run->items_updated
                ));
            }

            return TaskStatus::WILL_RESUME;
        }

        $failed = (string) $run->status === 'failed';

        $this->logTask(Text::sprintf(
            'PLG_TASK_VEL_LOG_FEED_RESULT',
            $routine,
            Text::_('COM_VEL_FEED_RUN_STATUS_' . strtoupper((string) $run->status)),
            (int) $run->items_seen,
            (int) $run->items_new,
            (int) $run->items_updated,
            (string) $run->message
        ), $failed ? 'error' : 'info');

        if ($failed) {
            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ALL_DONE', $routine));

        return TaskStatus::OK;
    }

    /**
     * @param ExecuteTaskEvent $event The event.
     *
     * @return int
     *
     * @since 4.0.0
     */
    protected function mailFetch(ExecuteTaskEvent $event): int
    {
        $params = $event->getArgument('params');
        $limit  = RunBudget::batch($params->batch_size ?? null, 25, self::MAX_MAIL_BATCH);
        $budget = RunBudget::fromParams($params);

        if ((string) ComponentHelper::getParams('com_vel')->get('inbound_mode', 'off') !== 'imap') {
            $this->logTask(Text::_('PLG_TASK_VEL_LOG_MAILFETCH_NOT_IMAP'));

            return TaskStatus::OK;
        }

        try {
            $this->bootComponent();

            $stats = (new ImapFetcher($this->db))->run($limit, $budget->timeUp());
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ROUTINE_FAILED', 'vel.mailfetch', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf(
            'PLG_TASK_VEL_LOG_MAILFETCH_RESULT',
            $stats['fetched'],
            $stats['replies'],
            $stats['reports'],
            $stats['duplicates'],
            $stats['skipped']
        ));

        if (ImapFetcher::workLeft($stats, $limit)) {
            $this->logTask(Text::_('PLG_TASK_VEL_LOG_MAILFETCH_WILL_RESUME'));

            return TaskStatus::WILL_RESUME;
        }

        if ($stats['failed'] === 0) {
            $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ALL_DONE', 'vel.mailfetch'));
        }

        return TaskStatus::OK;
    }

    /**
     * @param ExecuteTaskEvent $event The event.
     *
     * @return int
     *
     * @since 4.0.0
     */
    protected function housekeeping(ExecuteTaskEvent $event): int
    {
        $params = $event->getArgument('params');
        $budget = RunBudget::fromParams($params);
        $stored = $params->{self::RESUME_KEY} ?? null;
        $point  = Portion::resumePoint($stored, self::HOUSEKEEPING_PHASES);
        $counts = array_fill_keys(self::HOUSEKEEPING_PHASES, 0);

        try {
            $this->bootComponent();

            $service = new VelService($this->db);
            $reports = new ReportService($this->db);
            $phases  = \array_slice(self::HOUSEKEEPING_PHASES, (int) array_search($point['phase'], self::HOUSEKEEPING_PHASES, true));

            $purge   = static function (int $id) use ($reports): bool {
                $reports->delete($id);

                return true;
            };

            foreach ($phases as $phase) {
                [$ids, $handle] = match ($phase) {
                    'purge'     => [$reports->unverifiedToPurge(), $purge],
                    'embargo'   => [$this->embargoDue($service), fn (int $id): bool => $this->publishOnEmbargo($service, $id)],
                    'reconcile' => [$this->abandonwareLinked(), fn (int $id): bool => $this->reconcileAbandonware($service, $id)],
                };

                $result         = Portion::walk($ids, $phase === $point['phase'] ? $point['after'] : 0, $budget, $handle);
                $counts[$phase] = $result['counted'];

                if (!$result['finished']) {
                    $this->saveResumePoint($event, ['phase' => $phase, 'after' => $result['last']]);
                    $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_HOUSEKEEPING_RESULT', $counts['purge'], $counts['embargo'], $counts['reconcile']));
                    $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_HOUSEKEEPING_WILL_RESUME', Text::_('PLG_TASK_VEL_HOUSEKEEPING_PHASE_' . strtoupper($phase)), $result['last']));

                    return TaskStatus::WILL_RESUME;
                }
            }

            if ($stored !== null) {
                $this->saveResumePoint($event, null);
            }
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ROUTINE_FAILED', 'vel.housekeeping', $e->getMessage()), 'error');

            return TaskStatus::KNOCKOUT;
        }

        $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_HOUSEKEEPING_RESULT', $counts['purge'], $counts['embargo'], $counts['reconcile']));
        $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_ALL_DONE', 'vel.housekeeping'));

        return TaskStatus::OK;
    }

    /**
     * Advisories in Ready whose disclosure date has passed - only when the option says they are
     * published automatically, which by default it does not.
     *
     * @param VelService $service The service.
     *
     * @return int[]  Advisory ids.
     *
     * @since __DEPLOY_VERSION__
     */
    private function embargoDue(VelService $service): array
    {
        if ((int) $service->option('auto_publish_on_embargo', 0) !== 1) {
            return [];
        }

        $ready = AdvisoryState::READY->value;
        $now   = Factory::getDate()->toSql();

        return array_map('intval', $this->db->setQuery(
            $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__vel_advisories'))
                ->where($this->db->quoteName('state') . ' = :ready')
                ->where($this->db->quoteName('date_public') . ' IS NOT NULL')
                ->where($this->db->quoteName('date_public') . ' <= :now')
                ->bind(':ready', $ready)
                ->bind(':now', $now)
                ->order($this->db->quoteName('id') . ' ASC')
        )->loadColumn() ?: []);
    }

    /**
     * Publish one advisory whose disclosure date has passed - only when a holder of `vel.publish`
     * declared it ready and nobody changed it since ({@see VelService::approvedForAutoPublish()}):
     * the routine publishes on a publisher's behalf, not on its own.
     *
     * @param VelService $service The service.
     * @param int        $id      The advisory.
     *
     * @return bool  Whether it was published.
     *
     * @since 4.0.0
     */
    private function publishOnEmbargo(VelService $service, int $id): bool
    {
        try {
            if (!$service->approvedForAutoPublish($id)) {
                $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_EMBARGO_NOT_APPROVED', $id), 'warning');

                return false;
            }

            $service->transition($id, AdvisoryState::PUBLISHED, 0);

            return true;
        } catch (Throwable $e) {
            $this->logTask(Text::sprintf('PLG_TASK_VEL_LOG_EMBARGO_NOT_PUBLISHED', $id, $e->getMessage()), 'warning');

            return false;
        }
    }

    /**
     * Advisories linked to an abandonware case whose status is not set by hand.
     *
     * @return int[]  Advisory ids.
     *
     * @since __DEPLOY_VERSION__
     */
    private function abandonwareLinked(): array
    {
        return array_map('intval', $this->db->setQuery(
            $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__vel_advisories'))
                ->where($this->db->quoteName('abandonware_case_id') . ' IS NOT NULL')
                ->where($this->db->quoteName('status_override') . ' = 0')
                ->order($this->db->quoteName('id') . ' ASC')
        )->loadColumn() ?: []);
    }

    /**
     * An advisory linked to an abandonware case follows the case (VEL2-PRD §6.9.4).
     *
     * @param VelService $service The service.
     * @param int        $id      The advisory.
     *
     * @return bool  Whether its status changed.
     *
     * @since 4.0.0
     */
    private function reconcileAbandonware(VelService $service, int $id): bool
    {
        $before = (string) ($service->load($id)?->status ?? '');

        return $before !== $service->refreshStatus($id, 0)->value;
    }

    /**
     * Keep (or, with null, clear) where housekeeping goes on, in the task's own parameters. Only
     * that key is written; the scheduler does not write the parameters back after a run.
     *
     * @param ExecuteTaskEvent                    $event The event.
     * @param array{phase: string, after: int}|null $point The resume point.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    private function saveResumePoint(ExecuteTaskEvent $event, ?array $point): void
    {
        $taskId = $event->getTaskId();

        if ($taskId <= 0) {
            return;
        }

        $raw    = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select($this->db->quoteName('params'))
                ->from($this->db->quoteName('#__scheduler_tasks'))
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':id', $taskId, ParameterType::INTEGER)
        )->loadResult();
        $params = json_decode((string) $raw, true);
        $params = \is_array($params) ? $params : [];

        if ($point === null) {
            unset($params[self::RESUME_KEY]);
        } else {
            $params[self::RESUME_KEY] = $point;
        }

        // An object, so parameters that were empty are stored as {} as Joomla writes them.
        $json = json_encode((object) $params, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $this->db->setQuery(
            $this->db->getQuery(true)
                ->update($this->db->quoteName('#__scheduler_tasks'))
                ->set($this->db->quoteName('params') . ' = :params')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':params', $json)
                ->bind(':id', $taskId, ParameterType::INTEGER)
        )->execute();
    }

    /**
     * Boot com_vel so its listeners (notifications, cache drops) hear what the routines do.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function bootComponent(): void
    {
        try {
            Factory::getApplication()->bootComponent('com_vel');
        } catch (Throwable $e) {
            // Listeners are a convenience; the routine does not depend on them.
        }

        // The feed run messages quote the component's strings (run status, reasons).
        Factory::getApplication()->getLanguage()->load('com_vel', JPATH_ADMINISTRATOR . '/components/com_vel');
    }
}
