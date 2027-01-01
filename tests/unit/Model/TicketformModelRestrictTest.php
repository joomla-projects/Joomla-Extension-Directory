<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Model;

use Jed\Component\Jed\Site\Model\TicketformModel;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\User;
use PHPUnit\Framework\TestCase;

/**
 * What the front-end ticket form lets an ordinary requester set.
 *
 * Requesters open new tickets. They must not be able to name an existing ticket, change who it
 * belongs to, or set the fields the JED team works with - whatever the form posts.
 *
 * @since 4.0.0
 */
final class TicketformModelRestrictTest extends TestCase
{
    /**
     * @var mixed The application to put back after the test.
     */
    private mixed $application = null;

    protected function setUp(): void
    {
        $this->application = Factory::$application;

        $user     = $this->createStub(User::class);
        $user->id = 42;

        $app = $this->createStub(CMSApplication::class);
        $app->method('getIdentity')->willReturn($user);

        Factory::$application = $app;
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;
    }

    /**
     * The row the model hands to the table for what the form posted.
     */
    private function rowFor(array $data): array
    {
        $row   = null;
        $table = $this->createMock(Table::class);

        // False ends save() here, before it writes messages and sends mail.
        $table->expects($this->once())->method('save')->willReturnCallback(
            static function ($src) use (&$row): bool {
                $row = $src;

                return false;
            }
        );

        $model = $this->getMockBuilder(TicketformModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTable'])
            ->getMock();
        $model->method('getTable')->willReturn($table);

        $this->assertFalse($model->save($data));

        return $row;
    }

    public function testExistingTicketIdAndStaffFieldsAreIgnored(): void
    {
        $row = $this->rowFor([
            'id'             => 12,
            'ticket_subject' => 'Help',
            'ticket_text'    => 'Please',
            'ticket_status'  => 3,
            'allocated_to'   => 5,
            'internal_notes' => 'injected',
            'state'          => 0,
            'parent_id'      => 4,
        ]);

        $this->assertSame(0, $row['id'], 'a requester can only open a new ticket');
        $this->assertSame(0, $row['ticket_status']);
        $this->assertSame(0, $row['allocated_to']);
        $this->assertSame('', $row['internal_notes']);
        $this->assertSame(1, $row['state']);
        $this->assertSame(-1, $row['parent_id']);
        $this->assertSame('Help', $row['ticket_subject']);
        $this->assertSame('Please', $row['ticket_text']);
    }

    public function testTheTicketBelongsToTheRequesterWhateverTheFormSaid(): void
    {
        $this->assertSame(42, $this->rowFor(['created_by' => 999, 'ticket_subject' => 'x'])['created_by']);
    }

    public function testALinkToAnItemTypeOnlyStaffUseIsDropped(): void
    {
        foreach ([8, 9, 10, 11] as $staffType) {
            $row = $this->rowFor(['linked_item_type' => $staffType, 'linked_item_id' => 77]);

            $this->assertSame(0, $row['linked_item_type'], 'type ' . $staffType);
            $this->assertSame(0, $row['linked_item_id'], 'type ' . $staffType);
        }
    }

    public function testTheQueueAndTheUploadFieldsAreNotTakenFromTheForm(): void
    {
        $row = $this->rowFor([
            'ticket_subject'          => 'x',
            'allocated_group'         => 7,
            'uploaded_files_preview'  => '<p>injected</p>',
            'uploaded_files_location' => 'https://example.invalid/file',
        ]);

        $this->assertSame(0, $row['allocated_group'], 'a plain ticket waits unallocated');
        $this->assertSame('', $row['uploaded_files_preview']);
        $this->assertSame('', $row['uploaded_files_location']);
    }

    public function testReportsAreRoutedToTheirSpecialists(): void
    {
        $this->assertSame(4, TicketformModel::queueFor(9, 0), 'Reported Review');
        $this->assertSame(4, TicketformModel::queueFor(0, 2), 'linked to a review');
        $this->assertSame(3, TicketformModel::queueFor(10, 0), 'Reported Extension');
        $this->assertSame(3, TicketformModel::queueFor(0, 1), 'linked to a listing');
        $this->assertSame(0, TicketformModel::queueFor(2, 1), 'support for an own listing');
        $this->assertSame(0, TicketformModel::queueFor(4, 0), 'a general ticket');
    }
}
