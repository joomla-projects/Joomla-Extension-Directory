<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Parser;

use Jed\Component\Jed\Administrator\Parser\DetectionRateLimit;
use PHPUnit\Framework\TestCase;

/**
 * Which earlier package detections count against a user's limit.
 *
 * @since __DEPLOY_VERSION__
 */
final class DetectionRateLimitTest extends TestCase
{
    public function testOnlyAttemptsInsideTheWindowCount(): void
    {
        $now    = 1_800_000_000;
        $window = DetectionRateLimit::WINDOW_MINUTES * 60;

        $this->assertSame(
            [$now - $window + 1, $now - 10, $now],
            DetectionRateLimit::recent([$now - $window - 5, $now - $window, $now - $window + 1, $now - 10, $now], $now)
        );
    }

    public function testFutureAndGarbageEntriesDoNotCount(): void
    {
        $now = 1_800_000_000;

        $this->assertSame([$now - 1], DetectionRateLimit::recent([$now + 60, 'junk', $now - 1], $now));
    }

    public function testBothDetectionTasksAreLimited(): void
    {
        $source = (string) file_get_contents(
            \dirname(__DIR__, 3) . '/src/components/com_jed/src/Controller/NewextensionController.php'
        );

        foreach (['public function uploadFile(', 'public function readGit('] as $signature) {
            $start = strpos($source, $signature);
            $this->assertNotFalse($start);
            $body = substr($source, $start, (int) strpos($source, "\n    }", $start) - $start);

            $this->assertStringContainsString('$this->withinDetectionLimit()', $body, $signature);
        }
    }
}
