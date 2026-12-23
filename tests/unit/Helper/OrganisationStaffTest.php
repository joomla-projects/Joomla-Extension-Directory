<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Helper;

use Jed\Component\Jed\Administrator\Organisation\OrganisationService;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use PHPUnit\Framework\TestCase;

/**
 * Staff for organisations pass every role check, including adding themselves and choosing the
 * primary contact, so being staff takes the forced-transfer permission, not core.edit.
 *
 * @since __DEPLOY_VERSION__
 */
final class OrganisationStaffTest extends TestCase
{
    /**
     * @var Container|null
     *
     * @since __DEPLOY_VERSION__
     */
    private ?Container $container = null;

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->container = Factory::$container;
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$container = $this->container;
    }

    /**
     * A service whose user 42 holds exactly the given actions on com_jed.
     *
     * @param string[] $granted The actions.
     *
     * @return OrganisationService
     *
     * @since __DEPLOY_VERSION__
     */
    private function serviceFor(array $granted): OrganisationService
    {
        $user = $this->createMock(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn (string $action, ?string $asset = null) => $asset === 'com_jed' && \in_array($action, $granted, true)
        );

        $factory = $this->createMock(UserFactoryInterface::class);
        $factory->method('loadUserById')->willReturn($user);

        $container = new Container();
        $container->set(UserFactoryInterface::class, $factory);
        Factory::$container = $container;

        return new OrganisationService($this->createMock(DatabaseInterface::class));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testEditRightsDoNotMakeAUserStaff(): void
    {
        $this->assertFalse($this->serviceFor(['core.manage', 'core.edit', 'core.edit.state', 'core.create'])->isStaff(42));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheForcedTransferPermissionMakesAUserStaff(): void
    {
        $this->assertSame('jed.transfer.force', OrganisationService::STAFF_ACTION);
        $this->assertTrue($this->serviceFor(['jed.transfer.force'])->isStaff(42));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testNobodyIsStaffWithoutAnAccount(): void
    {
        $this->assertFalse($this->serviceFor(['jed.transfer.force'])->isStaff(0));
    }

    /**
     * The backend member actions ask for the same permission before calling the service.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheBackendMemberActionsAskForTheStaffPermission(): void
    {
        $source = (string) file_get_contents(
            \dirname(__DIR__, 3) . '/src/administrator/components/com_jed/src/Controller/OrganisationController.php'
        );

        $this->assertStringContainsString('authorise(OrganisationService::STAFF_ACTION, \'com_jed\')', $source);
        $this->assertStringNotContainsString("authorise('core.edit'", $source);
    }
}
