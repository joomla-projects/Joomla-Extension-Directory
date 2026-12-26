<?php

/**
 * @package JED
 *
 * @subpackage Abandonware
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Abandonware\Administrator\Model;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Abandonware\Administrator\Log\DecisionLog;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\Utilities\ArrayHelper;

/**
 * A single report.
 *
 * There is no edit form and no backend editor for reports on purpose. A report is a record of what
 * one person said at one moment, and the only reason to keep the rejected ones is that the pattern
 * across them is the abuse signal 4.10 asks for - editing them would destroy exactly that. What
 * this model exists for is the list controller's state changes: accepting a submission, setting it
 * aside, or trashing one that should never have been stored.
 *
 * @since 4.0.0
 */
class ReportModel extends AdminModel
{
    /**
     * @var string
     *
     * @since 4.0.0
     */
    protected $text_prefix = 'COM_ABANDONWARE_REPORT';

    /**
     * @param string $type   The table type.
     * @param string $prefix The class prefix.
     * @param array  $config Configuration array.
     *
     * @return Table
     *
     * @since 4.0.0
     */
    public function getTable($type = 'Report', $prefix = 'Administrator', $config = []): Table
    {
        return $this->getMVCFactory()->createTable($type, $prefix, $config);
    }

    /**
     * @param array $data     Data for the form.
     * @param bool  $loadData Whether to load the data.
     *
     * @return Form|false
     *
     * @since 4.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        return false;
    }

    /**
     * @return array
     *
     * @since 4.0.0
     */
    protected function loadFormData(): array
    {
        return [];
    }

    /**
     * Accept, set aside or trash reports.
     *
     * Deciding what a report is worth is part of the abuse assessment that closes a case, so it
     * needs `abandonware.resolve` on top of `core.edit.state`.
     *
     * @param array $pks   The report ids.
     * @param int   $value The new state.
     *
     * @return bool
     *
     * @throws \RuntimeException  The user lacks `abandonware.resolve`.
     *
     * @since __DEPLOY_VERSION__
     */
    public function publish(&$pks, $value = 1)
    {
        if (!$this->getCurrentUser()->authorise('abandonware.resolve', 'com_abandonware')) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), 403);
        }

        $result = parent::publish($pks, $value);

        if ($result) {
            DecisionLog::state('com_abandonware.report', DecisionLog::REPORT_STATE, $this->titles($pks), (int) $value);
        }

        return $result;
    }

    /**
     * Delete reports; needs `abandonware.resolve` on top of `core.delete`.
     *
     * @param array $pks The report ids.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    public function delete(&$pks)
    {
        $titles = $this->titles((array) $pks);
        $result = parent::delete($pks);

        if ($result) {
            DecisionLog::deleted('com_abandonware.report', DecisionLog::REPORT_DELETE, $titles);
        }

        return $result;
    }

    /**
     * @param object $record The report.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    protected function canEditState($record)
    {
        return parent::canEditState($record)
            && $this->getCurrentUser()->authorise('abandonware.resolve', 'com_abandonware');
    }

    /**
     * @param object $record The report.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    protected function canDelete($record)
    {
        return parent::canDelete($record)
            && $this->getCurrentUser()->authorise('abandonware.resolve', 'com_abandonware');
    }

    /**
     * What each report was about, for the action log. No reporter data: the log is kept longer
     * than a report may be.
     *
     * @param array $pks The report ids.
     *
     * @return array<int, string>  Id => extension name.
     *
     * @since __DEPLOY_VERSION__
     */
    private function titles(array $pks): array
    {
        $pks = array_values(array_filter(ArrayHelper::toInteger($pks)));

        if ($pks === []) {
            return [];
        }

        $db = $this->getDatabase();

        return $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'extension_name']))
                ->from($db->quoteName('#__jed_abandonware_reports'))
                ->whereIn($db->quoteName('id'), $pks)
        )->loadAssocList('id', 'extension_name') ?: [];
    }
}
