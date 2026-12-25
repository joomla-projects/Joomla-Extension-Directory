<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Tickets;

use Jed\Component\Jed\Administrator\Traits\TicketHandlingTrait;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\TestCase;

/**
 * A decision about a listing is written on a ticket of the listing's developer, not on the newest
 * ticket anybody opened about the listing.
 *
 * @since __DEPLOY_VERSION__
 */
final class LinkedTicketRecipientTest extends TestCase
{
    private function condition(): string
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('quoteName')->willReturnCallback(
            static fn ($name, $as = null): string => '`' . $name . '`' . ($as !== null ? ' AS `' . $as . '`' : '')
        );

        $holder = new class () {
            use TicketHandlingTrait;
        };

        return $holder::ticketByListingMemberCondition($db);
    }

    public function testTheTicketMustBeOpenedByAnActiveMemberOfTheOwningOrganisation(): void
    {
        $condition = $this->condition();

        $this->assertStringContainsString('`tom.organisation_id` = `e.organisation_id`', $condition);
        $this->assertStringContainsString('`tom.user_id` = `t.created_by`', $condition);
        $this->assertStringContainsString('`tom.state` = 1', $condition, 'only an active membership counts');
    }

    public function testAnUnmigratedListingFallsBackToItsOwner(): void
    {
        $this->assertStringContainsString(
            '(`e.organisation_id` IS NULL AND `e.owner` = `t.created_by`)',
            $this->condition()
        );
    }

    public function testTheLookupForAListingUsesTheCondition(): void
    {
        $source = (string) file_get_contents(
            \dirname(__DIR__, 3) . '/src/administrator/components/com_jed/src/Traits/TicketHandlingTrait.php'
        );
        $start = strpos($source, 'public function recordOnLinkedTicket(');
        $this->assertNotFalse($start);
        $body = substr($source, $start, (int) strpos($source, "\n    }", $start) - $start);

        $this->assertMatchesRegularExpression(
            '/TicketType::Extension\).*?self::ticketByListingMemberCondition\(\$db\).*?->setQuery\(\$query/s',
            $body
        );
    }
}
