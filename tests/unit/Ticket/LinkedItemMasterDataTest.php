<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Ticket;

use Jed\Component\Jed\Administrator\Model\TicketModel;
use Jed\Component\Jed\Administrator\Table\TicketTable;
use Jed\Component\Jed\Administrator\Ticket\AbandonwareTicketHandler;
use Jed\Component\Jed\Administrator\Ticket\VulnerabilityTicketHandler;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * A ticket shows the master data of a VEL advisory or an abandonware case only when that record is
 * public, or to a user who may manage the component it belongs to.
 *
 * @since __DEPLOY_VERSION__
 */
final class LinkedItemMasterDataTest extends UnitTestCase
{
    /**
     * @param string[] $granted "action asset" pairs the user holds.
     *
     * @return User
     *
     * @since __DEPLOY_VERSION__
     */
    private function user(array $granted): User
    {
        $user = $this->createMock(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn (string $action, ?string $asset = null) => \in_array($action . ' ' . $asset, $granted, true)
        );

        return $user;
    }

    /**
     * A database that answers every single-row read with $row and every list with nothing.
     *
     * @param object $row The row.
     *
     * @return DatabaseInterface
     *
     * @since __DEPLOY_VERSION__
     */
    private function db(object $row): DatabaseInterface
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('getQuery')->willReturnCallback(fn () => $this->getQueryStub($db));
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadObject')->willReturn($row);
        $db->method('loadObjectList')->willReturn([]);
        $db->method('loadResult')->willReturn(0);

        return $db;
    }

    /**
     * @return array<string, array{0: string, 1: string[], 2: bool}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function advisories(): array
    {
        $staff = ['core.manage com_jed', 'core.edit com_jed'];

        return [
            'draft, JED staff'     => ['draft', $staff, false],
            'ready, JED staff'     => ['ready', $staff, false],
            'draft, VEL team'      => ['draft', ['core.manage com_vel'], true],
            'published, JED staff' => ['published', $staff, true],
            'retired, JED staff'   => ['retired', $staff, true],
        ];
    }

    /**
     * @param string   $state   The advisory state.
     * @param string[] $granted The user's rights.
     * @param bool     $shown   Whether the master data is shown.
     *
     * @return void
     *
     * @dataProvider advisories
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAnAdvisoryIsShownWhenPublicOrToTheVelTeam(string $state, array $granted, bool $shown): void
    {
        $advisory = (object) ['id' => 57, 'title' => 'Embargoed', 'state' => $state, 'cve_id' => 'CVE-2026-0001'];
        $handler  = new VulnerabilityTicketHandler($this->db($advisory), $this->user($granted));

        $data = $handler->getMasterData(57);

        $this->assertSame($shown, $data !== null);
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string[], 3: bool}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function cases(): array
    {
        $staff = ['core.manage com_jed', 'core.edit com_jed'];

        return [
            'reviewing, JED staff'            => [0, 'reviewing', $staff, false],
            'marked but unpublished, staff'   => [0, 'abandoned', $staff, false],
            'published but not marked, staff' => [1, 'owner_contacted', $staff, false],
            'reviewing, abandonware team'     => [0, 'reviewing', ['core.manage com_abandonware'], true],
            'public marker, JED staff'        => [1, 'abandoned', $staff, true],
        ];
    }

    /**
     * @param int      $published The case's published flag.
     * @param string   $status    The case status.
     * @param string[] $granted   The user's rights.
     * @param bool     $shown     Whether the master data is shown.
     *
     * @return void
     *
     * @dataProvider cases
     *
     * @since __DEPLOY_VERSION__
     */
    public function testACaseIsShownWhenPublicOrToTheAbandonwareTeam(int $published, string $status, array $granted, bool $shown): void
    {
        $case    = (object) ['id' => 9, 'published' => $published, 'status' => $status, 'extension_id' => 74, 'signals' => '[]'];
        $handler = new AbandonwareTicketHandler($this->db($case), $this->user($granted));

        $this->assertSame($shown, $handler->getMasterData(9) !== null);

        // The listing behind the case still drives the JED Checker tab, whoever looks.
        $this->assertSame(74, $handler->getExtensionId(9));
    }

    /**
     * The backend ticket form cannot move a ticket to another linked item.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheBackendSaveKeepsTheStoredLink(): void
    {
        $saved = null;
        $table = $this->createMock(TicketTable::class);
        $table->method('load')->willReturnCallback(static function () use ($table): bool {
            $table->id               = 5;
            $table->linked_item_type = 1;
            $table->linked_item_id   = 74;

            return true;
        });
        $table->method('save')->willReturnCallback(static function ($data) use (&$saved): bool {
            $saved = $data;

            return true;
        });

        $model = $this->getMockBuilder(TicketModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTable'])
            ->getMock();
        $model->method('getTable')->willReturn($table);

        $this->assertTrue($model->save(['id' => 5, 'ticket_subject' => 'x', 'linked_item_type' => 11, 'linked_item_id' => 57]));
        $this->assertSame(1, $saved['linked_item_type']);
        $this->assertSame(74, $saved['linked_item_id']);
        $this->assertSame('x', $saved['ticket_subject']);
    }
}
