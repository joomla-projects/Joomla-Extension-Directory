<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Controller;

use Jed\Component\Jed\Administrator\Controller\DisplayController;
use Jed\Component\Vel\Administrator\Controller\DisplayController as VelDisplayController;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * An edit layout opens only for a record held as opened for editing through its edit task, which
 * checks the right to edit; a `template:` prefix does not get around that.
 *
 * @since __DEPLOY_VERSION__
 */
final class EditLayoutHeldIdTest extends TestCase
{
    /**
     * Where com_jed's display controller sends the request back to, or null to let it through.
     *
     * @param string $view   The requested view.
     * @param string $layout The requested layout.
     * @param int    $id     The requested id.
     * @param int[]  $held   The ids held for `com_jed.edit.<view>`.
     *
     * @return string|null
     *
     * @since __DEPLOY_VERSION__
     */
    private function fallback(string $view, string $layout, int $id, array $held): ?string
    {
        $app = $this->createMock(AdministratorApplication::class);
        $app->method('getLogger')->willReturn(new NullLogger());
        $app->method('getUserState')->willReturnCallback(
            static fn (string $key, $default = null) => $key === 'com_jed.edit.' . strtolower($view) . '.id' ? $held : $default
        );

        $controller = new DisplayController(
            ['option' => 'com_jed', 'base_path' => JPATH_ADMINISTRATOR . '/components/com_content'],
            $this->createMock(MVCFactoryInterface::class),
            $app,
            new Input([])
        );

        $method = new \ReflectionMethod($controller, 'unheldEditFallback');

        return $method->invoke($controller, $view, $layout, $id);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function unheldEdits(): array
    {
        return [
            'ticket'                => ['ticket', 'edit', 'tickets'],
            'ticket, prefixed'      => ['ticket', '_:edit', 'tickets'],
            'extension'             => ['extension', 'edit', 'extensions'],
            'extension, edit part'  => ['extension', 'edit_approve_body', 'extensions'],
            'extension, upper case' => ['Extension', 'Edit', 'extensions'],
            'review'                => ['review', 'edit', 'reviews'],
            'organisation'          => ['organisation', 'edit', 'organisations'],
            'extension image'       => ['extensionimage', 'edit', 'extensionimages'],
        ];
    }

    /**
     * @param string $view   The view.
     * @param string $layout The layout.
     * @param string $list   The list it falls back to.
     *
     * @return void
     *
     * @dataProvider unheldEdits
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAnEditLayoutForARecordNotHeldIsSentBackToTheList(string $view, string $layout, string $list): void
    {
        $this->assertSame($list, $this->fallback($view, $layout, 12, [7]));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAHeldRecordANewRecordAndOtherLayoutsGoAhead(): void
    {
        $this->assertNull($this->fallback('ticket', 'edit', 12, [7, 12]));
        $this->assertNull($this->fallback('ticket', 'edit', 0, []));
        $this->assertNull($this->fallback('extension', 'compare', 12, []));
        $this->assertNull($this->fallback('tickets', 'edit', 12, []));
    }

    /**
     * com_vel's display controller compares the layout as the view renders it.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testComVelNormalisesTheLayoutBeforeItsEditCheck(): void
    {
        $this->assertSame('edit', VelDisplayController::normaliseLayout('_:edit'));
        $this->assertSame('edit_cve', VelDisplayController::normaliseLayout('atum:Edit_Cve'));
        $this->assertSame('edit', VelDisplayController::normaliseLayout('e dit'));
        $this->assertSame('default', VelDisplayController::normaliseLayout('default'));
    }
}
