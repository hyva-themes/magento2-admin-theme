<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\Layout;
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
    private bool $hasSiblings = false;
    private array $layoutHandles = [];

    public function prepare(string $action, string $component, array $prepared, bool $hasSiblings = false, array $layoutHandles = []): void
    {
        $this->action = $action;
        $this->component = $component;
        $this->prepared = $prepared;
        $this->hasSiblings = $hasSiblings;
        $this->layoutHandles = $layoutHandles;
    }

    public function bind(Page $page, string $action): void
    {
        if ($this->prepared === null || $action !== $this->action || $this->page !== null) {
            return;
        }

        $this->page = $page;
        if ($this->hasSiblings) {
            $page->addHandle('hyva_admin_form_in_place');
        }
        $page->addHandle([
            'hyva_admin_discovered_form',
            'hyva_admin_form_component_' . hash('sha256', $this->component),
            'hyva_' . $this->component,
            ...$this->layoutHandles,
        ]);
    }

    public function placeAtOriginalPosition(Layout $layout): bool
    {
        if (!$this->hasSiblings || $this->page?->getLayout() !== $layout) {
            return false;
        }

        $xml = $layout->getNode();
        $content = './/referenceContainer[@name="content"]';
        $source = $xml->xpath($content . '/uiComponent[@name="' . $this->component . '"]')[0] ?? null;
        $renderer = $xml->xpath($content . '/block[@name="hyva.admin.discovered.form"]')[0] ?? null;
        if ($source === null || $renderer === null) {
            return false;
        }

        // Keep the component name and alias as the ordering anchor used by other Magento modules.
        $original = dom_import_simplexml($source);
        $wrapper = $original->ownerDocument->createElement('block');
        foreach ($original->attributes as $attribute) {
            $wrapper->setAttribute($attribute->name, $attribute->value);
        }
        $wrapper->setAttribute('class', ListText::class);
        $original->parentNode->replaceChild($wrapper, $original);
        $wrapper->appendChild(dom_import_simplexml($renderer));
        return true;
    }

    public function getReplacedElements(LayoutInterface $layout): array
    {
        // A discovered PHP form replaces its container, tabs and declared display-only blocks.
        return $this->page?->getLayout() === $layout ? ($this->prepared['replaced'] ?? [$this->component]) : [];
    }

    /**
     * Blocks a discovered PHP form replaces that its controller still reaches by name: kept as inert, hidden blocks.
     *
     * @return string[]
     */
    public function getRetainedElements(LayoutInterface $layout): array
    {
        return $this->page?->getLayout() === $layout ? ($this->prepared['retained'] ?? []) : [];
    }

    public function getPrepared(): ?array
    {
        return $this->page === null ? null : $this->prepared;
    }
}
