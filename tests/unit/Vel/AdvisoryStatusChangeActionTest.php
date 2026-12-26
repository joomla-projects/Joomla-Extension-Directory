<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Enum\AdvisoryState;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * Which permission changes the status of an advisory, by its editorial state.
 *
 * @since __DEPLOY_VERSION__
 */
final class AdvisoryStatusChangeActionTest extends TestCase
{
    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public static function setUpBeforeClass(): void
    {
        JLoader::registerNamespace('Jed\\Component\\Vel\\Administrator', \dirname(__DIR__, 3) . '/src/administrator/components/com_vel/src');
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAPublicAdvisoryNeedsThePublishPermission(): void
    {
        $this->assertSame('vel.publish', AdvisoryState::PUBLISHED->statusChangeAction());
        $this->assertSame('vel.publish', AdvisoryState::RETIRED->statusChangeAction());
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAnUnpublishedAdvisoryNeedsEditState(): void
    {
        $this->assertSame('core.edit.state', AdvisoryState::DRAFT->statusChangeAction());
        $this->assertSame('core.edit.state', AdvisoryState::READY->statusChangeAction());
    }
}
