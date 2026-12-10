<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Extra sections of the Media Gallery asset details. Modules add rows to Magento's image details response under
 * their own key (a list of title and value pairs, as the original dialog renders them); a section declared here shows
 * them under its label in every native details dialog.
 */
class MediaAssetSections implements ArgumentInterface
{
    /**
     * @param array $sections key => ['label' => string, 'aclResource' => optional resource the original dialog requires]
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly array $sections = []
    ) {
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function getSections(): array
    {
        $sections = [];
        foreach ($this->sections as $key => $section) {
            $label = (string) ($section['label'] ?? '');
            $resource = $section['aclResource'] ?? null;
            if (!is_string($key) || !preg_match('/\A[a-z0-9_]+\z/', $key) || $label === ''
                || ($resource !== null && !$this->authorization->isAllowed((string) $resource))
            ) {
                continue;
            }
            $sections[] = ['key' => $key, 'label' => $label];
        }

        return $sections;
    }
}
