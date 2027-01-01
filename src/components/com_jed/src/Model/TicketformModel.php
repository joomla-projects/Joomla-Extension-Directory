<?php

/**
 * @package JED
 *
 * @subpackage TICKETS
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc.  <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Site\Model;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
defined('_JEXEC') or die;

// phpcs:enable PSR1.Files.SideEffects

use Exception;
use Jed\Component\Jed\Administrator\Access\JedAccessHelper;
use Jed\Component\Jed\Administrator\Access\Privilege;
use Jed\Component\Jed\Administrator\Enum\TicketType;
use Jed\Component\Jed\Site\Helper\JedHelper;
use Jed\Component\Jed\Site\Helper\TicketHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Table\Table;
use Joomla\Utilities\ArrayHelper;
use stdClass;

/**
 * TicketForm model.
 *
 * @since 4.0.0
 */
class TicketformModel extends FormModel
{
    /**
     * The item object
     *
     * @var   object
     * @since 4.0.0
     */
    private mixed $item = null;

    /**
     * Data Table
     *
     * @var   string
     * @since 4.0.0
     **/
    private string $dbtable = "#__jed_tickets";
    /**
     * Default ticket id
     *
     * @var   int
     * @since 4.0.0
     **/
    private int $id = -1;

    /**
     * Check if data can be saved
     *
     * @return bool
     * @since  4.0.0
     * @throws Exception
     */
    public function getCanSave(): bool
    {
        $table = $this->getTable();

        return $table !== false;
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
            'com_jed.ticket',
            'ticketform',
            [
                'control'   => $formname,
                'load_data' => $loadData,
            ]
        );

        if (!is_object($form)) {
            throw new Exception(Text::_('JERROR_LOADFILE_FAILED'), 500);
        }


        return $form;
    }

    /**
     *
     * @return int
     *
     * @since 4.0.0
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Method to get an object.
     *
     * @param int|null $id The id of the object to get.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function getItem(?int $id = null): mixed
    {
        if ($this->item === null) {
            $this->item = false;

            if (empty($id)) {
                $id = $this->getState('ticket.id');
            }

            // Get a level row instance.
            $table      = $this->getTable();
            $this->item = ArrayHelper::toObject(ArrayHelper::fromObject($table), stdClass::class);

            if ($table !== false && $table->load($id) && !empty($table->id)) {
                $user = Factory::getApplication()->getIdentity();
                $id   = $table->id;
                if ($user->authorise('core.edit', 'com_jed') || $table->created_by == $user->id) {
                    // Convert the Table to a clean stdClass.
                    $this->item                       = ArrayHelper::toObject(ArrayHelper::fromObject($table), stdClass::class);
                    $this->item->ticket_messages      = self::getTicketMessages($id);
                    $this->item->ticket_status        = Text::_('COM_JED_TICKETS_TICKET_STATUS_OPTION_' . strtoupper((string) $this->item->ticket_status));
                    $this->item->ticket_category_type = self::getTicketCategory($this->item->ticket_category_type);
                    if (isset($this->item->category_id) && is_object($this->item->category_id)) {
                        $this->item->category_id = ArrayHelper::fromObject($this->item->category_id);
                    }
                } else {
                    throw new Exception(Text::_("JERROR_ALERTNOAUTHOR"), 401);
                }
            }
        }


        return $this->item;
    }


    /**
     * getTicketMessages
     *
     * Returns an array of ticket messages for selected ticket
     *
     * @param int $ticketId
     *
     * @return array
     *
     * @since 4.0.0
     */
    public function getTicketMessages(int $ticketId): array
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true);
        $query->select('*')->from($db->quoteName('#__jed_ticket_messages'))->where('ticket_id = ' . $db->quote($ticketId));

        // The JED team's internal messages are not for the person who raised the ticket - the
        // same rule as TicketModel::getMessages(). This item is loaded for the ticket's creator.
        if (!$this->getCurrentUser()->authorise('core.manage', 'com_jed')) {
            $query->where($db->quoteName('internal') . ' = 0');
        }

        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * Method to delete data
     *
     * @param int  $pk  Item primary key
     *
     * @return int  The id of the deleted item
     *
     * @since  4.0.0
     * @throws Exception
     */
    /*public function delete($pk) : int
    {
        $user = Factory::getApplication()->getIdentity();

        if (!$pk || JedHelper::userIDItem($pk, $this->dbtable) || $user->authorise('core.delete', 'com_jed'))
        {
            if (empty($pk))
            {
                $pk = (int) $this->getState('ticket.id');
            }

            if ($pk == 0 || $this->getItem($pk) == null)
            {
                throw new Exception(Text::_('COM_JED_ITEM_DOESNT_EXIST'), 404);
            }

            if ($user->authorise('core.delete', 'com_jed') !== true)
            {
                throw new Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            $table = $this->getTable();

            if ($table->delete($pk) !== true)
            {
                throw new Exception(Text::_('JERROR_FAILED'), 501);
            }

            return $pk;
        }
        else
        {
            throw new Exception(Text::_("JERROR_ALERTNOAUTHOR"), 401);
        }
    }*/

    /**
     * Method to get the table
     *
     * @param string $name
     * @param string $prefix  Optional prefix for the table class name
     * @param array  $options
     *
     * @return Table|bool Table if found, bool false on failure
     * @since  4.0.0
     * @throws Exception
     */
    public function getTable($name = 'Ticket', $prefix = 'Administrator', $options = []): Table|bool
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
        $data = Factory::getApplication()->getUserState('com_jed.edit.ticket.data', []);

        if (empty($data)) {
            return $this->getItem();
        }


        return $data;
    }

    /**
     * Method to autopopulate the model state.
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
        /* @var $app \Joomla\CMS\Application\SiteApplication */
        $app = Factory::getApplication();

        // Load state from the request userState on edit or from the passed variable on default
        if (Factory::getApplication()->input->get('layout') == 'edit') {
            $id = Factory::getApplication()->getUserState('com_jed.edit.ticket.id');
        } else {
            $id = Factory::getApplication()->input->get('id');
            Factory::getApplication()->setUserState('com_jed.edit.ticket.id', $id);
        }

        $this->setState('ticket.id', $id);

        // Load the parameters.
        $params       = $app->getParams();
        $params_array = $params->toArray();

        if (isset($params_array['item_id'])) {
            $this->setState('ticket.id', $params_array['item_id']);
        }

        $this->setState('params', $params);
    }

    /**
     * Method to save the form data.
     *
     * @param array $data The form data
     *
     * @return
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function save(array $data)
    {
        $isLoggedIn = JedHelper::isLoggedIn();
        $user       = Factory::getApplication()->getIdentity();

        if (!$isLoggedIn) {
            throw new Exception(Text::_("JERROR_ALERTNOAUTHOR"), 401);
        }

        // The public form only ever opens a *new* ticket, and only the submitter's own words come
        // from the request. Everything else is the JED team's or the system's.
        //
        // This used to hand the validated form data to TicketTable::save() as it was - and
        // ticketform.xml declares id, created_by, ticket_status, internal_notes, allocated_to,
        // linked_item_type/id, parent_id and state, all of them filled in by hidden inputs. So a
        // logged-in user could post jform[id]=<somebody else's ticket> to overwrite it, add
        // jform[created_by]=<their own id> to take it over and then read it with all its
        // messages, write internal notes, close or assign tickets, or link a ticket to a draft
        // VEL advisory or an abandonware case and read its master data on their own ticket page.
        [$linkedType, $linkedId] = $this->resolveLinkedItem($data);

        // A report about a listing or a review needs the report privilege (P1-05), the same as
        // the abandonware and VEL report forms: a ban or a withdrawn privilege stops it here.
        if (self::isReport((int) ($data['ticket_category_type'] ?? 0), $linkedType)) {
            JedAccessHelper::assertMay((int) $user->id, Privilege::REPORT);
        }

        $row = [
            'id'                   => 0,
            'ticket_origin'        => 0,
            'ticket_category_type' => (int) ($data['ticket_category_type'] ?? 0),
            'ticket_subject'       => (string) ($data['ticket_subject'] ?? ''),
            'ticket_text'          => (string) ($data['ticket_text'] ?? ''),
            // Set by the server, not by the form: an upload can fill these once its file is stored.
            'uploaded_files_preview'  => '',
            'uploaded_files_location' => '',
            // The queue a report is routed to follows from what it is about, not from the form.
            'allocated_group'  => self::queueFor((int) ($data['ticket_category_type'] ?? 0), $linkedType),
            'allocated_to'     => 0,
            'linked_item_type' => $linkedType,
            'linked_item_id'   => $linkedId,
            'ticket_status'    => 0,
            'internal_notes'   => '',
            'parent_id'        => -1,
            'state'            => 1,
            'created_by'       => (int) $user->id,
            'user_ip'          => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        ];

        $table = $this->getTable();

        if ($table->save($row) !== true) {
            return false;
        }

        $this->id                            = $table->id;
        $ticket_message                      = TicketHelper::createEmptyTicketMessage();
        $ticket_message['subject']           = $row['ticket_subject'];
        $ticket_message['message']           = $row['ticket_text'];
        $ticket_message['message_direction'] = 1; /*  1 for coming in, 0 for going out */
        $ticket_message['ticket_id']         = $this->id;
        $ticket_message_model                = new TicketmessageformModel();
        $ticket_message_model->save($ticket_message);
        /* We need to email standard message to user and store message in ticket */
        $message_out = JedHelper::sendMailTemplate(TicketHelper::MAIL_TEMPLATE_TICKET_CONFIRMATION, $user);
        if ($message_out !== null) {
            $ticket_message['id']                = 0;
            $ticket_message['subject']           = $message_out->subject;
            $ticket_message['message']           = $message_out->htmlbody;
            $ticket_message['message_direction'] = 0; /* 1 for coming in, 0 for going out */
            $ticket_message['created_by']        = 0; // The system, not a person
            $ticket_message_model->save($ticket_message);
        }

        return $table->id;
    }

    /**
     * Whether a ticket from the public form is a report about a listing or a review.
     *
     * The "Reported Review" and "Reported Extension" categories, and any ticket attached to a
     * review or to a listing - except "My Extension" (category 2), where the submitter asks for
     * support with a listing of their own.
     *
     * @param int $categoryType The ticket category.
     * @param int $linkedType   The linked item type as resolved by resolveLinkedItem().
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    public static function isReport(int $categoryType, int $linkedType): bool
    {
        if (\in_array($categoryType, [9, 10, 14], true)) {
            return true;
        }

        if ($linkedType === TicketType::Review->value) {
            return true;
        }

        return $linkedType === TicketType::Extension->value && $categoryType !== 2;
    }

    /**
     * The ticket group (#__jed_ticket_groups) a ticket from the public form is routed to.
     *
     * Reports about a review go to the review specialists, reports about a listing to the
     * listing specialists - the same groups the form used to pre-select. Everything else waits
     * unallocated for the JED team to route it.
     *
     * @param int $categoryType The ticket category.
     * @param int $linkedType   The linked item type as resolved by resolveLinkedItem().
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    public static function queueFor(int $categoryType, int $linkedType): int
    {
        if ($categoryType === 9 || $linkedType === TicketType::Review->value) {
            return 4;
        }

        if (\in_array($categoryType, [10, 14], true) || ($linkedType === TicketType::Extension->value && $categoryType !== 2)) {
            return 3;
        }

        return 0;
    }

    /**
     * What a member of the public may attach their ticket to.
     *
     * A listing they can see, a review they can see, or nothing. A ticket raised about "my
     * extension" (category 2, the "My Extension" picker) must be about a listing the submitter
     * owns or maintains. Every other linked type - VEL advisories, abandonware cases, link-check
     * and developer-response tickets - is opened by the system or the JED team only, and its
     * master data is internal.
     *
     * @param array $data The validated form data.
     *
     * @return array{0: int, 1: int}  [linked_item_type, linked_item_id]
     *
     * @since 4.0.0
     */
    private function resolveLinkedItem(array $data): array
    {
        $type = (int) ($data['linked_item_type'] ?? 0);
        $id   = (int) ($data['linked_item_id'] ?? 0);

        if ($id <= 0) {
            return [0, 0];
        }

        if ($type === TicketType::Extension->value) {
            if (!JedHelper::canViewExtensionById($id)) {
                return [0, 0];
            }

            if ((int) ($data['ticket_category_type'] ?? 0) === 2 && !JedHelper::isOwnerOrMaintainer($id)) {
                return [0, 0];
            }

            return [$type, $id];
        }

        if ($type === TicketType::Review->value) {
            return JedHelper::canViewReviewById($id) ? [$type, $id] : [0, 0];
        }

        return [0, 0];
    }

    /**
     * getTicketCategory
     *
     * Returns the category type for a given ticket category ID
     *
     * @param int $categoryId
     *
     * @return string
     *
     * @since 4.0.0
     */
    public function getTicketCategory(int $categoryId): string
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true);
        $query->select('categorytype')->from($db->quoteName('#__jed_ticket_categories'))->where('id = ' . $db->quote($categoryId));

        return $db->setQuery($query)->loadResult();
    }
}
