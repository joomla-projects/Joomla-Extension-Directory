<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Site\Field;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Jed\Component\Jed\Administrator\MediaHandling\ImageSize;
use Jed\Component\Jed\Site\Helper\JedHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

/**
 * The listing's main image: an upload with a preview of the stored image, or of the one chosen.
 *
 * The media manager the backend uses is closed to developers, so the file goes through the same
 * upload path as the screenshots. The stored value is never taken from the request.
 *
 * @since 4.0.0
 */
class ListingimageField extends FormField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  4.0.0
     */
    protected $type = 'Listingimage';

    /**
     * Method to get the field input markup.
     *
     * @return string
     *
     * @since 4.0.0
     */
    protected function getInput(): string
    {
        Factory::getApplication()->getDocument()->getWebAssetManager()
            ->useScript('com_jed.listingImage');

        $value   = (string) $this->value;
        $url     = $value !== '' ? JedHelper::formatImage($value, ImageSize::SMALL) : '';
        $descId  = $this->id . '-desc';
        [$w, $h] = ImageSize::LARGE->getMaximumDimensions();

        $html = '<div class="jed-listing-image">'
            . '<img class="jed-listing-image__preview img-thumbnail mb-2" alt="" width="360"'
            . ' src="' . htmlspecialchars($url, ENT_QUOTES) . '"' . ($url === '' ? ' hidden' : '') . '>'
            . '<input type="file" class="form-control jed-listing-image__input" accept="image/png,image/jpeg,image/gif"'
            . ' name="' . htmlspecialchars($this->name, ENT_QUOTES) . '" id="' . htmlspecialchars($this->id, ENT_QUOTES) . '"'
            . ' aria-describedby="' . htmlspecialchars($descId, ENT_QUOTES) . '">'
            . '<div id="' . htmlspecialchars($descId, ENT_QUOTES) . '" class="form-text">'
            . htmlspecialchars(Text::sprintf('COM_JED_EXTENSION_LOGO_DESCR', $w, $h), ENT_QUOTES)
            . '</div>'
            . '</div>';

        return $html;
    }
}
