<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\Image\AdapterFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The image files a product image upload (gallery, variation images, visual swatches) accepts, for file inputs.
 *
 * Magento's upload controllers accept the formats its image adapter supports: GIF, JPEG and PNG on Magento Open
 * Source and Adobe Commerce 2.4, plus WebP and AVIF where the image adapter supports them.
 * Offering a type the server rejects would only end in an upload error, so the list follows the adapter.
 */
class ProductImageTypes implements ArgumentInterface
{
    private const BASE = ['gif', 'jpg', 'jpeg', 'png'];
    private const OPTIONAL = ['webp', 'avif'];

    /** @var list<string>|null */
    private ?array $extensions = null;

    public function __construct(private readonly AdapterFactory $images)
    {
    }

    /**
     * @return list<string> lower-case extensions without the dot
     */
    public function getExtensions(): array
    {
        if ($this->extensions === null) {
            try {
                $image = $this->images->create();
                $supported = method_exists($image, 'getSupportedFormats') ? (array) $image->getSupportedFormats() : [];
            } catch (\Throwable) {
                $supported = [];
            }
            $supported = array_map(static fn (mixed $format): string => strtolower((string) $format), $supported);
            $this->extensions = [...self::BASE, ...array_values(array_intersect(self::OPTIONAL, $supported))];
        }

        return $this->extensions;
    }

    /**
     * The value of a file input's accept attribute, such as ".gif,.jpg,.jpeg,.png".
     */
    public function getAccept(): string
    {
        return implode(',', array_map(static fn (string $extension): string => '.' . $extension, $this->getExtensions()));
    }
}
