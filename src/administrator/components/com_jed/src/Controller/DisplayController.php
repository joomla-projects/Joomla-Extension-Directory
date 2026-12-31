<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Exception;
use Jed\Component\Jed\Administrator\Helper\ViewAccess;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

use function defined;

/**
 * Jed master display controller.
 *
 * @since 4.0.0
 */
class DisplayController extends BaseController
{
    /**
     * The default view.
     *
     * @var   string
     * @since 4.0.0
     */
    protected $default_view = 'extensions';

    /**
     * The views that show one record, with the list each falls back to.
     *
     * @var array<string, string>
     * @since __DEPLOY_VERSION__
     */
    private const RECORD_VIEWS = [
        'extension'      => 'extensions',
        'extensionimage' => 'extensionimages',
        'organisation'   => 'organisations',
        'review'         => 'reviews',
        'ticket'         => 'tickets',
    ];

    /**
     * Method to display a view.
     *
     * @param bool  $cachable  If true, the view output will be cached
     * @param array $urlparams An array of safe URL parameters and their variable types, for valid values see {@link JFilterInput::clean()}.
     *
     * @return DisplayController
     *
     * @since  4.0.0
     * @throws Exception
     */
    public function display($cachable = false, $urlparams = []): DisplayController
    {
        // Get the document object.
        $document = $this->app->getDocument();

        // Set the default view name and format from the Request.
        $vName   = $this->input->get('view', $this->default_view);
        $vFormat = $document->getType();
        $lName   = $this->input->get('layout', 'default', 'string');

        ViewAccess::check($this->app->getIdentity(), 'com_jed', $lName, isset(self::RECORD_VIEWS[strtolower($vName)]));

        // Nobody opens an edit layout for a record they did not open through its edit task first
        // (which checks the right to edit), the same rule com_vel applies.
        $id   = $this->input->getInt('id', 0);
        $list = $this->unheldEditFallback($vName, $lName, $id);

        if ($list !== null) {
            if (!\count($this->app->getMessageQueue())) {
                $this->setMessage(Text::sprintf('JLIB_APPLICATION_ERROR_UNHELD_ID', $id), 'error');
            }

            $this->setRedirect(Route::_('index.php?option=com_jed&view=' . $list, false));

            return $this;
        }

        // Get and render the view.
        if ($view = $this->getView($vName, $vFormat)) {
            $model = $this->getModel($vName);
            $view->setModel($model, true);

            if ($vName === 'extension') {
                // We need to add extra views
                // For the default layout, we need to also push the action logs model into the view
                $extensionimagesModel      = $this->getModel('Extensionimages');
                $extensionimageModel       = $this->getModel('Extensionimage');

                // And push the model into the view
                $view->setModel($extensionimagesModel, false);
                $view->setModel($extensionimageModel, false);
            }

            $view->setLayout($lName);

            // Push document object into the view.
            $view->document = $document;

            $view->display();
        }

        return $this;
    }

    /**
     * The list to send the user back to when they ask for the edit layout of a record that is not
     * held for them as opened for editing; null when the request may go ahead.
     *
     * @param string $view   The requested view.
     * @param string $layout The requested layout, as it came in.
     * @param int    $id     The requested record id.
     *
     * @return string|null
     *
     * @since __DEPLOY_VERSION__
     */
    protected function unheldEditFallback(string $view, string $layout, int $id): ?string
    {
        $view = strtolower($view);

        if (
            $id <= 0
            || !isset(self::RECORD_VIEWS[$view])
            || !ViewAccess::isEditLayout(ViewAccess::normaliseLayout($layout))
            || $this->checkEditId('com_jed.edit.' . $view, $id)
        ) {
            return null;
        }

        return self::RECORD_VIEWS[$view];
    }
}
