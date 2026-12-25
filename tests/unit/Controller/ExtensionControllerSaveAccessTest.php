<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Controller;

use Jed\Component\Jed\Administrator\Controller\ExtensionController;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A backend save of a listing is filed against the listing opened for editing in the session,
 * so it is that listing the save must be allowed on - not the (absent) id in the request.
 *
 * @since __DEPLOY_VERSION__
 */
final class ExtensionControllerSaveAccessTest extends TestCase
{
    /**
     * @var mixed The application to put back after the test.
     *
     * @since __DEPLOY_VERSION__
     */
    private mixed $application = null;

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->application = Factory::$application;
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$application = $this->application;
    }

    /**
     * Whether a save with no id in the request is allowed.
     *
     * @param string[] $granted The actions the user holds on com_jed.
     * @param int      $liveId  The listing in `com_jed.edit.extension.live_id`.
     * @param int[]    $held    The ids FormController holds as opened for editing.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    private function allowSave(array $granted, int $liveId, array $held): bool
    {
        $user = $this->createMock(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn (string $action, ?string $asset = null) => $asset === 'com_jed' && \in_array($action, $granted, true)
        );
        $user->method('getAuthorisedCategories')->willReturn([]);

        $app = $this->createMock(AdministratorApplication::class);
        $app->method('getIdentity')->willReturn($user);
        $app->method('getLogger')->willReturn(new NullLogger());
        $app->method('getUserState')->willReturnCallback(
            static fn (string $key, $default = null) => match ($key) {
                'com_jed.edit.extension.live_id' => $liveId,
                'com_jed.edit.extension.id'      => $held,
                default                          => $default,
            }
        );

        Factory::$application = $app;

        $controller = new ExtensionController(['option' => 'com_jed', 'base_path' => JPATH_ADMINISTRATOR . '/components/com_content'], $this->createMock(MVCFactoryInterface::class), $app, new Input([]));

        $method = new \ReflectionMethod($controller, 'allowSave');

        return (bool) $method->invoke($controller, ['id' => 0], 'id');
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testCreateRightsDoNotSaveOverAnExistingListing(): void
    {
        $this->assertFalse($this->allowSave(['core.manage', 'core.create'], 74, [74]));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testEditRightsNeedTheListingToHaveBeenOpenedForEditing(): void
    {
        $this->assertFalse($this->allowSave(['core.manage', 'core.edit'], 74, []));
        $this->assertFalse($this->allowSave(['core.manage', 'core.edit'], 74, [12]));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAListingOpenedForEditingIsSaved(): void
    {
        $this->assertTrue($this->allowSave(['core.manage', 'core.edit'], 74, [12, 74]));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testANewListingNeedsCreateRights(): void
    {
        $this->assertTrue($this->allowSave(['core.manage', 'core.create'], 0, []));
        $this->assertFalse($this->allowSave(['core.manage', 'core.edit'], 0, []));
    }

    /**
     * A refused edit does not leave its id behind for the next save.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheLiveIdIsOnlyKeptForAnAllowedEdit(): void
    {
        $source = (string) file_get_contents(
            \dirname(__DIR__, 3) . '/src/administrator/components/com_jed/src/Controller/ExtensionController.php'
        );

        $this->assertMatchesRegularExpression(
            '/\$result = parent::edit\(\$key, \$urlVar\);.*?if \(\$result\) \{\s*Factory::getApplication\(\)->setUserState\(\'com_jed\.edit\.extension\.live_id\', \$editId\);/s',
            $source
        );
    }
}
