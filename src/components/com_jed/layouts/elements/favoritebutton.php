<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. All rights reserved.
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\CMS\Language\Text;

/**
 * @param int  $extensionId The extension to bookmark
 * @param bool   $isFavorited Whether the current user has already bookmarked it
 * @param string $title       The extension name, so the button says which listing it bookmarks
 */

/**
*
 *
 * @var array $displayData
*/
extract($displayData);

$label = empty($title)
    ? Text::_('COM_JED_FAVORITE_TOGGLE_LABEL')
    : Text::sprintf('COM_JED_FAVORITE_TOGGLE_LABEL_NAME', htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8'));

?>
<button type="button" class="jed-favorite-btn btn btn-link p-0" data-extension-id="<?php echo (int) $extensionId; ?>"
        aria-pressed="<?php echo $isFavorited ? 'true' : 'false'; ?>"
        aria-label="<?php echo $label; ?>">
    <i class="<?php echo $isFavorited ? 'fa-solid' : 'fa-regular'; ?> fa-bookmark" aria-hidden="true"></i>
</button>
