<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\Escaper;

/**
 * The shared file field: put FileField::attribute() on an <input type="file"> and file-field.js (which every
 * native page loads once it has such an input) draws the design system's Image upload around it (ImageUpload: the U1 zone for images, the compact U3
 * row for other files). The input stays in the form and is what posts; a dropped or pasted file is assigned to it.
 * A chosen file shows as an Image row (ImageRow: thumbnail or file type, name, size and dimensions, Replace, a neutral
 * remove); a single-file field hides its zone meanwhile. Options:
 * - image (bool): an image field (thumbnail, paste, the Media Gallery);
 * - layout ('zone'|'row'): U1 zone or U3 row; images default to the zone, other files to the row;
 * - hint (string): what may be chosen, such as "PNG or JPG up to 2 MB"; without one the input's accept is listed;
 * - maxSize (int): bytes; larger files are refused with a message;
 * - list (bool, default true): list the chosen files; false where the page shows the file itself (AJAX uploads).
 *
 * The stored file (current()) follows the input in the same parent: while it is there and nothing new is chosen, a
 * single-file field shows only that row, with Replace; choosing a file shows the new one in its place.
 *
 * An image field also offers "Choose from Media Gallery" when the admin user may open the media picker: the page
 * then renders the shared picker dialog once (form/file-field-media.phtml, at the end of the body), and the chosen
 * asset is fetched and assigned to the input like a dropped file, so the form still posts an upload.
 */
class FileField
{
    /** The id of the media picker dialog the image fields of a page share. */
    public const MEDIA_DIALOG = 'hyva-file-field-media';

    /**
     * Whether this request rendered an image field, so the page needs the shared media picker dialog.
     *
     * @var bool
     */
    private static bool $imageFields = false;

    /**
     * The attribute that makes an <input type="file"> the shared drop zone (leading space, escaped).
     *
     * @param Escaper $escaper
     * @param array{image?: bool, hint?: string, maxSize?: int, list?: bool} $options
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function attribute(Escaper $escaper, array $options = [], ?Styles $styles = null): string
    {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        $button = static fn (string $size = 'default', string $variant = 'secondary', bool $icon = false): string
            => $styles?->button($size, $variant, $icon) ?? ControlClasses::button($size, $variant, $icon);
        if (!empty($options['image'])) {
            self::$imageFields = true;
            $options['mediaDialog'] = self::MEDIA_DIALOG;
        }
        $data = $options + [
            'layout' => empty($options['image']) ? 'row' : 'zone',
            'button' => $button('small'),
            'remove' => ImageRow::removeButton($styles),
            'classes' => [
                'zone' => $get('image-upload.zone', ImageUpload::ZONE),
                'row' => $get('image-upload.row', ImageUpload::ROW),
                'rowButton' => $get('image-upload.row-button', ImageUpload::ROW_BUTTON),
                'icon' => $get('image-upload.icon', ImageUpload::ICON),
                'iconSmall' => $get('image-upload.icon-small', ImageUpload::ICON_SMALL),
                'message' => $get('image-upload.message', ImageUpload::MESSAGE),
                'title' => $get('image-upload.title', ImageUpload::TITLE),
                'hint' => $get('image-upload.hint', ImageUpload::HINT),
                'corner' => $get('image-upload.zone-corner', ImageUpload::ZONE_CORNER),
                'gallery' => $button('small', 'menu'),
                'item' => $get('image-row.row', ImageRow::ROW),
                'thumb' => $get('image-row.thumb', ImageRow::THUMB),
                'image' => $get('image-row.image', ImageRow::IMAGE),
                'fileType' => $get('image-row.file-type', ImageRow::FILE_TYPE),
                'text' => $get('image-row.text', ImageRow::TEXT),
                'name' => $get('image-row.name', ImageRow::NAME),
                'meta' => $get('image-row.meta', ImageRow::META),
                'actions' => $get('image-row.actions', ImageRow::ACTIONS),
                'menu' => $get('control.view-menu', ControlClasses::VIEW_MENU),
                'menuItem' => $get('control.view-menu-item', ControlClasses::VIEW_MENU_ITEM) . ' group/item',
                'menuIcon' => $get('control.menu-icon', ControlClasses::MENU_ICON),
            ],
            'texts' => [
                'upload' => (string) __('Drag and drop or click to upload'),
                'uploadMany' => (string) __('Drag and drop or click to upload files'),
                'paste' => (string) __('or paste with %1'),
                'replaceMenu' => (string) __('Replace'),
                'uploadItem' => (string) __('Upload'),
                'fromGallery' => (string) __('From the gallery'),
                'pasted' => (string) __('%1 pasted'),
                'choose' => (string) __('Choose file'),
                'chooseMany' => (string) __('Choose files'),
                'replace' => (string) __('Replace file'),
                'drag' => (string) __('or drag and drop it here'),
                'dragMany' => (string) __('or drag and drop them here'),
                'drop' => (string) __('Drop to add'),
                'remove' => (string) __('Remove %1'),
                'removeImage' => (string) __('Remove image'),
                'removeFile' => (string) __('Remove file'),
                'accepted' => (string) __('Accepted: %1'),
                'upTo' => (string) __('up to %1'),
                'images' => (string) __('images'),
                'type' => (string) __('%1 is not an accepted file type.'),
                'size' => (string) __('%1 is larger than %2.'),
                'one' => (string) __('Drop one file at a time.'),
                'chosen' => (string) __('%1 chosen'),
                'cleared' => (string) __('File removed'),
                'gallery' => (string) __('From the gallery'),
                'galleryLoad' => (string) __('The Media Gallery could not be loaded.'),
                'galleryFetch' => (string) __(
                    '%1 could not be loaded from the Media Gallery. Try again or choose another image.'
                ),
            ],
        ];

        return ' data-file-field="' . $escaper->escapeHtmlAttr(json_encode($data, JSON_THROW_ON_ERROR)) . '"';
    }

    /**
     * Check whether this request rendered an image field.
     *
     * Whether this request rendered an image field, so the page needs the shared media picker dialog. Templates
     * render before the end of the body, where form/file-field-media.phtml asks.
     *
     * @return bool
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function hasImageFields(): bool
    {
        return self::$imageFields;
    }

    /**
     * The stored file, as an Image row (ImageRow): its thumbnail (with a URL; otherwise a tile with its type), its
     * basename (the full stored path in the tooltip and for screen readers), a caption and the caller's delete control
     * at the end. A checked delete control strikes the name through. file-field.js adds Replace to it when it follows
     * a single-file input in the same parent.
     *
     * @param Escaper $escaper
     * @param string $path the stored path
     * @param string $url the file's URL, or '' when it has none
     * @param string $caption
     * @param string $control the caller's delete control, as HTML
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function current(
        Escaper $escaper,
        string $path,
        string $url,
        string $caption,
        string $control = '',
        ?Styles $styles = null
    ): string {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Derive a display name without accessing the filesystem.
        $name = basename(str_replace('\\', '/', $path)) ?: $path;
        $dot = strrpos($name, '.');
        $extension = $dot === false ? '' : strtoupper(substr($name, $dot + 1));
        $thumbnail = $url === ''
            ? '<span class="' . $escaper->escapeHtmlAttr($get('image-row.file-type', ImageRow::FILE_TYPE))
                . '" aria-hidden="true">'
                . $escaper->escapeHtml(substr($extension, 0, 4)) . '</span>'
            : '<a class="'
                . $escaper->escapeHtmlAttr(
                    $get('image-row.thumb', ImageRow::THUMB) . ' group-has-[:checked]/current:opacity-50'
                )
                . '" target="_blank" rel="noopener" href="' . $escaper->escapeUrl($url) . '" title="'
                . $escaper->escapeHtmlAttr($path) . '">'
                . '<img class="' . $escaper->escapeHtmlAttr($get('image-row.image', ImageRow::IMAGE))
                . '" loading="lazy" alt="'
                . $escaper->escapeHtmlAttr($caption . ': ' . $path) . '" src="' . $escaper->escapeUrl($url) . '"></a>';

        return '<div class="@container min-w-0" data-file-current>'
            . '<div class="' . $escaper->escapeHtmlAttr($get('image-row.row', ImageRow::ROW)) . '">'
            . $thumbnail
            . '<span class="' . $escaper->escapeHtmlAttr($get('image-row.text', ImageRow::TEXT))
                . '" title="' . $escaper->escapeHtmlAttr($path) . '">'
            . '<span class="'
                . $escaper->escapeHtmlAttr(
                    $get('image-row.name', ImageRow::NAME) . ' group-has-[:checked]/current:text-muted'
                    . ' group-has-[:checked]/current:line-through'
                )
                . '" aria-hidden="true">' . $escaper->escapeHtml($name) . '</span>'
            . '<span class="sr-only">' . $escaper->escapeHtml($path) . '</span>'
            . '<span class="' . $escaper->escapeHtmlAttr($get('image-row.meta', ImageRow::META))
                . '" data-file-current-meta>'
                . $escaper->escapeHtml($caption) . '</span>'
            . '</span>'
            . '<div class="' . $escaper->escapeHtmlAttr($get('image-row.actions', ImageRow::ACTIONS))
                . ' min-w-0" data-file-current-actions>'
                . $control . '</div>'
            . '</div></div>';
    }
}
