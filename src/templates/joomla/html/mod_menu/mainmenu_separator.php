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

use Joomla\CMS\HTML\HTMLHelper;

$title      = $item->anchor_title ? ' title="' . $item->anchor_title . '"' : '';
$anchor_css = $item->anchor_css ?: '';
$linktype   = $item->title;

// Joomla.org change: style as a nav-link, and make dropdown parents focusable so keyboard users can open them
$anchor_css = trim('nav-link ' . $anchor_css);
$tabindex   = '';

if ($item->deeper) {
    $anchor_css .= ' dropdown-toggle';
    $tabindex    = ' tabindex="0"';
}

if ($item->menu_icon) {
    // The link is an icon
    if ($itemParams->get('menu_text', 1)) {
        // If the link text is to be displayed, the icon is added with aria-hidden
        $linktype = '<span class="p-2 ' . $item->menu_icon . '" aria-hidden="true"></span>' . $item->title;
    } else {
        // If the icon itself is the link, it needs a visually hidden text
        $linktype = '<span class="p-2 ' . $item->menu_icon . '" aria-hidden="true"></span><span class="visually-hidden">' . $item->title . '</span>';
    }
} elseif ($item->menu_image) {
    // The link is an image, maybe with its own class
    $image_attributes = [];

    if ($item->menu_image_css) {
        $image_attributes['class'] = $item->menu_image_css;
    }

    $linktype = HTMLHelper::_('image', $item->menu_image, $item->title, $image_attributes);

    if ($itemParams->get('menu_text', 1)) {
        $linktype .= '<span class="image-title">' . $item->title . '</span>';
    }
}

?>
<span class="mod-menu__separator separator <?php echo $anchor_css; ?>"<?php echo $title . $tabindex; ?>><?php echo $linktype; ?></span>
