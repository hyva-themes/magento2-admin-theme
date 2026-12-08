<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use Magento\Framework\Escaper;

/**
 * The shared file field: put FileField::attribute() on an <input type="file"> and file-field.js (loaded on every
 * native page) draws a drop zone around it. The input stays in the form and is what posts; a dropped file is
 * assigned to it. Options:
 * - image (bool): show a thumbnail of a chosen image;
 * - hint (string): what may be chosen, such as "PNG or JPG up to 2 MB"; without one the input's accept is listed;
 * - maxSize (int): bytes; larger files are refused with a message;
 * - list (bool, default true): list the chosen files; false where the page shows the file itself (AJAX uploads).
 */
class FileField
{
    /** @param array{image?: bool, hint?: string, maxSize?: int, list?: bool} $options */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function attribute(Escaper $escaper, array $options = []): string
    {
        $data = $options + [
            'button' => ControlClasses::button('small'),
            'remove' => ControlClasses::button('small', 'quiet', true),
            'texts' => [
                'choose' => (string) __('Choose file'),
                'chooseMany' => (string) __('Choose files'),
                'replace' => (string) __('Replace file'),
                'drag' => (string) __('or drag and drop it here'),
                'dragMany' => (string) __('or drag and drop them here'),
                'drop' => (string) __('Drop to add'),
                'remove' => (string) __('Remove %1'),
                'accepted' => (string) __('Accepted: %1'),
                'upTo' => (string) __('Up to %1'),
                'images' => (string) __('images'),
                'type' => (string) __('%1 is not an accepted file type.'),
                'size' => (string) __('%1 is larger than %2.'),
                'one' => (string) __('Drop one file at a time.'),
                'chosen' => (string) __('%1 chosen'),
                'cleared' => (string) __('File removed'),
            ],
        ];

        return ' data-file-field="' . $escaper->escapeHtmlAttr(json_encode($data, JSON_THROW_ON_ERROR)) . '"';
    }
}
