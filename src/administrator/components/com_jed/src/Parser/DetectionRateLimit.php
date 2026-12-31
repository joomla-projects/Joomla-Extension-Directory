<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Parser;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;

/**
 * How often one user may have a package detected (upload or GitHub release) in the new-listing
 * form.
 *
 * Each detection unpacks a zip and may make the server download one, so the AJAX endpoints are
 * limited per user. The attempts are kept in Joomla's cache (forced on, whatever the site's
 * caching setting) rather than in the session, so a fresh login does not reset them. Losing the
 * cache only resets the count; it never refuses anyone.
 *
 * @since __DEPLOY_VERSION__
 */
final class DetectionRateLimit
{
    /**
     * Detections one user may run per window. Enough to retry a few times and to submit several
     * extensions in one sitting.
     *
     * @since __DEPLOY_VERSION__
     */
    public const LIMIT = 10;

    /**
     * The window, in minutes.
     *
     * @since __DEPLOY_VERSION__
     */
    public const WINDOW_MINUTES = 60;

    /**
     * @since __DEPLOY_VERSION__
     */
    private const GROUP = 'com_jed_detection';

    /**
     * Count an attempt by this user, unless the limit is reached.
     *
     * @param int $userId The user.
     *
     * @return bool  True when the attempt may go ahead (and was counted).
     *
     * @since __DEPLOY_VERSION__
     */
    public static function hit(int $userId): bool
    {
        $cache = self::cache();
        $key   = 'user' . $userId;
        $now   = time();

        $stored = $cache->get($key, self::GROUP);
        $recent = self::recent(\is_array($stored) ? $stored : [], $now);

        if (\count($recent) >= self::LIMIT) {
            return false;
        }

        $recent[] = $now;
        $cache->store($recent, $key, self::GROUP);

        return true;
    }

    /**
     * The attempts that still count: inside the window ending now.
     *
     * @param array<int, mixed> $timestamps Earlier attempts (Unix times).
     * @param int               $now        The current Unix time.
     *
     * @return array<int, int>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function recent(array $timestamps, int $now): array
    {
        $since = $now - self::WINDOW_MINUTES * 60;

        return array_values(array_filter(
            array_map('intval', $timestamps),
            static fn (int $time): bool => $time > $since && $time <= $now
        ));
    }

    /**
     * @return OutputController
     *
     * @since __DEPLOY_VERSION__
     */
    private static function cache(): OutputController
    {
        /** @var OutputController $cache */
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
            'defaultgroup' => self::GROUP,
            'caching'      => true,
            'lifetime'     => self::WINDOW_MINUTES,
        ]);

        return $cache;
    }
}
