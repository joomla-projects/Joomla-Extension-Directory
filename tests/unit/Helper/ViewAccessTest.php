<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Helper;

use Exception;
use Jed\Component\Jed\Administrator\Helper\ViewAccess;
use Joomla\CMS\User\User;
use PHPUnit\Framework\TestCase;

/**
 * The edit, history and compare layouts show a whole record, so they can be requested directly
 * only by a user who may edit.
 *
 * @since 4.0.0
 */
final class ViewAccessTest extends TestCase
{
    /**
     * @param string[] $granted The actions the user holds on the component.
     */
    private function user(array $granted): User
    {
        $user = $this->createMock(User::class);
        $user->method('authorise')->willReturnCallback(static fn (string $action) => \in_array($action, $granted, true));

        return $user;
    }

    public function testTheListLayoutNeedsNoEditRight(): void
    {
        ViewAccess::check($this->user([]), 'com_jed', 'default');

        $this->addToAssertionCount(1);
    }

    /**
     * @dataProvider recordLayouts
     */
    public function testARecordLayoutIsRefusedWithoutAnyEditRight(string $layout): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionCode(403);

        ViewAccess::check($this->user(['core.manage']), 'com_jed', $layout);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function recordLayouts(): array
    {
        return ['edit' => ['edit'], 'history' => ['historylist'], 'compare' => ['compare'], 'deleted' => ['deleted']];
    }

    public function testEditingOwnRecordsOpensTheEditLayoutButNotTheModerationViews(): void
    {
        ViewAccess::check($this->user(['core.edit.own']), 'com_jed', 'edit');
        $this->addToAssertionCount(1);

        $this->expectException(Exception::class);

        ViewAccess::check($this->user(['core.edit.own']), 'com_jed', 'historylist');
    }

    public function testAUserWhoMayEditOpensEveryLayout(): void
    {
        foreach (['edit', 'historylist', 'compare', 'deleted'] as $layout) {
            ViewAccess::check($this->user(['core.edit']), 'com_jed', $layout);
        }

        $this->addToAssertionCount(4);
    }

    /**
     * The layout is compared as the view renders it: after a `template:` prefix, without the
     * characters HtmlView drops, in lower case.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function disguisedLayouts(): array
    {
        return [
            'template prefix'     => ['_:compare', 'compare'],
            'named template'      => ['atum:historylist', 'historylist'],
            'second colon'        => ['_:deleted:x', 'deleted'],
            'stripped characters' => ['com pare', 'compare'],
            'upper case'          => ['HistoryList', 'historylist'],
            'prefixed edit'       => ['_:edit', 'edit'],
            'plain'               => ['edit', 'edit'],
            'empty after prefix'  => ['_:', ''],
        ];
    }

    /**
     * @dataProvider disguisedLayouts
     */
    public function testTheLayoutIsNormalisedAsTheViewRendersIt(string $requested, string $rendered): void
    {
        $this->assertSame($rendered, ViewAccess::normaliseLayout($requested));
    }

    /**
     * @dataProvider disguisedLayouts
     */
    public function testADisguisedLayoutGetsTheSameCheck(string $requested, string $rendered): void
    {
        $manager = $this->user(['core.manage']);
        $editOwn = $this->user(['core.manage', 'core.edit.own']);

        $this->assertSame(
            ViewAccess::mayOpen($manager, 'com_jed', $rendered === '' ? 'default' : $rendered),
            ViewAccess::mayOpen($manager, 'com_jed', $requested)
        );
        $this->assertSame(
            ViewAccess::mayOpen($editOwn, 'com_jed', $rendered === '' ? 'default' : $rendered),
            ViewAccess::mayOpen($editOwn, 'com_jed', $requested)
        );
    }

    public function testModerationLayoutsBehindATemplatePrefixAreRefused(): void
    {
        foreach (['_:compare', '_:historylist', '_:deleted', 'x:compare'] as $layout) {
            $this->assertFalse(ViewAccess::mayOpen($this->user(['core.manage', 'core.edit.own']), 'com_jed', $layout), $layout);
            $this->assertTrue(ViewAccess::mayOpen($this->user(['core.edit']), 'com_jed', $layout), $layout);
        }
    }

    public function testTheDefaultLayoutOfARecordViewNeedsTheRightToEdit(): void
    {
        $this->assertTrue(ViewAccess::mayOpen($this->user(['core.manage']), 'com_jed', 'default'));
        $this->assertFalse(ViewAccess::mayOpen($this->user(['core.manage', 'core.edit.own']), 'com_jed', 'default', true));
        $this->assertFalse(ViewAccess::mayOpen($this->user(['core.manage']), 'com_jed', '_:default', true));
        $this->assertTrue(ViewAccess::mayOpen($this->user(['core.edit']), 'com_jed', 'default', true));
    }

    public function testEditFormsAndTheirPartsAreEditLayouts(): void
    {
        $this->assertTrue(ViewAccess::isEditLayout('edit'));
        $this->assertTrue(ViewAccess::isEditLayout('edit_approve_body'));
        $this->assertFalse(ViewAccess::isEditLayout('editor'));
        $this->assertFalse(ViewAccess::isEditLayout('default'));
    }
}
