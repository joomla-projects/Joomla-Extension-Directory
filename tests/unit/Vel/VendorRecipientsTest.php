<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Enum\ParticipantRole;
use Jed\Component\Vel\Administrator\Service\MessageService;
use Jed\Component\Vel\Administrator\Service\ReportService;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * Who a VEL vendor notification goes to, and which existing participant may be used as a vendor.
 *
 * @since __DEPLOY_VERSION__
 */
final class VendorRecipientsTest extends TestCase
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
    public function testRecipientsAreListingContactsConfirmedVendorsAndTheTypedAddress(): void
    {
        $recipients = ReportService::vendorRecipients(
            ['Owner@Example.org' => ['name' => 'Owner', 'user_id' => 5]],
            [(object) ['email' => 'security@vendor.example', 'name' => 'Vendor', 'user_id' => null]],
            ' Typed@Vendor.example ',
            'Typed'
        );

        $this->assertSame(['owner@example.org', 'security@vendor.example', 'typed@vendor.example'], array_keys($recipients));
        $this->assertSame(['name' => 'Owner', 'user_id' => 5], $recipients['owner@example.org']);
        $this->assertSame(['name' => 'Typed', 'user_id' => null], $recipients['typed@vendor.example']);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testInvalidOrEmptyAddressesAreLeftOut(): void
    {
        $this->assertSame([], ReportService::vendorRecipients([], [(object) ['email' => 'not-an-address']], '', ''));
        $this->assertSame([], ReportService::vendorRecipients(['' => ['name' => 'x']], [], 'nope', 'x'));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAParticipantInAnotherRoleIsNotTakenOver(): void
    {
        $this->assertTrue(MessageService::roleConflicts('reporter', ParticipantRole::VENDOR));
        $this->assertTrue(MessageService::roleConflicts('vendor', ParticipantRole::REPORTER));
        $this->assertTrue(MessageService::roleConflicts('team', ParticipantRole::VENDOR));

        $this->assertFalse(MessageService::roleConflicts('vendor', ParticipantRole::VENDOR));
        $this->assertFalse(MessageService::roleConflicts('reporter', ParticipantRole::REPORTER));
        $this->assertFalse(MessageService::roleConflicts('other', ParticipantRole::VENDOR));
    }
}
