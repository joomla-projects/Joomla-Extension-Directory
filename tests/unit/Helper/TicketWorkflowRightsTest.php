<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Helper;

use PHPUnit\Framework\TestCase;

/**
 * Working a ticket in the backend takes more than access to the component: messages, status and
 * internal notes need the right to edit tickets, and running JED Checker its own action.
 *
 * @since __DEPLOY_VERSION__
 */
final class TicketWorkflowRightsTest extends TestCase
{
    /**
     * The body of one TicketController method.
     *
     * @param string $method The method name.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    private function body(string $method): string
    {
        $source = (string) file_get_contents(
            \dirname(__DIR__, 3) . '/src/administrator/components/com_jed/src/Controller/TicketController.php'
        );

        $start = strpos($source, 'public function ' . $method . '(');
        $this->assertNotFalse($start, $method . ' not found');

        $rest = substr($source, $start);
        $end  = strpos($rest, "\n    }");

        return $end === false ? $rest : substr($rest, 0, $end);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function tasks(): array
    {
        return [
            'send a message (and set the status)' => ['sendMessage', 'core.edit'],
            'store an internal note'              => ['storeInternalNote', 'core.edit'],
            'run JED Checker'                     => ['jedcheck', 'jed.checker.run'],
        ];
    }

    /**
     * @param string $method The task.
     * @param string $action The action it must ask for.
     *
     * @return void
     *
     * @dataProvider tasks
     *
     * @since __DEPLOY_VERSION__
     */
    public function testEachTaskAsksForItsRight(string $method, string $action): void
    {
        $body = $this->body($method);

        $this->assertStringContainsString("authorise('" . $action . "', 'com_jed')", $body);
        $this->assertStringNotContainsString("authorise('core.manage', 'com_jed')", $body);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheCheckerActionIsDeclaredAndNamed(): void
    {
        $root = \dirname(__DIR__, 3) . '/src/administrator/components/com_jed';
        $xml  = simplexml_load_file($root . '/access.xml');

        $this->assertNotFalse($xml);
        $this->assertCount(1, $xml->xpath('//section[@name="component"]/action[@name="jed.checker.run"]'));

        $strings = (string) file_get_contents($root . '/language/en-GB/com_jed.ini');

        $this->assertStringContainsString("\nCOM_JED_ACTION_CHECKER_RUN=", $strings);
        $this->assertStringContainsString("\nCOM_JED_ACTION_CHECKER_RUN_DESC=", $strings);
    }

    /**
     * The Run button is only offered to users who may run the checker.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheRunButtonFollowsTheAction(): void
    {
        $root   = \dirname(__DIR__, 3) . '/src/administrator/components/com_jed';
        $model  = (string) file_get_contents($root . '/src/Model/TicketModel.php');
        $layout = (string) file_get_contents($root . '/layouts/ticket/jedchecker.php');

        $this->assertStringContainsString("'mayRun'    => \$this->getCurrentUser()->authorise('jed.checker.run', 'com_jed')", $model);
        $this->assertStringContainsString('$package !== null && $mayRun', $layout);
    }
}
