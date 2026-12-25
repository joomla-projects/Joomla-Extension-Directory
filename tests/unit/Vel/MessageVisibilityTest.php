<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Enum\MessageVisibility;
use Jed\Component\Vel\Administrator\Enum\ParticipantRole;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * Who reads which message of a VEL case.
 *
 * @since __DEPLOY_VERSION__
 */
final class MessageVisibilityTest extends TestCase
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
    public function testAnOtherParticipantReadsNothing(): void
    {
        foreach (MessageVisibility::cases() as $visibility) {
            $this->assertFalse($visibility->readableBy(ParticipantRole::OTHER), $visibility->value);
        }
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testEveryoneInTheCaseMeansTheTeamReportersAndVendors(): void
    {
        $this->assertTrue(MessageVisibility::ALL->readableBy(ParticipantRole::TEAM));
        $this->assertTrue(MessageVisibility::ALL->readableBy(ParticipantRole::REPORTER));
        $this->assertTrue(MessageVisibility::ALL->readableBy(ParticipantRole::VENDOR));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheOtherVisibilitiesAreUnchanged(): void
    {
        $this->assertTrue(MessageVisibility::TEAM->readableBy(ParticipantRole::TEAM));
        $this->assertFalse(MessageVisibility::TEAM->readableBy(ParticipantRole::REPORTER));
        $this->assertFalse(MessageVisibility::TEAM->readableBy(ParticipantRole::VENDOR));

        $this->assertTrue(MessageVisibility::REPORTER->readableBy(ParticipantRole::REPORTER));
        $this->assertFalse(MessageVisibility::REPORTER->readableBy(ParticipantRole::VENDOR));

        $this->assertTrue(MessageVisibility::VENDOR->readableBy(ParticipantRole::VENDOR));
        $this->assertFalse(MessageVisibility::VENDOR->readableBy(ParticipantRole::REPORTER));
    }
}
