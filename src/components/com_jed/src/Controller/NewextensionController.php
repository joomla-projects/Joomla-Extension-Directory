<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Site\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Exception;
use Jed\Component\Jed\Administrator\Access\JedAccessHelper;
use Jed\Component\Jed\Administrator\Parser\DetectionRateLimit;
use Jed\Component\Jed\Site\Helper\JedHelper;
use Jed\Component\Jed\Site\Model\NewextensionModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use RuntimeException;

/**
 * Controller for the "create a new extension" wizard.
 *
 * Layout "default" lets the user pick a source (upload/git/manual); the two AJAX tasks below
 * (uploadFile/readGit) detect the extension's data from that source and stash it in the session.
 * Layout "form" then renders forms/extensionform.xml pre-filled from that session data, and
 * save() creates the new #__jed_extensions (+ history) rows via NewextensionModel::save().
 *
 * @since 1.0.0
 */
class NewextensionController extends FormController
{
    /**
     * Method to abort current operation and clear any detected manifest data.
     *
     * @param null $key
     *
     * @return void
     *
     * @since 1.0.0
     * @throws Exception
     */
    public function cancel($key = null): void
    {
        Factory::getApplication()->setUserState(NewextensionModel::SESSION_KEY, null);

        $this->setRedirect(Route::_('index.php?option=com_jed&view=newextension', false));
    }

    /**
     * Clears any previously detected manifest data and sends the user straight to the blank form
     * (the "manuell" choice on the default layout).
     *
     * @return void
     *
     * @since 1.0.0
     * @throws Exception
     */
    public function manual(): void
    {
        Factory::getApplication()->setUserState(NewextensionModel::SESSION_KEY, null);

        $this->setRedirect(Route::_('index.php?option=com_jed&view=newextension&layout=form', false));
    }

    /**
     * Method to save the form data.
     *
     * Redirects to the (edit-only) extensionform view for the newly created extension so the
     * user can immediately continue editing it (upload images, add maintainers, ...).
     *
     * @param null $key
     * @param null $urlVar
     *
     * @return void
     *
     * @since  1.0.0
     * @throws Exception
     */
    public function save($key = null, $urlVar = null): void
    {
        $this->checkToken();

        /** @var NewextensionModel $model */
        $model = $this->getModel('Newextension');
        $data  = $this->input->post->get('jform', [], 'array');

        $form = $model->getForm($data, false);

        if (!$form) {
            throw new Exception(Text::_('JERROR_LOADFILE_FAILED'), 500);
        }

        $validatedData = $model->validate($form, $data);

        if ($validatedData === false) {
            $this->setMessage(Text::_('JGLOBAL_ERROR_SAVE_FAILED'), 'warning');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=newextension&layout=form', false));

            return;
        }

        try {
            $extensionId = $model->save($validatedData);
        } catch (Exception $e) {
            $this->setMessage($e->getMessage() ?: Text::_('JGLOBAL_ERROR_SAVE_FAILED'), 'warning');
            $this->setRedirect(Route::_('index.php?option=com_jed&view=newextension&layout=form', false));

            return;
        }

        Factory::getApplication()->setUserState(NewextensionModel::SESSION_KEY, null);

        $this->setMessage(Text::_('COM_JED_NEWEXTENSION_SUBMITTED'));

        // Without core.edit.own the edit form answers 401, so such a submitter goes to the dashboard.
        $target = $this->getModel('Extensionform', 'Site')->isAuthorised((int) $extensionId)
            ? 'index.php?option=com_jed&view=extensionform&layout=edit&id=' . (int) $extensionId
            : 'index.php?option=com_jed&view=dashboard';

        $this->setRedirect(Route::_($target, false));
    }

    /**
     * AJAX task: receives an uploaded extension zip, extracts it, reads its manifest, stores the
     * detected data in the session and returns it as JSON.
     *
     * @return void
     *
     * @since 1.0.0
     */
    public function uploadFile(): void
    {
        $this->checkToken();

        if (!JedHelper::isLoggedIn()) {
            $this->sendJson(['success' => false, 'message' => Text::_('COM_JED_EXTENSION_NO_ACCESS_LABEL')]);

            return;
        }

        // The same per-user gate as the final save (NewextensionModel::save()), checked before
        // any package is read: a banned user, or one without the create_listing privilege, gets
        // the reason now instead of after the detection work.
        try {
            JedAccessHelper::assertMayCreateListing((int) Factory::getApplication()->getIdentity()->id);
        } catch (RuntimeException $e) {
            $this->sendJson(['success' => false, 'message' => $e->getMessage()]);

            return;
        }

        if (!$this->withinDetectionLimit()) {
            return;
        }

        /** @var NewextensionModel $model */
        $model = $this->getModel('Newextension');

        // Parsing runs third-party code (the manifest/zip readers) that can emit PHP warnings or
        // deprecation notices; with display_errors on, those would print straight into this AJAX
        // response and corrupt the JSON the front-end is about to parse. Buffer and discard them.
        ob_start();
        $result = $model->parseUploadedFile($_FILES['extensionfile'] ?? []);
        ob_end_clean();

        $this->sendJson($result);
    }

    /**
     * AJAX task: reads the latest GitHub release of the given repository URL, reads its manifest,
     * stores the detected data in the session and returns it as JSON.
     *
     * @return void
     *
     * @since 1.0.0
     */
    public function readGit(): void
    {
        $this->checkToken();

        if (!JedHelper::isLoggedIn()) {
            $this->sendJson(['success' => false, 'message' => Text::_('COM_JED_EXTENSION_NO_ACCESS_LABEL')]);

            return;
        }

        // The same per-user gate as the final save (NewextensionModel::save()), checked before
        // any package is read: a banned user, or one without the create_listing privilege, gets
        // the reason now instead of after the detection work.
        try {
            JedAccessHelper::assertMayCreateListing((int) Factory::getApplication()->getIdentity()->id);
        } catch (RuntimeException $e) {
            $this->sendJson(['success' => false, 'message' => $e->getMessage()]);

            return;
        }

        if (!$this->withinDetectionLimit()) {
            return;
        }

        $url = (string) Factory::getApplication()->getInput()->getString('git_url', '');

        /** @var NewextensionModel $model */
        $model = $this->getModel('Newextension');

        // See the same guard in uploadFile() above - the joomla/github client (and the zip/manifest
        // readers) can print warnings straight into this AJAX response and break the JSON.
        ob_start();
        $result = $model->parseGithubUrl($url);
        ob_end_clean();

        $this->sendJson($result);
    }

    /**
     * Counts a package detection against the user's limit, or answers with a refusal.
     *
     * uploadFile and readGit share one budget: each unpacks a zip, and readGit makes the server
     * download one.
     *
     * @return bool  True when the detection may go ahead.
     *
     * @since __DEPLOY_VERSION__
     */
    private function withinDetectionLimit(): bool
    {
        if (DetectionRateLimit::hit((int) Factory::getApplication()->getIdentity()->id)) {
            return true;
        }

        $this->sendJson([
            'success' => false,
            'message' => Text::sprintf('COM_JED_NEWEXTENSION_DETECT_RATE_LIMIT', DetectionRateLimit::LIMIT, DetectionRateLimit::WINDOW_MINUTES),
        ]);

        return false;
    }

    /**
     * Sends a result array as a JSON response and terminates the request, matching the shape the
     * front-end JS (media/com_jed/js/newextension.js) expects:
     * {"success": true, "data": {...}} or {"success": false, "message": "..."}.
     *
     * @param array $result
     *
     * @return void
     *
     * @since 1.0.0
     */
    private function sendJson(array $result): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        echo json_encode($result);

        $app->close();
    }
}
