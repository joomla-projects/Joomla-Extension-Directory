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
 * How much one run of a VEL scheduled task may do.
 *
 * A task can run inside a web request (the lazy scheduler, "Run Test", web cron), where going past
 * the server's time limit ends in an HTTP 500 without a log entry. So every routine works in
 * portions: it starts new work only while its time budget lasts, never takes more than a capped
 * batch, and tells the scheduler to run it again when work is left.
 *
 * The budget is when the last unit of work may *start*: one more unit can still take its own time
 * (an outbound feed request is capped at {@see \Jed\Component\Vel\Administrator\Feed\FeedRunner::STEP_HTTP_TIMEOUT}).
 *
 * @since __DEPLOY_VERSION__
 */
final class RunBudget
{
    /**
     * Default, smallest and largest time budget, in seconds.
     *
     * @since __DEPLOY_VERSION__
     */
    public const DEFAULT_SECONDS = 15;
    public const MIN_SECONDS     = 5;
    public const MAX_SECONDS     = 300;

    /**
     * @var callable(): float
     *
     * @since __DEPLOY_VERSION__
     */
    private $clock;

    /**
     * @since __DEPLOY_VERSION__
     */
    private readonly float $deadline;

    /**
     * @param int           $seconds The time budget; clamped to MIN_SECONDS..MAX_SECONDS.
     * @param callable|null $clock   Returns the current time in seconds (tests); microtime(true) by default.
     *
     * @since __DEPLOY_VERSION__
     */
    public function __construct(int $seconds = self::DEFAULT_SECONDS, ?callable $clock = null)
    {
        $this->clock    = $clock ?? static fn (): float => microtime(true);
        $this->deadline = ($this->clock)() + self::seconds($seconds);
    }

    /**
     * The budget from a task's `time_budget` parameter.
     *
     * @param object|null   $params The task parameters.
     * @param callable|null $clock  See the constructor.
     *
     * @return self
     *
     * @since __DEPLOY_VERSION__
     */
    public static function fromParams(?object $params, ?callable $clock = null): self
    {
        $value = $params->time_budget ?? null;

        return new self($value === null || $value === '' ? self::DEFAULT_SECONDS : (int) $value, $clock);
    }

    /**
     * A time budget in seconds, within the allowed range.
     *
     * @param int $seconds The requested budget.
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    public static function seconds(int $seconds): int
    {
        return max(self::MIN_SECONDS, min(self::MAX_SECONDS, $seconds));
    }

    /**
     * A batch size from a task parameter: at least 1, at most $max.
     *
     * @param mixed $value   The parameter value.
     * @param int   $default When the parameter is not set.
     * @param int   $max     The cap.
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    public static function batch(mixed $value, int $default, int $max): int
    {
        $size = $value === null || $value === '' ? $default : (int) $value;

        return max(1, min($max, $size));
    }

    /**
     * Whether the budget is used up.
     *
     * @return boolean
     *
     * @since __DEPLOY_VERSION__
     */
    public function isUsedUp(): bool
    {
        return ($this->clock)() >= $this->deadline;
    }

    /**
     * Whole seconds left, at least 1: for a service that takes a budget in seconds and always does
     * one unit of work.
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    public function remainingSeconds(): int
    {
        return max(1, (int) ceil($this->deadline - ($this->clock)()));
    }

    /**
     * A callable that says whether the budget is used up, for services that take one.
     *
     * @return callable(): bool
     *
     * @since __DEPLOY_VERSION__
     */
    public function timeUp(): callable
    {
        return fn (): bool => $this->isUsedUp();
    }
}
