<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Access;

use Jed\Component\Jed\Administrator\Access\JedAccessHelper;
use Jed\Component\Jed\Administrator\Enum\TicketType;
use Jed\Component\Jed\Administrator\Organisation\OrganisationAccess;
use Jed\Component\Jed\Site\Model\TicketformModel;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\TestCase;

/**
 * The per-user bans and privileges hold on every write path, and the people who hand them out
 * cannot use them on Super Users and fellow staff.
 *
 * @since __DEPLOY_VERSION__
 */
final class PrivilegeEnforcementTest extends TestCase
{
    /**
     * A source file of the package.
     */
    private function source(string $path): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3) . '/src/' . $path);
    }

    /**
     * One method body, so a match elsewhere in the file cannot make a test pass.
     */
    private function methodBody(string $source, string $signature): string
    {
        $start = strpos($source, $signature);
        $this->assertNotFalse($start, $signature . ' not found');

        $rest = substr($source, $start);
        $end  = strpos($rest, "\n    }");

        return $end === false ? $rest : substr($rest, 0, $end);
    }

    /**
     * A user stub that answers authorise() from a list of [action, asset] pairs it holds.
     *
     * @param int                         $id      The user id.
     * @param array<int, array{0: string, 1: string|null}> $granted What it may do.
     */
    private function user(int $id, array $granted): User
    {
        $user     = $this->createStub(User::class);
        $user->id = $id;
        $user->method('authorise')->willReturnCallback(
            static fn (string $action, ?string $asset = null): bool => \in_array([$action, $asset], $granted, true)
        );

        return $user;
    }

    public function testReportsAreRecognised(): void
    {
        $this->assertTrue(TicketformModel::isReport(9, 0), 'Reported Review');
        $this->assertTrue(TicketformModel::isReport(10, 0), 'Reported Extension');
        $this->assertTrue(TicketformModel::isReport(0, TicketType::Review->value));
        $this->assertTrue(TicketformModel::isReport(0, TicketType::Extension->value));
    }

    public function testSupportTicketsAreNotReports(): void
    {
        $this->assertFalse(TicketformModel::isReport(2, TicketType::Extension->value), 'support for an own listing');
        $this->assertFalse(TicketformModel::isReport(4, 0), 'a general ticket');
        $this->assertFalse(TicketformModel::isReport(0, 0));
    }

    public function testTheTicketFormAsksForTheReportPrivilege(): void
    {
        $body = $this->methodBody($this->source('components/com_jed/src/Model/TicketformModel.php'), 'public function save(');

        $this->assertMatchesRegularExpression('/self::isReport\(.*?JedAccessHelper::assertMay\(.*?Privilege::REPORT\)/s', $body);
    }

    public function testTheOtherWritePathsAskForAPrivilege(): void
    {
        $extension = $this->methodBody($this->source('components/com_jed/src/Controller/ExtensionController.php'), 'public function setOnlineState(');
        $this->assertStringContainsString('Privilege::EDIT_LISTING', $extension);

        $review = $this->source('components/com_jed/src/Controller/ReviewController.php');
        $this->assertStringContainsString('Privilege::EDIT_LISTING', $this->methodBody($review, 'public function saveResponse('));
        $this->assertStringContainsString('Privilege::EDIT_LISTING', $this->methodBody($review, 'public function deleteResponse('));

        $new = $this->source('components/com_jed/src/Controller/NewextensionController.php');
        $this->assertStringContainsString('assertMayCreateListing(', $this->methodBody($new, 'public function uploadFile('));
        $this->assertStringContainsString('assertMayCreateListing(', $this->methodBody($new, 'public function readGit('));

        $service = $this->source('administrator/components/com_jed/src/Organisation/OrganisationService.php');
        $this->assertStringContainsString('JedAccessHelper::assertMay($actorId', $this->methodBody($service, 'private function assertAdmin('));
        $this->assertStringContainsString('JedAccessHelper::assertMay($actorId', $this->methodBody($service, 'public function setPrimary('));
    }

    public function testTheVelSpamDecisionKeepsTheSameLimitsOnWithdrawingAPrivilege(): void
    {
        $spam = $this->methodBody($this->source('administrator/components/com_vel/src/Controller/ReportController.php'), 'public function spam(');

        $this->assertMatchesRegularExpression('/JedAccessHelper::mayDecideAbout\(.*?INSERT INTO/s', $spam);
    }

    public function testADisabledOrganisationGrantsNoVisibility(): void
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnCallback(
            static fn ($name, $as = null): string => '`' . $name . '`' . ($as !== null ? ' AS `' . $as . '`' : '')
        );

        $condition = OrganisationAccess::memberCondition($db, 'a', 5);

        $this->assertStringContainsString('`#__jed_organisations` AS `joo`', $condition);
        $this->assertStringContainsString('`joo.state` = 1', $condition);
        $this->assertStringContainsString('`jom.user_id` = 5', $condition);
        $this->assertSame('0', OrganisationAccess::memberCondition($db, 'a', 0), 'a guest is nobody\'s member');
    }

    public function testAnOrdinaryUserCanBeDecidedAboutByAnyBanHolder(): void
    {
        $actor  = $this->user(2, [['jed.user.ban', 'com_jed'], ['core.manage', 'com_jed']]);
        $target = $this->user(3, []);

        $this->assertTrue(JedAccessHelper::mayDecideAbout($actor, $target));
    }

    public function testStaffAreOnlyDecidedAboutByAComponentAdministrator(): void
    {
        $staff    = $this->user(3, [['core.manage', 'com_jed']]);
        $banOnly  = $this->user(2, [['jed.user.ban', 'com_jed'], ['core.manage', 'com_jed']]);
        $jedAdmin = $this->user(4, [['core.manage', 'com_jed'], ['core.admin', 'com_jed']]);

        $this->assertFalse(JedAccessHelper::mayDecideAbout($banOnly, $staff));
        $this->assertTrue(JedAccessHelper::mayDecideAbout($jedAdmin, $staff));
    }

    public function testASuperUserIsOnlyDecidedAboutByAnotherSuperUser(): void
    {
        $all      = [['core.admin', null], ['core.manage', 'com_jed'], ['core.admin', 'com_jed']];
        $super    = $this->user(3, $all);
        $jedAdmin = $this->user(4, [['core.manage', 'com_jed'], ['core.admin', 'com_jed']]);

        $this->assertFalse(JedAccessHelper::mayDecideAbout($jedAdmin, $super));
        $this->assertTrue(JedAccessHelper::mayDecideAbout($this->user(5, $all), $super));
    }
}
