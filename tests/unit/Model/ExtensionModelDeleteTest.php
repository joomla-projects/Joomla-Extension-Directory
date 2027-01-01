<?php

/**
 * @package JED
 *
 * @copyright (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Model;

use Jed\Component\Jed\Administrator\Model\ExtensionModel;
use Joomla\CMS\User\User;
use PHPUnit\Framework\TestCase;

/**
 * "Empty trash" in the Extensions list deletes the selected listings - not the revisions that
 * happen to share their ids - and only listings that are in the trash.
 *
 * @since __DEPLOY_VERSION__
 */
final class ExtensionModelDeleteTest extends TestCase
{
    /**
     * Whether the model lets the user delete a listing in this state.
     *
     * @param int      $state   The listing's state.
     * @param string[] $granted The actions the user holds on com_jed.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    private function canDelete(int $state, array $granted): bool
    {
        $user = $this->createMock(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn (string $action, ?string $asset = null) => $asset === 'com_jed' && \in_array($action, $granted, true)
        );

        $model = $this->getMockBuilder(ExtensionModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getCurrentUser'])
            ->getMock();
        $model->method('getCurrentUser')->willReturn($user);

        $option = new \ReflectionProperty($model, 'option');
        $option->setValue($model, 'com_jed');

        return (bool) (new \ReflectionMethod($model, 'canDelete'))->invoke($model, (object) ['id' => 74, 'state' => $state]);
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testOnlyATrashedListingIsDeleted(): void
    {
        $this->assertTrue($this->canDelete(-2, ['core.delete']));

        foreach ([1, 0, 2] as $state) {
            $this->assertFalse($this->canDelete($state, ['core.delete']), 'state ' . $state);
        }
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testDeletingNeedsTheDeleteRight(): void
    {
        $this->assertFalse($this->canDelete(-2, ['core.manage', 'core.edit', 'core.edit.state']));
    }

    /**
     * The model's own delete() works on the live table; the default table of this model is the
     * revision table, which AdminModel::delete() would have used.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testDeleteWorksOnTheLiveTable(): void
    {
        $method = new \ReflectionMethod(ExtensionModel::class, 'delete');

        $this->assertSame(ExtensionModel::class, $method->getDeclaringClass()->getName());

        $source = implode('', \array_slice(
            (array) file($method->getFileName()),
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1
        ));

        $this->assertStringContainsString("\$table      = \$this->getTable('Extension');", $source);
        $this->assertStringNotContainsString('parent::delete(', $source);
    }
}
