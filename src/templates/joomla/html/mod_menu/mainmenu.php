<?php

/**
 * @package     Joomla.Site
 * @subpackage  mod_menu
 *
 * Joomla.org change: "mainmenu" layout for the dropdown primary menu in the sub navigation (position-1).
 * Based on the Joomla 4.4.9 mod_menu default layout; changes are marked with "Joomla.org change".
 *
 * @copyright   (C) 2009 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Helper\ModuleHelper;

// Joomla.org change: the mod_menu script is not loaded. Submenus open on hover and keyboard focus with CSS only
// (scss/blocks/_site-subnav.scss), and the script would mark them aria-hidden while they can still take focus.

$id = '';

if ($tagId = $params->get('tag_id', '')) {
    $id = ' id="' . $tagId . '"';
}

// The menu class is deprecated. Use mod-menu instead
// Joomla.org change: nav-pills for the sub navigation styling
?>
<ul<?php echo $id; ?> class="mod-menu mod-list nav nav-pills <?php echo $class_sfx; ?>">
<?php foreach ($list as $i => &$item) {
    $itemParams = $item->getParams();
    $class      = 'nav-item item-' . $item->id;

    if ($item->id == $default_id) {
        $class .= ' default';
    }

    if ($item->id == $active_id || ($item->type === 'alias' && $itemParams->get('aliasoptions') == $active_id)) {
        $class .= ' current';
    }

    if (in_array($item->id, $path)) {
        $class .= ' active';
    } elseif ($item->type === 'alias') {
        $aliasToId = $itemParams->get('aliasoptions');

        if (count($path) > 0 && $aliasToId == $path[count($path) - 1]) {
            $class .= ' active';
        } elseif (in_array($aliasToId, $path)) {
            $class .= ' alias-parent-active';
        }
    }

    if ($item->type === 'separator') {
        $class .= ' divider';
    }

    if ($item->deeper) {
        // Joomla.org change: dropdown for the Bootstrap dropdown menu positioning
        $class .= ' deeper dropdown';
    }

    if ($item->parent) {
        $class .= ' parent';
    }

    echo '<li class="' . $class . '">';

    // Joomla.org change: use the mainmenu item layouts
    switch ($item->type) :
        case 'separator':
        case 'component':
        case 'heading':
        case 'url':
            require ModuleHelper::getLayoutPath('mod_menu', 'mainmenu_' . $item->type);
            break;

        default:
            require ModuleHelper::getLayoutPath('mod_menu', 'mainmenu_url');
            break;
    endswitch;

    // The next item is deeper.
    if ($item->deeper) {
        // Joomla.org change: the submenu is a Bootstrap dropdown menu
        echo '<ul class="mod-menu__sub dropdown-menu">';
    } elseif ($item->shallower) {
        // The next item is shallower.
        echo '</li>';
        echo str_repeat('</ul></li>', $item->level_diff);
    } else {
        // The next item is on the same level.
        echo '</li>';
    }
}
?></ul>
