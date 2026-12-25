<?php

/**
 * @package JED
 *
 * @subpackage VEL
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Vel\Administrator\Controller;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

/**
 * Default controller for com_vel's admin side.
 *
 * @since 4.0.0
 */
class DisplayController extends BaseController
{
    /**
     * @var string
     *
     * @since 4.0.0
     */
    protected $default_view = 'dashboard';

    /**
     * @param bool  $cachable  Whether the view may be cached.
     * @param array $urlparams URL parameters safe for caching.
     *
     * @return static
     *
     * @since 4.0.0
     */
    public function display($cachable = false, $urlparams = [])
    {
        $view   = strtolower((string) $this->input->get('view', $this->default_view));
        $layout = self::normaliseLayout((string) $this->input->get('layout', 'default', 'string'));
        $id     = $this->input->getInt('id');

        // The edit layouts and the lists they fall back to. Nobody opens an edit layout (or one of
        // its parts, edit_*) for a row they did not check out first.
        $lists = ['advisory' => 'advisories', 'report' => 'reports', 'feeditem' => 'feeditems'];

        if (
            isset($lists[$view])
            && ($layout === 'edit' || str_starts_with($layout, 'edit_'))
            && !$this->checkEditId('com_vel.edit.' . $view, $id)
        ) {
            if (!\count($this->app->getMessageQueue())) {
                $this->setMessage(Text::sprintf('JLIB_APPLICATION_ERROR_UNHELD_ID', $id), 'error');
            }

            $this->setRedirect(Route::_('index.php?option=com_vel&view=' . $lists[$view], false));

            return $this;
        }

        return parent::display($cachable, $urlparams);
    }

    /**
     * The layout the view will actually render. parent::display() reads the layout with the
     * `string` filter and HtmlView keeps the part after a `template:` prefix and drops every
     * character outside `A-Z0-9_.-` - so `_:edit` opens the edit layout and must be checked as
     * `edit`. Lower case, because a case-insensitive file system finds `Edit` too.
     *
     * The same rule as com_jed's ViewAccess::normaliseLayout(), kept here so this controller does
     * not depend on com_jed being loadable.
     *
     * @param string $layout The requested layout.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    public static function normaliseLayout(string $layout): string
    {
        if (str_contains($layout, ':')) {
            $layout = explode(':', $layout)[1];
        }

        return strtolower((string) preg_replace('/[^A-Z0-9_\.-]/i', '', $layout));
    }
}
