<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc.  <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Site\Model;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;

// phpcs:enable PSR1.Files.SideEffects

use Exception;
use Jed\Component\Jed\Administrator\Organisation\OrganisationAccess;
use Jed\Component\Jed\Administrator\Access\JedAccessHelper;
use Jed\Component\Jed\Administrator\Access\Privilege;
use Jed\Component\Jed\Administrator\Traits\ExtensionUtilities;
use Jed\Component\Jed\Administrator\Enum\TicketType;
use Jed\Component\Jed\Administrator\Traits\TicketHandlingTrait;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\TagsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Table\Table;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use stdClass;

/**
 * Extension Form model.
 *
 * Editing only: this form never creates a new #__jed_extensions row. It always loads the most
 * recent #__jed_extensions_history entry for the extension_id given in the URL, and only lets the
 * extension's organisation members (PRD-09), or an admin/superuser view or save it.
 *
 * @since 4.0.0
 */
class ExtensionformModel extends FormModel
{
    use ExtensionUtilities;
    use TicketHandlingTrait;

    /**
     * The item object
     *
     * @var   mixed
     * @since 4.0.0
     */
    private mixed $item = null;

    /**
     * Data Table
     *
     * @var   string
     * @since 4.0.0
     **/
    private string $dbtable = "#__jed_extensions";

    /**
     * Method to delete data
     *
     * @param int $id Item primary key
     *
     * @return int  The id of the deleted item
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function delete(int $id): int
    {
        if (!$id || !$this->isAuthorised($id)) {
            throw new Exception(Text::_("JERROR_ALERTNOAUTHOR"), 401);
        }

        $table = $this->getTable();

        if ($table->delete($id) !== true) {
            throw new Exception(Text::_('JERROR_FAILED'), 501);
        }

        return $id;
    }

    /**
     * Check if data can be saved
     *
     * @return bool
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function getCanSave(): bool
    {
        $table = $this->getTable();

        return $table !== false;
    }

    /**
     * Get the Developer Name from the user's "developer_name" custom field
     *
     * @since 4.0.0
     */
    public function getDeveloperName(int $uid): string
    {
        $db      = $this->getDatabase();
        $context = 'com_users.user';
        $name    = 'developer_name';
        $itemId  = (string) $uid;

        $query = $db->getQuery(true)
            ->select($db->quoteName('v.value'))
            ->from($db->quoteName('#__fields', 'f'))
            ->innerJoin($db->quoteName('#__fields_values', 'v'), $db->quoteName('v.field_id') . ' = ' . $db->quoteName('f.id'))
            ->where($db->quoteName('f.context') . ' = :context')
            ->where($db->quoteName('f.name') . ' = :name')
            ->where($db->quoteName('v.item_id') . ' = :uid')
            ->bind(':context', $context)
            ->bind(':name', $name)
            ->bind(':uid', $itemId, ParameterType::STRING);

        return (string) $db->setQuery($query)->loadResult();
    }

    /**
     * Method to get the profile form.
     *
     * The base form is loaded from XML
     *
     * @param array $data     An optional array of data for the form to interogate.
     * @param bool  $loadData True if the form is to load its own data (default case), false if not.
     *
     * @return Form    A Form object on success, false on failure
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function getForm($data = [], $loadData = true, $formname = 'jform'): Form
    {
        // Get the form.
        $form = $this->loadForm(
            'com_jed.extension',
            'extensionform',
            [
                        'control'   => $formname,
                        'load_data' => $loadData,
                ]
        );

        if (! is_object($form)) {
            throw new Exception(Text::_('JERROR_LOADFILE_FAILED'), 500);
        }

        // An existing listing stays with its organisation: moving it is a transfer (PRD-09).
        $form->setFieldAttribute('organisation_id', 'readonly', 'true');
        $form->setFieldAttribute('organisation_id', 'filter', 'unset');

        return $form;
    }

    /**
     * Method to get the table
     *
     * @param string $name    Name of the Table class
     * @param string $prefix  Optional prefix for the table class name
     * @param array  $options Optional configuration array for Table object
     *
     * @return Table|bool Table if found, bool false on failure
     * @since  4.0.0
     * @throws Exception
     */
    public function getTable($name = 'ExtensionHistory', $prefix = 'Administrator', $options = []): Table|bool
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return mixed  The default data is an empty array.
     * @since  4.0.0
     * @throws Exception
     */
    protected function loadFormData(): mixed
    {
        $data = Factory::getApplication()->getUserState('com_jed.edit.extension.data', []);

        if (empty($data)) {
            $data = $this->getItem();
        }

        return $data ?: [];
    }

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @return void
     *
     * @since 4.0.0
     *
     * @throws Exception
     */
    protected function populateState(): void
    {
        /* @var $app SiteApplication */
        $app   = Factory::getApplication();
        $input = $app->getInput();

        // Load state from the request userState on edit or from the passed variable on default
        if (!$app->getUserState('com_jed.edit.extension.id')) {
            $id = $input->get('id', $app->getUserState('com_jed.edit.extension.id'));
            $app->setUserState('com_jed.edit.extension.id', $id);
        } else {
            $id = $app->getUserState('com_jed.edit.extension.id');
        }
        $this->setState('extension.id', $id);

        // Load the parameters.
        $params       = $app->getParams();
        $params_array = $params->toArray();

        if (isset($params_array['item_id'])) {
            $this->setState('extension.id', $params_array['item_id']);
        }

        $this->setState('params', $params);
    }

    /**
     * Method to check in an item.
     *
     * @param int $pk The id of the row to check out.
     *
     * @return bool True on success, false on failure.
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function checkin($pk = null): bool
    {
        // Get the id.
        $pk = (! empty($pk)) ? $pk : (int) $this->getState('extension.id');

        if ($pk) {
            // Initialise the table
            $table = $this->getTable();

            // Attempt to check the row in.
            if (method_exists($table, 'checkin')) {
                if (! $table->checkin($pk)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Method to check out an item for editing.
     *
     * @param int $pk The id of the row to check out.
     *
     * @return bool True on success, false on failure.
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function checkout($pk = null): bool
    {
        // Get the id.
        $pk = (! empty($pk)) ? $pk : (int) $this->getState('extension.id');

        if (! $pk || $this->isAuthorised($pk)) {
            if ($pk) {
                // Initialise the table
                $table = $this->getTable();

                // Get the current user object.
                $user = Factory::getApplication()->getIdentity();

                // Attempt to check the row out.
                if (method_exists($table, 'checkout')) {
                    if (! $table->checkout($user->id, $pk)) {
                        return false;
                    }
                }
            }

            return true;
        }
        throw new Exception(Text::_("JERROR_ALERTNOAUTHOR"), 401);
    }

    /**
     * The listing image of the latest revision, the one the edit form shows.
     *
     * @param int $extensionId The extension ID
     *
     * @return string
     *
     * @since 4.0.0
     */
    private function latestLogo(int $extensionId): string
    {
        $db = $this->getDatabase();

        return (string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('logo'))
                ->from($db->quoteName('#__jed_extensions_history'))
                ->where($db->quoteName('extension_id') . ' = :eid')
                ->bind(':eid', $extensionId, ParameterType::INTEGER)
                ->order($db->quoteName('id') . ' DESC'),
            0,
            1
        )->loadResult();
    }

    /**
     * Method to get an object.
     *
     * Only ever loads an EXISTING extension: the most recent (highest id) row in
     * #__jed_extensions_history for the given extension_id. There is no "create new" path here -
     * new extensions are created elsewhere (e.g. the admin backend).
     *
     * @param int|null $id The extension_id (the URL "id") of the extension to load.
     *
     * @return stdClass|bool Object on success, false on failure.
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function getItem(?int $id = null): stdClass|bool
    {
        if ($this->item !== null) {
            return $this->item;
        }

        $this->item = false;

        $extensionId = (!empty($id)) ? $id : (int) $this->getState('extension.id');

        if (!$extensionId) {
            throw new Exception(Text::_('COM_JED_ITEM_DOESNT_EXIST'), 404);
        }

        $db = $this->getDatabase();

        // Load the most recent history entry (highest id) for this extension.
        $latestQuery = $db->getQuery(true)
            ->select('MAX(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__jed_extensions_history'))
            ->where($db->quoteName('extension_id') . ' = :eid')
            ->bind(':eid', $extensionId, ParameterType::INTEGER);
        $latestId = (int) $db->setQuery($latestQuery)->loadResult();

        $table = $this->getTable();

        if (!$latestId || $table === false || !$table->load($latestId)) {
            throw new Exception(Text::_('COM_JED_ITEM_DOESNT_EXIST'), 404);
        }

        if (!$this->isAuthorised($extensionId)) {
            throw new Exception(Text::_('JERROR_ALERTNOAUTHOR'), 401);
        }

        // Convert the Table to a clean stdClass.
        $this->item = ArrayHelper::toObject(ArrayHelper::fromObject($table), stdClass::class);

        $this->decodeCheckboxColumns($this->item);

        // Pre-fill the "categories" multi-select with the extension's existing categories.
        $catQuery = $db->getQuery(true)
            ->select($db->quoteName('catid'))
            ->from($db->quoteName('#__jed_extensions_category_map'))
            ->where($db->quoteName('extension_id') . ' = :eid')
            ->bind(':eid', $extensionId, ParameterType::INTEGER);
        $this->item->categories = $db->setQuery($catQuery)->loadColumn() ?: [];

        // The owning organisation comes from the live row, not the revision: ownership is the
        // listing's, and it can have changed (a transfer) since the revision was written.
        $this->item->organisation_id = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('organisation_id'))
                ->from($db->quoteName('#__jed_extensions'))
                ->where($db->quoteName('id') . ' = :eid')
                ->bind(':eid', $extensionId, ParameterType::INTEGER)
        )->loadResult();

        // Pre-fill the "tags" field with the live extension's current Joomla tags - tags live on
        // #__jed_extensions, not the history table, see ExtensionUtilities::storeTags().
        $this->item->tags = new TagsHelper();
        $this->item->tags->getTagIds($extensionId, 'com_jed.extension');

        return $this->item;
    }

    /**
     * Load all images for an extension from #__jed_extensions_images, ordered by ordering.
     *
     * @param int $extensionId The extension id to load images for.
     *
     * @return array
     *
     * @since 4.0.0
     */
    public function getImages(?int $extensionId = null): array
    {
        $extensionId = (!empty($extensionId)) ? $extensionId : (int) $this->getState('extension.id');

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__jed_extensions_images'))
            ->where($db->quoteName('extension_id') . ' = :extensionId')
            ->bind(':extensionId', $extensionId, ParameterType::INTEGER)
            ->order($db->quoteName('ordering') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Load all uploaded files for an extension from #__jed_extensions_files.
     *
     * @param int $extensionId The extension id to load files for.
     *
     * @return array
     *
     * @since 4.0.0
     */
    public function getFiles(?int $extensionId = null): array
    {
        $extensionId = (!empty($extensionId)) ? $extensionId : (int) $this->getState('extension.id');

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__jed_extensions_files'))
            ->where($db->quoteName('extension_id') . ' = :extensionId')
            ->bind(':extensionId', $extensionId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Load the selected categories for an extension from #__jed_extensions_category_map.
     *
     * @param int $extensionId The extension id to load categories for.
     *
     * @return array
     *
     * @since 4.0.0
     */
    public function getCategories(?int $extensionId = null): array
    {
        $extensionId = (!empty($extensionId)) ? $extensionId : (int) $this->getState('extension.id');

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['map.catid', 'c.title']))
            ->from($db->quoteName('#__jed_extensions_category_map', 'map'))
            ->leftJoin($db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('map.catid'))
            ->where($db->quoteName('map.extension_id') . ' = :extensionId')
            ->bind(':extensionId', $extensionId, ParameterType::INTEGER)
            ->order($db->quoteName('c.title') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Whether the current user may view/edit the given extension: users with core.edit may edit
     * any extension; users with only core.edit.own may edit it if they are an active member of the
     * organisation that owns it (PRD-09). Super Users always pass core.edit.
     *
     * @param int $extensionId The extension PK in #__jed_extensions.
     *
     * @return bool
     *
     * @since 4.0.0
     * @throws Exception
     */
    public function isAuthorised(int $extensionId): bool
    {
        $user = $this->getCurrentUser();

        if ($user->authorise('core.edit', 'com_jed')) {
            return true;
        }

        if (!$user->authorise('core.edit.own', 'com_jed')) {
            return false;
        }

        return \Jed\Component\Jed\Site\Helper\JedHelper::isOwnerOrMaintainer($extensionId);
    }

    /**
     * Method to save the form data.
     *
     * Always updates an existing extension: inserts a new #__jed_extensions_history row (the
     * previous one is deactivated, matching the admin backend's ExtensionModel::save()), syncs
     * categories/images/files, and points #__jed_extensions.entry_version at the new
     * history entry. There is no "create new extension" path.
     *
     * @param array $data The form data
     *
     * @return bool
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function save(array $data): bool
    {
        $app         = Factory::getApplication();
        $extensionId = (int) $app->getUserState('com_jed.edit.extension.id');

        if (!$extensionId) {
            throw new Exception(Text::_('COM_JED_EXTENSION_ID_MISSING'), 400);
        }

        // The listing is the one held in the session since the edit started; the form also
        // posts the id it was opened for. If the two differ, the held id was changed in the
        // meantime (another tab, another edit link) and saving would write this form's content
        // onto a different listing - refuse instead.
        if ((int) ($data['id'] ?? 0) !== $extensionId) {
            throw new Exception(Text::_('COM_JED_EXTENSION_EDIT_ID_MISMATCH'), 409);
        }

        // Owning or maintaining the listing (P1-03) says *which* listings this person may touch;
        // the per-user gate (P1-05) says whether they may edit anything at all right now.
        JedAccessHelper::assertMay((int) $app->getIdentity()->id, Privilege::EDIT_LISTING);

        if (!$this->isAuthorised($extensionId)) {
            throw new Exception(Text::_('JERROR_ALERTNOAUTHOR'), 401);
        }

        // Only published com_jed categories; the category map is written live.
        $data       = $this->withPublishedCategories($data);
        $categories = $data['categories'];

        $db = $this->getDatabase();

        // The "owner" field is hidden/readonly on this form and filter="unset" strips it from
        // $data entirely, so a submitter can't reassign the listing to someone else by tampering
        // with the request. #__jed_extensions_history.owner is NOT NULL with no default, so it
        // must be re-populated here from the live row before binding, or the INSERT fails with
        // "Field 'owner' doesn't have a default value".
        $live = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['owner', 'internal_download_url']))
                ->from($db->quoteName('#__jed_extensions'))
                ->where($db->quoteName('id') . ' = :eid')
                ->bind(':eid', $extensionId, ParameterType::INTEGER)
        )->loadObject();
        $ownerId = (int) ($live->owner ?? 0);

        // The JED's own copy of the package is set by the team only, never from this form: the
        // revision carries the live value, and approve() does not promote it anyway.
        $data['internal_download_url'] = (string) ($live->internal_download_url ?? '');

        // Force a new INSERT rather than an UPDATE of an existing history entry.
        $data['id']              = 0;
        $data['extension_id']    = $extensionId;
        $data['active']          = 1;
        $data['owner']           = $ownerId;
        $data['organisation_id'] = OrganisationAccess::organisationIdOf($extensionId);
        $data['logo']            = $this->storeUploadedLogo($extensionId, $this->latestLogo($extensionId));
        unset($data['created']); // ExtensionHistoryTable::bind() sets this for new rows

        // Only one history entry may be active per extension; deactivate the rest
        // before inserting the new (active) one.
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__jed_extensions_history'))
                ->set($db->quoteName('active') . ' = 0')
                ->where($db->quoteName('extension_id') . ' = :eid')
                ->bind(':eid', $extensionId, ParameterType::INTEGER)
        )->execute();

        $table = $this->getTable();
        $table->setUseExceptions(true);

        $table->bind($data);
        $table->check();
        $table->store();

        // The live row is intentionally NOT advanced here: every submission is a
        // pending review, only the admin backend's ExtensionModel::approve() writes
        // to #__jed_extensions.

        // deleteImages/deleteFiles are plain checkboxes, not declared form fields, so they were
        // stripped by Form::filter() in FormModel::validate() before $data reached us here.
        // Read them straight from the raw request instead.
        $rawPost = (array) Factory::getApplication()->getInput()->post->get('jform', [], 'array');

        $this->storeCategories($extensionId, $categories);
        $this->storeTags($extensionId, (array) ($data['tags'] ?? []));
        $this->deleteMarkedUploads($extensionId, (array) ($rawPost['deleteImages'] ?? []), '#__jed_extensions_images');
        $this->deleteMarkedUploads($extensionId, (array) ($rawPost['deleteFiles'] ?? []), '#__jed_extensions_files');
        $this->storeUploadedImages($extensionId, (array) ($data['images'] ?? []));
        $this->storeUploadedFiles($extensionId, (array) ($data['files'] ?? []));

        // Keep state pointing to the extension ID (not the new history entry's PK)
        $this->setState('extension.id', $extensionId);

        $this->triggerTicket(
            TicketType::Extension,
            $extensionId,
            Text::sprintf('COM_JED_TICKET_EXTENSION_EDITED_EVENT', $data['name'] ?? $extensionId)
        );

        $this->notifyListingSubmitted($extensionId, (int) $table->id, true);

        // An edit by a trusted developer goes live without waiting for a moderator, on the
        // *owner's* trust rather than the editor's - `owner` is the owning organisation's primary
        // contact (PRD-09), the person the JED team decided to trust, whoever of its members edits.
        $this->autoApproveIfTrusted($extensionId, $ownerId);

        return true;
    }
}
