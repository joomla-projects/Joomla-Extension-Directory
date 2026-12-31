<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * Who may open the non-list layouts of the administrator views.
 *
 * The edit, history and compare layouts show the whole record, internal fields included. They are
 * normally reached through a task that checks the right to edit, but the layout can also be
 * requested directly, so the dispatcher has to check it too.
 *
 * The layout is compared the way the view will use it (see normaliseLayout()): Joomla drops a
 * `template:` prefix and every character outside `A-Z0-9_.-` before it looks for the file, so
 * `_:compare` or `com pare` open the compare layout and must be checked as such.
 *
 * @since 4.0.0
 */
final class ViewAccess
{
    /**
     * Layouts that only a user who may edit anything in the component may open.
     *
     * @since 4.0.0
     */
    private const MODERATION_LAYOUTS = ['historylist', 'compare', 'deleted'];

    /**
     * Throw when the user may not open the requested layout.
     *
     * @param User   $user       The current user.
     * @param string $component  The component, for example `com_jed`.
     * @param string $layout     The requested layout, as it came in.
     * @param bool   $recordView Whether the view shows a single record, so that its default layout
     *                           shows that whole record too.
     *
     * @return void
     *
     * @throws Exception With code 403.
     *
     * @since 4.0.0
     */
    public static function check(User $user, string $component, string $layout, bool $recordView = false): void
    {
        if (!self::mayOpen($user, $component, $layout, $recordView)) {
            throw new Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Whether the user may open the requested layout.
     *
     * @param User   $user       The current user.
     * @param string $component  The component, for example `com_jed`.
     * @param string $layout     The requested layout, as it came in.
     * @param bool   $recordView Whether the view shows a single record.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    public static function mayOpen(User $user, string $component, string $layout, bool $recordView = false): bool
    {
        $layout = self::normaliseLayout($layout);

        if ($layout === 'default' || $layout === '') {
            // A list needs no more than access to the component; one record shown whole is
            // moderation, like the history of that record.
            return !$recordView || $user->authorise('core.edit', $component);
        }

        if ($user->authorise('core.edit', $component)) {
            return true;
        }

        return !\in_array($layout, self::MODERATION_LAYOUTS, true) && $user->authorise('core.edit.own', $component);
    }

    /**
     * The layout the view will actually render: the part after a `template:` prefix, without the
     * characters HtmlView::loadTemplate() strips, in lower case (layout files are lower case, and
     * a case-insensitive file system finds them in any case).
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

    /**
     * Whether a (normalised) layout is an edit form or one of its parts (`edit_*`).
     *
     * @param string $layout The normalised layout.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    public static function isEditLayout(string $layout): bool
    {
        return $layout === 'edit' || str_starts_with($layout, 'edit_');
    }
}
