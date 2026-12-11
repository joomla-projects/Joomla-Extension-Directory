<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
// phpcs:enable PSR1.Files.SideEffects

/**
*
 *
 * @var array $displayData
*/
?>
<hr>

<h2><?php echo Text::_('COM_JED_REVIEW_REPORT_HEADING'); ?></h2>
<p><?php echo Text::_('COM_JED_REVIEW_REPORT_USE_LISTING_BUTTON'); ?></p>
<?php
// The support page, else the website. The e-mail address is not public anywhere else, so not here either.
$contactUrl = trim((string) ($displayData->support_url ?? '')) ?: trim((string) ($displayData->developer_url ?? ''));
?>
<?php if (preg_match('#^https?://#i', $contactUrl)) : ?>
<h2><?php echo Text::_('COM_JED_REVIEW_REPORT_PROBLEMS_HEADING'); ?></h2>
<p><?php echo Text::sprintf('COM_JED_REVIEW_REPORT_CONTACT_DEVELOPER', htmlspecialchars($contactUrl, ENT_QUOTES, 'UTF-8')); ?></p>
<?php endif; ?>
<p><br></p>
<div class="alert alert-info">
    <?php echo Text::_('COM_JED_REVIEW_REPORT_DISCLAIMER'); ?></div>
