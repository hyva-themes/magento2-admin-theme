<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;

class DiscoveredForm implements ArgumentInterface
{
    public const OPTIONAL_SLOTS = [
        'hyva.admin.discovered.form.actions',
        'hyva.admin.discovered.form.sidebar',
        'hyva.admin.discovered.form.after',
    ];

    private string $action = '';
    private string $component = '';
    private ?array $prepared = null;
    private ?Page $page = null;

    public function prepare(string $action, string $component, array $prepared): void
    {
        $this->action = $action;
        $this->component = $component;
        $this->prepared = $prepared;
    }

    public function bind(Page $page, string $action): void
    {
        if ($this->prepared === null || $action !== $this->action || $this->page !== null) {
            return;
        }

        $this->page = $page;
        $page->addHandle([
            'hyva_admin_discovered_form',
            'hyva_admin_form_component_' . hash('sha256', $this->component),
            'hyva_admin_native_form_' . $this->component,
        ]);
    }

    public function getReplacedElements(LayoutInterface $layout): array
    {
        return $this->page?->getLayout() === $layout ? [$this->component] : [];
    }

    public function getPrepared(): ?array
    {
        return $this->page === null ? null : $this->prepared;
    }
}
