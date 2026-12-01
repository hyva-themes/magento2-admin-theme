<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\NativeModules;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Button\SplitButton;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;

class ListingCompanions
{
    private const TOOLBAR = 'page.actions.toolbar';

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization,
        private readonly PreparedHtml $html,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly NativeModules $nativeModules
    ) {
    }

    public function prepare(
        ThemeInterface $theme,
        string $component,
        array $siblings,
        array $toolbar = [],
        string $controllerModule = ''
    ): ?array {
        if (count($siblings) === 1 && !$toolbar) {
            return ['replaced' => [$component], 'before' => [], 'after' => [], 'buttons' => []];
        }

        $xml = '<block name="' . self::TOOLBAR . '" class="Magento\Framework\View\Element\Template">'
            . implode('', $toolbar) . '</block>'
            . '<container name="content">' . implode('', $siblings) . '</container>';
        $update = $this->updates->create(['theme' => $theme]);
        $update->addHandle('hyva_admin_grid_companions_' . hash('sha256', $xml));
        $update->addUpdate($xml);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        $result = ['replaced' => [$component, ...array_keys($toolbar)], 'before' => [], 'after' => [], 'buttons' => []];
        $nativePage = $controllerModule !== '' && $this->nativeModules->contains($controllerModule);
        $region = 'before';
        $children = $layout->getChildNames('content');
        $mismatch = [...array_diff(array_keys($siblings), $children), ...array_diff($children, array_keys($siblings))];
        if ($mismatch) {
            $this->diagnostics->record('grid.companions.structure', ['component' => $component, 'block' => $mismatch[0]]);
            return null;
        }
        foreach ($children as $name) {
            if ($name === $component) {
                $region = 'after';
                continue;
            }

            $block = $layout->getBlock($name);
            if (!$block instanceof AbstractBlock) {
                $this->diagnostics->record('grid.companions.block', ['component' => $component, 'block' => $name]);
                return null;
            }

            $output = trim($layout->renderElement($name));
            if ($nativePage && $block instanceof Template && $this->hasNativeTemplate($block)
                && !$this->usesLegacyScripts($output)
            ) {
                $alias = 'companion.' . $name;
                $result['native'][$name] = $alias;
                $result[$region][] = ['blockAlias' => $alias];
                continue;
            }
            $result['replaced'][] = $name;
            if ($this->isUrlFilterApplier($output, $component)) {
                continue;
            }
            $content = $this->html->normalise($output);
            if ($content === null) {
                $this->diagnostics->record('grid.companions.interactive_markup', [
                    'component' => $component, 'block' => $name, 'class' => $block::class,
                ]);
                return null;
            }
            if ($content['nodes']) {
                $result[$region][] = $content;
            }
        }

        $result['buttons'] = $this->toolbarButtons($layout, $siblings, $component);
        return $result['buttons'] === null ? null : $result;
    }

    private function hasNativeTemplate(Template $block): bool
    {
        $template = (string) $block->getTemplate();
        $module = strstr($template, '::', true) ?: $block->getModuleName();
        return str_ends_with($template, '.phtml') && $this->nativeModules->contains($module);
    }

    private function usesLegacyScripts(string $html): bool
    {
        if (!str_contains($html, '<')) {
            return false;
        }

        $doc = new \DOMDocument();
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        if ($xpath->evaluate('boolean(//*[@data-mage-init or @data-bind] | //comment()['
            . 'starts-with(normalize-space(.), "ko ") or normalize-space(.) = "/ko"])')
        ) {
            return true;
        }

        foreach ($doc->getElementsByTagName('script') as $script) {
            $type = strtolower(trim(explode(';', $script->getAttribute('type'))[0]));
            if (str_starts_with($type, 'text/x-magento-')) {
                return true;
            }
            if (!in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true)) {
                continue;
            }
            $source = $script->getAttribute('src');
            if (preg_match('~(?:^|/)(?:requirejs/require|requirejs-config)(?:\.min)?\.js(?:[?#]|$)~', $source)
                || $this->usesLegacyRuntime($script->textContent)
            ) {
                return true;
            }
        }
        foreach ($xpath->query('//@*[starts-with(name(), "on")]') as $attribute) {
            if ($this->usesLegacyRuntime($attribute->value)) {
                return true;
            }
        }
        return false;
    }

    private function usesLegacyRuntime(string $js): bool
    {
        return (bool) preg_match(
            '/\b(?:require(?:js)?|define)\s*(?:\(|\.config\s*\()|\bjQuery\s*[(.]|\bko\s*\./',
            $js
        );
    }

    private function isUrlFilterApplier(string $html, string $namespace): bool
    {
        if (!str_starts_with($html, '<script') || !preg_match(
            '~\A<script\s+type="text/x-magento-init">\s*([^<]+)\s*</script>\z~D',
            $html,
            $match
        )) {
            return false;
        }
        return json_decode($match[1], true) === [
            '*' => ['Magento_Ui/js/grid/url-filter-applier' => ['listingNamespace' => $namespace]],
        ];
    }

    public function toolbarButtons(LayoutInterface $layout, ?array $siblings = null, string $component = ''): ?array
    {
        $buttons = [];
        foreach ($layout->getChildNames(self::TOOLBAR) as $name) {
            $block = $layout->getBlock($name);
            if ($block instanceof ToolbarButton && ($item = $block->getButtonItem())
                && ($context = $block->getContext()) && ($siblings === null || isset($siblings[$context->getNameInLayout()]))
            ) {
                $button = $context->canRender($item) ? $this->button($item->getData()) : [];
            } elseif ($block instanceof ToolbarButton) {
                $button = null;
            } elseif ($block instanceof Button && in_array($block::class, [Button::class, Button::class . '\\Interceptor'], true)
                && $block->getTemplate() === 'Magento_Backend::widget/button.phtml'
                && !$block->getAfterHtml() && !$block->getDataAttribute() && !$block->getData('onclick_attribute')
                && !$block->getDisabled() && $block->getType() === 'button' && !$block->getStyle()
            ) {
                $button = $this->button([
                    'label' => $block->getLabel(), 'title' => $block->getTitle(), 'class' => $block->getClass(),
                    'onclick' => $block->getOnClick(), 'id' => $block->getId(),
                ]);
            } else {
                $button = $this->renderedLink(trim($layout->renderElement($name)));
            }
            if ($button === null) {
                $this->diagnostics->record('grid.companions.toolbar_action', [
                    'component' => $component, 'block' => $name, 'class' => $block ? $block::class : '',
                ]);
                return null;
            }
            if ($button) {
                $buttons[] = $button;
            }
        }
        return $buttons;
    }

    private function renderedLink(string $html): ?array
    {
        if ($html === '') {
            return [];
        }
        $doc = new \DOMDocument();
        if (!$doc->loadXML('<root>' . $html . '</root>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $root = $doc->documentElement;
        $element = $root->firstChild;
        if ($root->childNodes->length === 1 && $element instanceof \DOMElement && $element->tagName === 'li'
            && !$element->hasAttributes() && $element->childNodes->length === 1
        ) {
            $element = $element->firstChild;
        }
        if ($root->childNodes->length !== 1 || !$element instanceof \DOMElement || $element->tagName !== 'a'
            || $element->childNodes->length !== 1 || !$element->firstChild instanceof \DOMText
            || !in_array($element->getAttribute('target'), ['', '_self', '_blank'], true)
        ) {
            return null;
        }
        foreach ($element->attributes as $attribute) {
            if (!in_array($attribute->name, ['id', 'href', 'class', 'title', 'target', 'rel'], true)) {
                return null;
            }
        }
        $url = $element->getAttribute('href');
        $link = $this->actions->toolbarLink($url);
        if (!$link || trim($element->textContent) === '') {
            return null;
        }
        return $link['resource'] === null || $this->authorization->isAllowed($link['resource']) ? [
            'target' => $element->getAttribute('target'), 'rel' => $element->getAttribute('rel'),
            'label' => $element->textContent, 'url' => $url, 'id' => $element->getAttribute('id'),
            'title' => $element->getAttribute('title'),
            'class' => $element->getAttribute('class'),
            'primary' => in_array('primary', preg_split('/\s+/', $element->getAttribute('class')), true),
        ] : [];
    }

    private function button(array $data): ?array
    {
        $class = $data['class_name'] ?? Button::class;
        $label = $data['label'] ?? null;
        if (!in_array($class, [Button::class, SplitButton::class], true) || !$this->isLabel($label)
            || array_diff(array_keys($data), [
                'id', 'button_key', 'region', 'level', 'sort_order', 'class', 'class_name',
                'name', 'element_name', 'label', 'title', 'onclick', 'on_click', 'options',
                'button_class', 'dropdown_button_aria_label',
            ])
        ) {
            return null;
        }

        $button = ['label' => $label, 'class' => $data['class'] ?? '', 'primary' => in_array('primary', preg_split('/\s+/', $data['class'] ?? ''), true)];
        if ($class === Button::class && !isset($data['options'])) {
            $link = $this->link($data);

            return $link ? $button + $link : $link;
        }
        if (isset($data['onclick']) || isset($data['on_click']) || !is_array($data['options'] ?? null) || !$data['options']) {
            return null;
        }

        $options = [];
        $default = null;
        foreach ($data['options'] as $option) {
            if (!is_array($option) || array_diff(array_keys($option), ['id', 'label', 'onclick', 'on_click', 'title', 'default'])) {
                return null;
            }
            $link = $this->link($option);
            if ($link === null) {
                return null;
            }
            if ($link) {
                $options[] = $link;
                if (!empty($option['default'])) {
                    $default = $link['url'];
                }
            }
        }

        return $options ? $button + [
            'options' => $options, 'defaultUrl' => $default, 'id' => $data['id'] ?? null,
            'toggleLabel' => $data['dropdown_button_aria_label'] ?? $label,
        ] : [];
    }

    private function link(array $data): ?array
    {
        $url = $this->actions->getNavigationUrl(($data['on_click'] ?? '') ?: ($data['onclick'] ?? null));
        $link = $url !== null ? $this->actions->toolbarLink($url) : null;
        if ($link === null || !$this->isLabel($data['label'] ?? null)) {
            return null;
        }

        return $link['resource'] === null || $this->authorization->isAllowed($link['resource']) ? [
            'url' => $url, 'label' => $data['label'], 'id' => $data['id'] ?? null, 'title' => $data['title'] ?? null,
        ] : [];
    }

    private function isLabel(mixed $value): bool
    {
        return is_string($value) || $value instanceof Phrase;
    }
}
