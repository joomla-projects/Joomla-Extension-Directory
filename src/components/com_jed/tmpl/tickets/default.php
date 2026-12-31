<?php

/**
 * @package JED
 *
 * @subpackage TICKETS
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */
// No direct access
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** @var \Jed\Component\Jed\Site\View\Tickets\HtmlView $this */

$user      = $this->getCurrentUser();
$userId    = $user->id;
$listOrder = $this->state->get('list.ordering', 'a.`created_on`');
$listDirn  = $this->state->get('list.direction', 'DESC');

Factory::getApplication()->getDocument()->getWebAssetManager()->useStyle('com_jed.style');
?>
<form action="<?php echo htmlspecialchars(Uri::getInstance()->toString()); ?>" method="post" name="adminForm" id="adminForm" class="jed-tickets">
    <fieldset class="mytickets">
        <legend><?php echo Text::_('COM_JED_TICKETS_LIST_HEADER'); ?></legend>
        <?php echo Text::_('COM_JED_TICKETS_LIST_DESCR'); ?>
    </fieldset>
    <?php if (!empty($this->filterForm)) {
        echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]);
    } ?>
    <div class="table-responsive">
        <table class="table table-striped" id="ticketList">
            <thead>
            <tr>

                <th class='left'>
                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_JED_GENERAL_TYPE_LABEL', 'a.`ticket_category_type`', $listDirn, $listOrder); ?>
                </th>
                <th class='left'>
                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_JED_GENERAL_SUBJECT_LABEL', 'a.`ticket_subject`', $listDirn, $listOrder); ?>
                </th>

                <th class='left'>
                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_JED_GENERAL_CREATED_ON_LABEL', 'a.`created_on`', $listDirn, $listOrder); ?>
                </th>

                <th class='left'>
                    <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.`ticket_status`', $listDirn, $listOrder); ?>
                </th>
                <th class='left'>
                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_JED_TICKETS_ALLOCATED_GROUP_LABEL', 'a.`allocated_group`', $listDirn, $listOrder); ?>
                </th>


                <?php if ($user->id) : ?>
                    <th class="center">
                        <?php echo Text::_('COM_JED_GENERAL_ACTIONS_LABEL'); ?>
                    </th>
                <?php endif; ?>

            </tr>
            </thead>
            <tfoot>
            <tr>
                <td colspan="<?php echo $user->id ? 6 : 5; ?>">
                    <?php echo $this->pagination->getListFooter(); ?>
                </td>
            </tr>
            </tfoot>
            <tbody>
            <?php foreach ($this->items as $i => $item) : ?>
                <tr class="row<?php echo $i % 2; ?>">
                    <td>
                        <?php echo $item->categorytype_string; ?>
                    </td>
                    <td>
                        <a href="<?php echo Route::_('index.php?option=com_jed&view=ticket&id=' . (int) $item->id); ?>">
                            <?php echo $this->escape($item->ticket_subject); ?>
                        </a>
                    </td>
                    <td>
                        <?php echo HTMLHelper::_('date', $item->created_on, 'd M y H:i'); ?>
                    </td>
                    <td>
                        <?php echo $item->ticket_status; ?>
                    </td>
                    <td>
                        <?php echo $item->ticketallocatedgroup_string; ?>
                    </td>
                    <?php if ($user->id) : ?>
                        <td class="center">
                            <a
                                href="<?php echo Route::_('index.php?option=com_jed&view=ticket&id=' . $item->id); ?>"
                                class="btn btn-mini" type="button"><i class="icon-edit"></i></a>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>


    <input type="hidden" name="task" value=""/>
    <input type="hidden" name="boxchecked" value="0"/>
    <?php
    /*
     * No filter_order / filter_order_Dir hidden inputs here. They carried the ordering the page was
     * rendered with, and ListModel::populateState()'s "support old ordering field" branch applies
     * them *after* list[fullordering], so every sort click was immediately undone by the previous
     * ordering being posted back alongside it. searchtools submits the ordering in
     * list[fullordering] on its own.
     */
?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
