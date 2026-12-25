<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc.  <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Jed\Administrator\Model\ExtensionModel;
use Jed\Component\Jed\Administrator\Organisation\OrganisationService;
use Jed\Component\Jed\Administrator\Queue\QueueService;
use Jed\Component\Jed\Administrator\Transfer\TransferService;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Extension controller class.
 *
 * @since 4.0.0
 */
class ExtensionController extends FormController
{
    protected $view_list = 'extensions';

    /**
     * Method to check out an item for editing, mirroring the site side's
     * ExtensionformController::edit(). ExtensionModel::save() needs the true #__jed_extensions id
     * to attach the new history entry to, but ExtensionModel::getTable() intentionally returns
     * ExtensionHistoryTable (not ExtensionTable), so the framework's generic
     * AdminModel::populateState()/getState() bookkeeping isn't a reliable source for it. Stash it
     * explicitly in the session instead, the same way the site form already does.
     *
     * The key is `…extension.live_id`, not `…extension.id`, and that is not cosmetic: this
     * controller's edit context is `extension`, so `com_jed.edit.extension.id` is exactly the key
     * FormController::holdEditId()/releaseEditId() keep their *array* of checked-out ids under.
     * Sharing it meant the two overwrote each other - after any save that failed validation, the
     * array `[74]` was read back here and cast to the integer 1, and the developer's next save was
     * filed as a revision of extension 1. The site side does not have this problem because its
     * context is `extensionform`.
     *
     * A listing that does not exist is turned away here rather than left to the framework. Core
     * redirects a failed checkout *to the item* (`FormController::attemptCheckout()`), and the edit
     * view then throws on the row it cannot load - so a stale bookmark to a purged listing answered
     * with an HTTP 500 and Joomla's raw error page. It is a dead link, not a server fault: say so
     * and go back to the list. Core components avoid this by accident, because their `allowEdit()`
     * has to load the record for its category and fails first.
     *
     * @param string|null $key    The primary key of the item
     * @param string|null $urlVar The name of the "id" URL variable
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function edit($key = null, $urlVar = null)
    {
        $editId = $this->input->getInt('id', 0);

        if ($editId > 0 && !$this->extensionExists($editId)) {
            $this->setMessage(Text::sprintf('COM_JED_EXTENSION_NOT_FOUND', $editId), 'error');
            $this->setRedirect($this->getRedirectUrlToList());

            return false;
        }

        $result = parent::edit($key, $urlVar);

        // Only for an edit the framework allowed: ExtensionModel::save() files the next save
        // against this id, so a refused edit must not leave it behind.
        if ($result) {
            Factory::getApplication()->setUserState('com_jed.edit.extension.live_id', $editId);
        }

        return $result;
    }

    /**
     * A save goes to the listing in `…extension.live_id` (see {@see edit()}), not to the id in the
     * request, so the access check has to be about that listing too. The form posts no id, which
     * on its own would make every save look like a new record and need only `core.create`.
     *
     * An existing listing needs `core.edit` and must have been opened for editing in this session.
     *
     * @param array  $data The data to save.
     * @param string $key  The name of the key for the primary key.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    protected function allowSave($data, $key = 'id')
    {
        $liveId = (int) Factory::getApplication()->getUserState('com_jed.edit.extension.live_id', 0);

        if ($liveId <= 0) {
            return parent::allowSave($data, $key);
        }

        return $this->allowEdit([$key => $liveId], $key)
            && $this->checkEditId($this->option . '.edit.' . $this->context, $liveId);
    }

    /**
     * "Save & New" opens an empty form without going through {@see add()}: forget the listing
     * just saved, or the new form's save would be filed against it.
     *
     * @param BaseDatabaseModel $model     The data model object.
     * @param array             $validData The validated data.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = [])
    {
        if ($this->getTask() === 'save2new') {
            Factory::getApplication()->setUserState('com_jed.edit.extension.live_id', 0);
        }
    }

    /**
     * Whether a live `#__jed_extensions` row with this id is there at all.
     *
     * Deliberately not `ExtensionModel::getItem()`: that one is pointed at `ExtensionHistoryTable`
     * (see {@see edit()}) and would answer a different question.
     *
     * @param int $extensionId The extension id from the request.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    private function extensionExists(int $extensionId): bool
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__jed_extensions'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $extensionId, ParameterType::INTEGER);

        return (int) $db->setQuery($query, 0, 1)->loadResult() > 0;
    }

    /**
     * Method to add a new record, resetting the tracked edit id so a stale value from a previous
     * edit isn't mistaken for the extension being created (see edit() above).
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function add()
    {
        Factory::getApplication()->setUserState('com_jed.edit.extension.live_id', 0);

        return parent::add();
    }

    /**
     * The extension form drops `id` on purpose (it is the revision id and a save always creates a
     * new revision), but FormController::save() reads it from the validated data afterwards.
     *
     * Joomla 6.1 calls this hook; earlier releases never do, which only means the warning stays.
     *
     * @param BaseDatabaseModel $model     The data model object.
     * @param array             $validData The validated data.
     *
     * @return array
     *
     * @since 4.0.0
     */
    protected function preSaveHook(BaseDatabaseModel $model, array $validData = []): array
    {
        $validData['id'] ??= 0;

        return $validData;
    }

    /**
     * Activate a specific history version for an extension.
     *
     * Sets the given history entry to active = 1 and all others for the same
     * extension to active = 0.  Called via AJAX from the history modal.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function activateVersion(): bool
    {
        $this->checkToken();

        // Switching the live revision is moderation, same right as approving one.
        if (!Factory::getApplication()->getIdentity()->authorise('jed.approve', 'com_jed')) {
            throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 403);
        }

        $extensionId = (int) $this->input->getInt('extension_id');
        $historyId   = (int) $this->input->getInt('id');

        /** @var ExtensionModel $model */
        $model = $this->getModel();
        $model->activateVersion($extensionId, $historyId);

        // The modal quick-view flow (tmpl/extensions/default.php) fetches this via
        // AJAX and ignores the redirect target; the full-page history view (with
        // its own toolbar) benefits from landing back on itself.
        $this->setRedirect(Route::_('index.php?option=com_jed&view=extension&layout=historylist&id=' . $extensionId, false));

        return true;
    }

    /**
     * Redirect to the "compare" layout for one or two selected history entries.
     * Called from the history page's toolbar Compare button.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function compareHistory(): bool
    {
        $this->checkToken();

        $extensionId = $this->input->getInt('extension_id');
        $historyIds  = $this->input->post->get('history', [], 'array');
        $historyIds  = array_values(array_unique(array_filter(array_map('intval', $historyIds))));

        if (empty($historyIds)) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_JED_EXTENSION_COMPARE_SELECT_AT_LEAST_ONE'), 'warning');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extension&layout=historylist&id=' . $extensionId, false));

            return false;
        }

        $url = 'index.php?option=com_jed&view=extension&layout=compare&id=' . $extensionId;
        $url .= count($historyIds) === 1
            ? '&right=' . $historyIds[0]
            : '&left=' . $historyIds[0] . '&right=' . $historyIds[1];

        $this->setRedirect(Route::_($url, false));

        return true;
    }

    /**
     * Approve a pending history entry: overwrites the live #__jed_extensions row
     * with that entry's content. Called from the "compare" layout's toolbar.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function approve(): bool
    {
        $this->checkToken();

        $app         = Factory::getApplication();
        $extensionId = $this->input->getInt('extension_id');
        $historyId   = $this->input->getInt('history_id');

        // Moderation is its own right (P1-03), not a by-product of core.edit - and this had no
        // permission check at all, so any authenticated backend user could promote a revision.
        if (!$app->getIdentity()->authorise('jed.approve', 'com_jed')) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        /** @var ExtensionModel $model */
        $model = $this->getModel();

        try {
            $model->approve($extensionId, $historyId);
            Factory::getApplication()->enqueueMessage(Text::_('COM_JED_EXTENSION_APPROVED_MESSAGE'));
        } catch (\Exception $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirect($this->returnUrl());

        return true;
    }

    /**
     * Reject a pending revision, with a reason from the shared vocabulary.
     *
     * The counterpart to approve(), offered from the same places. The reason is mandatory: a
     * rejection the developer cannot act on is not a moderation decision, it is a dead end.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function reject(): bool
    {
        $this->checkToken();

        $app         = Factory::getApplication();
        $extensionId = $this->input->getInt('extension_id');
        $historyId   = $this->input->getInt('history_id');
        $form        = (array) $this->input->post->get('jform', [], 'array');

        $reasonCode = (string) ($this->input->getCmd('reject_reason_code', '') ?: ($form['approved_reason'] ?? ''));
        $notes      = (string) ($this->input->getString('reject_reason_notes', '') ?: ($form['approved_notes'] ?? ''));

        if (!$app->getIdentity()->authorise('jed.approve', 'com_jed')) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        /** @var ExtensionModel $model */
        $model = $this->getModel();

        try {
            $model->reject($extensionId, $historyId, $reasonCode, $notes);
            $app->enqueueMessage(Text::_('COM_JED_EXTENSION_REJECTED_MESSAGE'));
        } catch (\Exception $e) {
            $app->enqueueMessage($e->getMessage(), 'error');

            // A refused rejection (no reason picked) goes back to where it was made, so the team
            // member can pick one instead of hunting for the listing again.
            $this->setRedirect($this->returnUrl($this->compareUrl($extensionId, $historyId)));

            return false;
        }

        $this->setRedirect($this->returnUrl());

        return true;
    }

    /**
     * Reassign a listing to another owner without the current owner's confirmation.
     *
     * The abandonware escape hatch (8.8.1). Guarded by its own permission - forcing a handover
     * is not something anyone who may edit a listing should be able to do - and the reason is
     * mandatory, because "the team moved it" without a why is not an answer a developer can
     * argue with later.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function forceTransfer(): bool
    {
        $this->checkToken();

        $app         = Factory::getApplication();
        $extensionId = $this->input->getInt('id') ?: (int) $app->getUserState('com_jed.edit.extension.live_id', 0);
        $code        = (string) $this->input->getString('transfer_organisation', '');
        $email       = (string) $this->input->getString('transfer_email', '');
        $reason      = (string) $this->input->getString('transfer_reason', '');
        $editUrl     = Route::_('index.php?option=com_jed&view=extension&layout=edit&id=' . $extensionId, false);

        if (!$app->getIdentity()->authorise('jed.transfer.force', 'com_jed')) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        if ($extensionId <= 0) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        try {
            $db      = Factory::getContainer()->get(DatabaseInterface::class);
            $service = new TransferService($db);
            $userId  = (int) $app->getIdentity()->id;

            // Checked before the lookup so a missing reason does not spend one of the team
            // member's address lookups.
            if (trim($reason) === '') {
                throw new \RuntimeException(Text::_('COM_JED_TRANSFER_ERROR_REASON_REQUIRED'));
            }

            // PRD-09: listings move between organisations. The target is the organisation's code;
            // an account e-mail is still accepted and resolves to the organisation that account
            // is primary contact of (created as a personal one for somebody who has none - the
            // usual case when a volunteer adopts an abandoned extension). The e-mail goes through
            // the same bounded lookup the developer side uses, so a team member probing addresses
            // is logged and rate-limited exactly as a developer would be.
            if (trim($code) !== '') {
                $organisation = $service->findOrganisation($code);
            } else {
                $recipient      = $service->findRecipient($email, $userId, $extensionId);
                $organisations  = new OrganisationService($db);
                $organisationId = (int) $organisations->personalOrganisationFor((int) $recipient->id);
                $organisation   = $service->findOrganisation((string) ($organisations->find($organisationId)->uid ?? ''));
            }

            $service->force($extensionId, $organisation, $userId, $reason);
            $app->enqueueMessage(Text::sprintf('COM_JED_TRANSFER_FORCED_MESSAGE_NAMED', $organisation->title));
        } catch (\Exception $e) {
            // Back to the form, still checked out, so the team member can correct the address or
            // the reason - a forced transfer is rare enough that losing the context costs more.
            $app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($editUrl);

            return false;
        }

        // Done with the listing: release the edit lock the form held, or it stays checked out to
        // this team member after they have left the page.
        $this->getModel()->checkin($extensionId);
        $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

        return true;
    }

    /**
     * Block the listing currently open in the edit form, with a stated reason.
     *
     * The reason code arrives from the block modal and is mandatory - the model rejects an
     * empty or unknown one, so a block can never end up without wording for the public notice.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function block(): bool
    {
        $this->checkToken();

        // The reason fields live in the edit form's "blocking" fieldset, so they arrive inside
        // jform - the toolbar button submits the whole form rather than a separate dialog.
        $form = (array) $this->input->post->get('jform', [], 'array');

        return $this->runListingStateChange(
            'jed.block',
            static fn (ExtensionModel $model, int $extensionId) => $model->block(
                $extensionId,
                (string) ($form['block_reason_code'] ?? ''),
                (string) ($form['block_reason_text'] ?? '')
            ),
            'COM_JED_EXTENSION_BLOCKED_MESSAGE'
        );
    }

    /**
     * Lift the block on the listing currently open in the edit form.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function unblock(): bool
    {
        $this->checkToken();

        return $this->runListingStateChange(
            'jed.block',
            static fn (ExtensionModel $model, int $extensionId) => $model->unblock($extensionId),
            'COM_JED_EXTENSION_UNBLOCKED_MESSAGE'
        );
    }

    /**
     * Soft-delete the listing currently open in the edit form.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function softDelete(): bool
    {
        $this->checkToken();

        return $this->runListingStateChange(
            'core.delete',
            static fn (ExtensionModel $model, int $extensionId) => $model->softDelete($extensionId),
            'COM_JED_EXTENSION_SOFT_DELETED_MESSAGE'
        );
    }

    /**
     * Undo a soft delete.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function restore(): bool
    {
        $this->checkToken();

        return $this->runListingStateChange(
            'core.delete',
            static fn (ExtensionModel $model, int $extensionId) => $model->restore($extensionId),
            'COM_JED_EXTENSION_RESTORED_MESSAGE'
        );
    }

    /**
     * Shared plumbing for the four state transitions: permission, id, call, message, redirect.
     *
     * @param string   $action     The com_jed permission the transition needs.
     * @param callable $transition fn(ExtensionModel, int $extensionId): void
     * @param string   $successKey Language key for the success message.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    private function runListingStateChange(string $action, callable $transition, string $successKey): bool
    {
        $app         = Factory::getApplication();
        $extensionId = $this->input->getInt('id') ?: (int) $app->getUserState('com_jed.edit.extension.live_id', 0);

        if (!$app->getIdentity()->authorise($action, 'com_jed')) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        if ($extensionId <= 0) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        /** @var ExtensionModel $model */
        $model = $this->getModel();

        try {
            $transition($model, $extensionId);
            $app->enqueueMessage(Text::_($successKey));
        } catch (\Exception $e) {
            $app->enqueueMessage($e->getMessage(), 'error');
        }

        // When the transition was made from the edit form, the form held the listing checked out;
        // leaving for the list without releasing it kept the listing locked to this team member.
        if ((string) $this->input->getBase64('return', '') === '') {
            $model->checkin($extensionId);
        }

        $this->setRedirect($this->returnUrl());

        return true;
    }

    /**
     * Enqueue a manual, one-off `extension.score_recalc` job for the extension
     * currently open in the edit form. Recalculation is always triggered this way,
     * per extension - never as a scheduled scan of the whole dataset.
     *
     * @return bool
     *
     * @since 4.0.0
     */
    public function recalculateScore(): bool
    {
        $this->checkToken();

        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.edit', 'com_jed')) {
            $app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=extensions', false));

            return false;
        }

        $extensionId = (int) $app->getUserState('com_jed.edit.extension.live_id', 0);

        if ($extensionId > 0) {
            $queueService = new QueueService(Factory::getContainer()->get(DatabaseInterface::class));
            $queueService->enqueue('extension.score_recalc', $extensionId, null, [], (int) $app->getIdentity()->id);

            $app->enqueueMessage(Text::_('COM_JED_EXTENSION_SCORE_RECALC_QUEUED'), 'message');
        }

        $this->setRedirect(Route::_('index.php?option=com_jed&view=extension&layout=edit&id=' . $extensionId, false));

        return true;
    }

    /**
     * Where to go after a moderation action.
     *
     * Actions started from a ticket post a `return` (the ticket's own address, base64-encoded, see
     * layouts/ticket/action_button.php) so the team member lands back on the ticket they were
     * working instead of on the Extensions list. Only internal addresses are followed.
     *
     * @param string|null $fallback Where to go without a usable `return`; the Extensions list by default.
     *
     * @return string
     *
     * @since 4.0.0
     */
    private function returnUrl(?string $fallback = null): string
    {
        $return = (string) $this->input->getBase64('return', '');

        if ($return !== '') {
            $url = base64_decode($return);

            if ($url !== false && $url !== '' && Uri::isInternal($url)) {
                return $url;
            }
        }

        return $fallback ?? Route::_('index.php?option=com_jed&view=extensions', false);
    }

    /**
     * The compare page for one revision against the live listing.
     *
     * @param int $extensionId The listing.
     * @param int $historyId   The revision.
     *
     * @return string
     *
     * @since 4.0.0
     */
    private function compareUrl(int $extensionId, int $historyId): string
    {
        return Route::_(
            'index.php?option=com_jed&view=extension&layout=compare&id=' . $extensionId . '&right=' . $historyId,
            false
        );
    }
}
