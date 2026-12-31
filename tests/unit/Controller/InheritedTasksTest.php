<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Controller;

use Jed\Component\Abandonware\Site\Controller\ReportController;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Controller\FormController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tasks a controller offers must be tasks that work.
 *
 * @since __DEPLOY_VERSION__
 */
final class InheritedTasksTest extends TestCase
{
    /**
     * The repository root.
     *
     * @since __DEPLOY_VERSION__
     */
    private const ROOT = __DIR__ . '/../../..';

    /**
     * The public abandonware report form has one task, and none of FormController's.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheReportControllerOffersOnlySubmit(): void
    {
        $this->assertFalse(is_subclass_of(ReportController::class, FormController::class));
        $this->assertSame(BaseController::class, get_parent_class(ReportController::class));

        $own = array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            array_filter(
                (new ReflectionClass(ReportController::class))->getMethods(ReflectionMethod::IS_PUBLIC),
                static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === ReportController::class
            )
        );

        $this->assertSame(['submit'], array_values($own));
    }

    /**
     * A "Duplicate" toolbar button only where the controller and the model can duplicate.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testDuplicateButtonsHaveAWorkingTask(): void
    {
        $base = self::ROOT . '/src/administrator/components/com_jed/src';

        foreach (glob($base . '/View/*/HtmlView.php') ?: [] as $view) {
            preg_match_all("/->task\\('([a-z]+)\\.duplicate'\\)/", (string) file_get_contents($view), $matches);

            foreach ($matches[1] as $controller) {
                $controllerFile = $base . '/Controller/' . ucfirst($controller) . 'Controller.php';

                $this->assertFileExists($controllerFile, $view . ' has a Duplicate button without a controller.');
                $this->assertStringContainsString(
                    'function duplicate(',
                    (string) file_get_contents($controllerFile),
                    $view . ' has a Duplicate button but ' . basename($controllerFile) . ' has no duplicate task.'
                );
            }
        }

        // The controllers whose models never had duplicate() no longer offer the task.
        foreach (['Extensions', 'Reviews', 'Extensionimages'] as $name) {
            $this->assertStringNotContainsString(
                'function duplicate(',
                (string) file_get_contents($base . '/Controller/' . $name . 'Controller.php')
            );
        }
    }
}
