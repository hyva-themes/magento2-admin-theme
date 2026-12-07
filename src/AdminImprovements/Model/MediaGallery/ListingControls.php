<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\MediaGalleryUi\Ui\Component\Control;

/**
 * Decides which buttons, columns and image components of Magento's standalone gallery listing the native gallery
 * offers. Anything it does not know keeps the original page.
 */
class ListingControls implements ArgumentInterface
{
    public const PRESS_PARAM = 'hyva_admin_press';
    public const CORE_BUTTONS = [
        'upload_image' => Control\UploadAssets::class,
        'delete_folder' => Control\DeleteFolder::class,
        'create_folder' => Control\CreateFolder::class,
        'delete_massaction' => Control\DeleteAssets::class,
    ];
    private const OVERLAY = 'Magento_Ui/js/grid/columns/overlay';

    /**
     * @param array $originalButtons Listing buttons the native gallery offers as a link to the original page, which
     *        presses the button once the listed UI components are registered: name => ['ready' => [component, ...]].
     * @param array $imageComponents Supported image column components: ['component' => JS component, and optionally
     *        'originalActionField' => an item field that, when not empty, gives the item an action only the original
     *        page offers].
     */
    public function __construct(
        private readonly ButtonProviderFactory $buttonProviders,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $originalButtons = [],
        private readonly array $imageComponents = []
    ) {
    }

    /**
     * The buttons to offer as hand-offs to the original page (name => label), or null when the listing has a button
     * the native gallery cannot offer. Magento shows no button for a provider that returns no data or whose ACL
     * resource is denied, so those need no support.
     */
    public function handOffButtons(array $buttons): ?array
    {
        foreach (self::CORE_BUTTONS as $name => $class) {
            if (($buttons[$name] ?? null) !== $class) {
                $this->diagnostics->record('media-gallery-button-unsupported', ['button' => $name]);
                return null;
            }
        }

        $handOffs = [];
        foreach (array_diff_key($buttons, self::CORE_BUTTONS) as $name => $provider) {
            $data = is_string($provider) ? $this->buttonProviders->create($provider)->getButtonData() : $provider;
            if (!$data || (isset($data['aclResource']) && !$this->authorization->isAllowed($data['aclResource']))) {
                continue;
            }
            $label = is_array($data) ? (string) ($data['label'] ?? '') : '';
            if (!isset($this->originalButtons[$name]) || $label === '') {
                $this->diagnostics->record('media-gallery-button-unsupported', ['button' => (string) $name]);
                return null;
            }
            $handOffs[$name] = $label;
        }

        return $handOffs;
    }

    /**
     * Names of the visible overlay columns, which label an image (such as "Unlicensed"), or null when another column
     * would be visible. The thumbnail column is drawn by the gallery itself.
     *
     * @param array $columns name => ['visible' => mixed, 'component' => string]
     */
    public function overlayColumns(array $columns): ?array
    {
        $overlays = [];
        foreach ($columns as $name => $config) {
            if ($name === 'thumbnail_url' || ($config['visible'] ?? null) === false) {
                continue;
            }
            if (($config['component'] ?? '') !== self::OVERLAY) {
                $this->diagnostics->record('media-gallery-column-unsupported', ['column' => (string) $name]);
                return null;
            }
            $overlays[] = (string) $name;
        }

        return $overlays;
    }

    /**
     * Whether the image column's component is a declared one, and none of the listed items carries an action that
     * only the original page offers.
     */
    public function supportsImages(string $component, array $items): bool
    {
        foreach ($this->imageComponents as $declaration) {
            if (!is_array($declaration) || ($declaration['component'] ?? null) !== $component) {
                continue;
            }
            $field = (string) ($declaration['originalActionField'] ?? '');
            foreach ($field === '' ? [] : $items as $item) {
                if (!empty($item[$field])) {
                    $this->diagnostics->record('media-gallery-item-action-unsupported', ['field' => $field]);
                    return false;
                }
            }
            return true;
        }

        $this->diagnostics->record('media-gallery-image-component-unsupported', ['component' => $component]);
        return false;
    }

    /**
     * The UI components the original page waits for before pressing a hand-off button, or null when the button is
     * not a declared hand-off.
     */
    public function pressReadiness(mixed $name): ?array
    {
        if (!is_string($name) || !preg_match('/\A[a-z0-9_]+\z/', $name) || !isset($this->originalButtons[$name])) {
            return null;
        }
        $ready = $this->originalButtons[$name]['ready'] ?? [];

        return array_values(array_filter((array) $ready, 'is_string'));
    }
}
