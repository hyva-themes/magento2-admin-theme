<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Component;

use Hyva\AdminThemeNext\Framework\View\Element\TolerantUiComponentFactory;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\ComponentVisibilityInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container as UiContainer;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Component\Listing\Columns as ListingColumns;
use Psr\Log\LoggerInterface;

/**
 * Reads Magento UI components and returns a normalised, resolved view of them.
 *
 * Today this owns the pieces of resolution shared between `FormRenderer` and
 * `ListGrid`:
 *
 *   - **Component instantiation.** Both blocks previously called
 *     `UiComponentFactory::create()` themselves, recursively `prepare()`d the
 *     tree, and wrapped the lot in try/catch. This class owns that. Cached
 *     per namespace per request, so a form that contains a listing tab
 *     resolves each component once.
 *   - **Option-source resolution.** Both blocks previously carried near-identical
 *     `resolveOptionsSource()` methods walking the same chain (array → object →
 *     class string → `OptionSourceInterface` / `toOptionArray()`). One walk now.
 *   - **Form / listing resolution.** `resolveForm()` and `resolveListing()`
 *     return `ResolvedForm` / `ResolvedListing` value objects with primary
 *     field resolved (forms use raw config; listings use the data provider —
 *     each type's specific fallback chain).
 */
class ComponentResolver
{
    /** @var array<string, UiComponentInterface|null> */
    private array $componentCache = [];

    /** @var array<string, true> */
    private array $componentInstantiated = [];

    public function __construct(
        private readonly TolerantUiComponentFactory $uiComponentFactory,
        private readonly ObjectManagerInterface $objectManager,
        private readonly DataInterfaceFactory $uiConfigFactory,
        private readonly ButtonProviderFactory $buttonProviderFactory,
        private readonly BackendUrl $backendUrl,
        private readonly Escaper $escaper,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Resolve a form UI component into a `ResolvedForm` value object.
     *
     * Primary-field fallback chain (matches the previous FormRenderer
     * behaviour): explicit `$primaryFieldOverride` → raw merged config's
     * `arguments.data.config.primaryFieldName` → `'id'`.
     *
     * Returns `null` when the namespace is empty or the underlying component
     * cannot be created.
     */
    public function resolveForm(string $namespace, ?string $primaryFieldOverride = null): ?ResolvedForm
    {
        $component = $this->resolveUiComponent($namespace);
        if ($component === null) {
            return null;
        }

        $primaryField = $this->resolveFormPrimaryField($namespace, $primaryFieldOverride);
        $htmlContentStubs = $this->resolveFormHtmlContentStubs($namespace);
        $fieldsets = $this->resolveFormFieldsets($component, $namespace);
        $allSections = $this->buildAllSections($namespace, $fieldsets, $htmlContentStubs);
        $tabs = $this->buildTabs($allSections);
        $toolbarButtons = $this->resolveFormToolbarButtons($component);

        // The `<layout>` block lives as a top-level data item on the component
        // (see `module-ui/view/base/ui_component/etc/definition.map.xml`),
        // not inside `config`.
        $layout = $component->getData('layout');
        $isTabsLayout = is_array($layout) && (string) ($layout['type'] ?? '') === 'tabs';

        // The `label` typically lives under the root `<argument name="data">`
        // array alongside `js_config`, but some components (e.g. `customer_form`)
        // declare it inside `config` instead — fall back so both shapes work.
        $componentLabel = (string) ($component->getData('label') ?? '');
        if ($componentLabel === '') {
            $config = $component->getData('config') ?? [];
            $componentLabel = (string) (is_array($config) ? ($config['label'] ?? '') : '');
        }

        return new ResolvedForm(
            $namespace,
            $primaryField,
            $component,
            $htmlContentStubs,
            $isTabsLayout,
            $componentLabel,
            $fieldsets,
            $allSections,
            $tabs,
            $toolbarButtons
        );
    }

    /**
     * Resolve the form's toolbar buttons from its `<settings><buttons>` block.
     *
     * Walks the same shapes the previous FormRenderer adapter handled:
     *
     *   1. `'<button name>' => '<ButtonProviderInterface FQCN>'` (the most
     *      common shape — Save, Reset, Delete, Reset Password, ...).
     *   2. `'<bucket>' => ['<sub key>' => '<ButtonProviderInterface FQCN>',
     *      ...]` (split-button buckets — CMS Page/Block save group).
     *   3. Inline buttons with `<url>`, `<class>`, `<label>` declared
     *      directly under the bucket (catalog rule's `back` button) — no
     *      provider FQCN; the data already looks like a normalised provider
     *      response.
     *
     * Returns plain URLs without any `back=<route>` query parameter applied —
     * the request-aware substitution stays on `FormRenderer::getToolbarButtons()`.
     *
     * @return list<array{name: string, label: string, class: string, sort_order: int, url: string, on_click: string, options: list<array<string, mixed>>, data_attribute: array<string, mixed>}>
     */
    private function resolveFormToolbarButtons(UiComponentInterface $component): array
    {
        $raw = $component->getData('buttons') ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $buttons = [];
        foreach ($raw as $name => $buttonData) {
            if (is_string($buttonData)) {
                $resolved = $this->resolveButtonProvider($buttonData);
                if ($resolved === []) {
                    continue;
                }
                $buttons[] = $this->normalizeFormButton(is_string($name) ? $name : '', $resolved);
                continue;
            }
            if (is_array($buttonData)) {
                $hadProviderClass = false;
                foreach ($buttonData as $subKey => $subValue) {
                    if (is_string($subValue) && str_contains($subValue, '\\')) {
                        $hadProviderClass = true;
                        $resolved = $this->resolveButtonProvider($subValue);
                        if ($resolved !== []) {
                            $buttons[] = $this->normalizeFormButton(is_string($subKey) ? $subKey : '', $resolved);
                        }
                    }
                }
                // Inline button definitions (e.g. catalog_rule_form's `back`
                // button — declared as `<url>`/`<class>`/`<label>` rather than
                // a `ButtonProviderInterface` FQCN). The button data already
                // looks like a normalised provider response; pass it straight
                // to `normalizeFormButton()` when the entry has a label.
                if (!$hadProviderClass && (string) ($buttonData['label'] ?? '') !== '') {
                    $buttons[] = $this->normalizeFormButton(
                        is_string($name) ? $name : '',
                        $buttonData
                    );
                }
            }
        }

        usort($buttons, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
        return array_values($buttons);
    }

    /**
     * Normalise a form-toolbar button data array.
     *
     * Buttons may express their target in multiple shapes, depending on
     * whether the provider relied on the legacy jQuery "button" widget:
     *   - on_click: "location.href = '...';"
     *   - on_click: "deleteConfirm('msg', 'url'[, {...}])"
     *   - data_attribute: ['url' => '...']  (widget reads this as confirmSetLocation)
     *   - inline `<url path="*\/*\/"/>` — catalog_rule_form's `back` button
     *
     * We normalise these into a single url string so the template can render
     * a predictable link/submit/delete-confirm UI. `data_attribute` is carried
     * through verbatim so `FormRenderer::resolveButtonBackParam()` can derive
     * the request-aware `back` value for the post-save redirect.
     *
     * @param  array<string, mixed> $buttonData
     * @return array{name: string, label: string, class: string, sort_order: int, url: string, on_click: string, options: list<array<string, mixed>>, data_attribute: array<string, mixed>}
     */
    private function normalizeFormButton(string $name, array $buttonData): array
    {
        $url = '';
        if (!empty($buttonData['on_click']) && is_string($buttonData['on_click'])) {
            if (preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/', $buttonData['on_click'], $m)) {
                $url = $m[1];
            }
            if (preg_match('/deleteConfirm\([^,]+,\s*[\'"]([^\'"]+)[\'"]\)/', $buttonData['on_click'], $m)) {
                $url = $m[1];
            }
        }
        if ($url === '' && isset($buttonData['data_attribute']['url'])) {
            $url = (string) $buttonData['data_attribute']['url'];
        }
        // Inline button definitions (e.g. catalog_rule_form's back button)
        // declare their target as `<url path="*\/*\/"/>` rather than via a
        // location.href on_click. Resolve the path through the backend URL
        // builder so the rendered link points at the right admin route.
        if ($url === '' && !empty($buttonData['url'])) {
            $rawUrl = $buttonData['url'];
            $path = is_string($rawUrl) ? $rawUrl : (string) ($rawUrl['path'] ?? '');
            if ($path !== '') {
                $url = $this->backendUrl->getUrl($path);
            }
        }

        $rawOptions = (array) ($buttonData['options'] ?? []);
        $options = [];
        foreach ($rawOptions as $option) {
            if (is_array($option)) {
                $options[] = $option;
            }
        }

        return [
            'name'           => $name,
            'label'          => (string) ($buttonData['label'] ?? ''),
            'class'          => (string) ($buttonData['class'] ?? ''),
            'sort_order'     => (int) ($buttonData['sort_order'] ?? 0),
            'url'            => $url,
            'on_click'       => (string) ($buttonData['on_click'] ?? ''),
            'options'        => $options,
            'data_attribute' => (array) ($buttonData['data_attribute'] ?? []),
        ];
    }

    /**
     * Build the fully-assembled section list (fieldsets + htmlContent stubs
     * walked in declared XML order, sorted with the "sortOrder primary,
     * declared position tie-break" rule established by the forms-audit slice).
     *
     * Content blocks are layout-arg-driven and request-aware (rendered via
     * `TabOverrideRenderer`), so they are appended downstream by the block
     * adapter — not here.
     *
     * @param  list<array<string, mixed>> $fieldsets
     * @param  list<array<string, mixed>> $htmlContentStubs
     * @return list<array<string, mixed>>
     */
    private function buildAllSections(string $namespace, array $fieldsets, array $htmlContentStubs): array
    {
        $fieldsetsByName = [];
        foreach ($fieldsets as $fieldset) {
            $hasFields = (bool) ($fieldset['has_fields'] ?? false);
            $hasPrimitives = (bool) ($fieldset['has_primitives'] ?? false);
            $type = ($hasFields || $hasPrimitives) ? 'fieldset' : 'listing_stub';
            $fieldset['type'] = $type;
            $fieldsetsByName[$fieldset['name']] = $fieldset;
        }

        $stubsByName = [];
        foreach ($htmlContentStubs as $stub) {
            $stubsByName[$stub['name']] = $stub;
        }

        // Iterate the raw UI config children in their declared order so each
        // section lands in the position the XML author intended.
        $raw = $namespace !== '' ? $this->loadRawComponentData($namespace) : [];
        $root = $raw[$namespace] ?? reset($raw) ?: [];
        $rawChildren = is_array($root['children'] ?? null) ? $root['children'] : [];

        $ordered = [];
        $seen = [];
        $index = 0;
        foreach (array_keys($rawChildren) as $childName) {
            $section = $fieldsetsByName[$childName] ?? $stubsByName[$childName] ?? null;
            if ($section === null) {
                continue;
            }
            $section['_declaredIndex'] = $index++;
            $ordered[] = $section;
            $seen[$childName] = true;
        }

        // Fieldsets/stubs that weren't declared at the root (e.g. nested
        // groups flattened onto the top level by `collectFieldsets()`) still
        // need to appear — tack them on at the end in their current order.
        foreach ($fieldsetsByName as $name => $section) {
            if (!isset($seen[$name])) {
                $section['_declaredIndex'] = $index++;
                $ordered[] = $section;
            }
        }
        foreach ($stubsByName as $name => $section) {
            if (!isset($seen[$name])) {
                $section['_declaredIndex'] = $index++;
                $ordered[] = $section;
            }
        }

        // Sort: sortOrder first (legacy admin's explicit ordering signal),
        // then declared XML position as tie-break. Forms that declare no
        // sortOrder (e.g. customer_form's tabs all default to 0) end up
        // ordered by their XML declaration as before.
        usort(
            $ordered,
            static function (array $a, array $b): int {
                $orderCmp = ((int) ($a['sortOrder'] ?? 0)) <=> ((int) ($b['sortOrder'] ?? 0));
                if ($orderCmp !== 0) {
                    return $orderCmp;
                }
                return ($a['_declaredIndex'] ?? 0) <=> ($b['_declaredIndex'] ?? 0);
            }
        );

        foreach ($ordered as &$section) {
            unset($section['_declaredIndex']);
        }
        return $ordered;
    }

    /**
     * Derive the tab-eligible subset of an assembled section list.
     *
     * Mirrors the shape `FormRenderer::getTabs()` previously returned: each
     * tab carries a stable id, label fallback, type, and the underlying
     * section. Sections without a `name` or with `visible === false` are
     * skipped. The block adapter re-derives tabs from the override-applied
     * section list (so override-driven label / visibility changes win), but
     * unit tests can assert against this property directly.
     *
     * @param  list<array<string, mixed>> $sections
     * @return list<array{id: string, name: string, label: string, type: string, section: array<string, mixed>}>
     */
    private function buildTabs(array $sections): array
    {
        $tabs = [];
        foreach ($sections as $section) {
            $name = (string) ($section['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if (($section['visible'] ?? true) === false) {
                continue;
            }

            $label = (string) ($section['label'] ?? '');
            if ($label === '') {
                $label = ucwords(str_replace(['_', '-'], ' ', $name));
            }

            $tabs[] = [
                'id'      => 'hyva-form-tab-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $name),
                'name'    => $name,
                'label'   => $label,
                'type'    => (string) ($section['type'] ?? 'fieldset'),
                'section' => $section,
            ];
        }
        return $tabs;
    }

    /**
     * Walk the form UI component, returning the structural fieldset tree
     * (including primitives) sorted by `sortOrder`. Primitives carry raw
     * provider tokens in their `imports` / `request_params` entries —
     * `FormRenderer` runs a substitution pass against the live form data
     * after consuming the resolved structure (the resolver is request-agnostic
     * by contract; form-data substitution lives on the block).
     *
     * @return list<array<string, mixed>>
     */
    private function resolveFormFieldsets(UiComponentInterface $component, string $namespace): array
    {
        try {
            $rawTop = $namespace !== '' ? $this->loadRawComponentData($namespace) : [];
            $rawRoot = $rawTop[$namespace] ?? (reset($rawTop) ?: []);
            $rawParentChildren = is_array($rawRoot['children'] ?? null) ? $rawRoot['children'] : [];
            return $this->sortFieldsetsByOrder($this->collectFieldsets($component, $rawParentChildren));
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva form fieldset extraction failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
            return [];
        }
    }

    /**
     * Recursively collect fieldsets, flattening nested groups.
     *
     * Top-level fieldsets without direct `Field` children are retained as
     * "stub" entries when `has_fields` is false, so consumers that render
     * tabs (e.g. customer_form) can still surface them as listing tabs.
     * Traditional non-tabs rendering filters them out via `has_fields`.
     *
     * @param array<string, mixed> $rawParentChildren merged raw config keyed
     *        by child name; threaded through so the primitive-type
     *        discriminator can read raw `componentType` / `attributes`.
     * @return list<array<string, mixed>>
     */
    private function collectFieldsets(UiComponentInterface $component, array $rawParentChildren): array
    {
        $fieldsets = [];
        $rootName = (string) $component->getName();

        foreach ($component->getChildComponents() as $child) {
            if (!$child instanceof Fieldset) {
                continue;
            }

            // Honour ComponentVisibilityInterface (e.g. AddressFieldset hides
            // the Addresses tab when editing a not-yet-created customer).
            if ($child instanceof ComponentVisibilityInterface && !$child->isComponentVisible()) {
                continue;
            }

            $config = $child->getData('config') ?? [];
            $rawChild = $rawParentChildren[$child->getName()] ?? [];
            $rawFieldsetChildren = is_array($rawChild['children'] ?? null) ? $rawChild['children'] : [];

            $rawLabel = trim((string) ($config['label'] ?? ''));
            if ($rawLabel === '') {
                // Humanise the fieldset code so an EAV-injected group whose
                // label didn't survive the metadata merge (e.g. `product-details`
                // on the product form, where the label arrives via
                // `Eav::modifyMeta` but is dropped by the time our resolver
                // sees the merged config) still renders with a sensible
                // human-readable section title rather than blank or the
                // top-bar "New" the page-title block falls back to.
                $rawLabel = ucwords((string) preg_replace('/[_-]+/', ' ', (string) $child->getName()));
            }

            $fieldset = [
                'name'           => $child->getName(),
                'label'          => $rawLabel,
                'sortOrder'      => (int) ($config['sortOrder'] ?? 0),
                'collapsible'    => (bool) ($config['collapsible'] ?? false),
                'opened'         => (bool) ($config['opened'] ?? true),
                'visible'        => (bool) ($config['visible'] ?? true),
                'has_fields'     => false,
                'has_primitives' => false,
                'listings'       => $this->extractListingStubs($child),
                'fields'         => [],
                'children'       => [],
            ];

            $nestedFieldsets = [];
            foreach ($child->getChildComponents() as $fieldsetChild) {
                if ($fieldsetChild instanceof Field) {
                    $fieldConfig = $this->extractFieldConfig($fieldsetChild);
                    if ($fieldConfig !== null) {
                        $fieldset['fields'][] = $fieldConfig;
                        $fieldset['children'][] = ['type' => 'field', 'config' => $fieldConfig];
                    }
                    continue;
                }

                if ($fieldsetChild instanceof Fieldset) {
                    // Nested fieldset inside another fieldset (e.g. the
                    // product form's `related` group wraps three sibling
                    // fieldsets — related, upsell, crosssell). The nested
                    // fieldset is itself a section: process it AND any
                    // descendant fieldsets it contains. Without this,
                    // `collectFieldsets($fieldsetChild, ...)` walks the
                    // GRANDCHILDREN looking for further-nested Fieldsets
                    // and silently drops the inner ones.
                    foreach ($this->processNestedFieldset($fieldsetChild, $rawFieldsetChildren) as $nestedFieldset) {
                        $nestedFieldsets[] = $nestedFieldset;
                    }
                    continue;
                }

                // EAV `customAttributes` injection (product form, etc.): the
                // EAV modifier wraps each attribute in a `container_<code>`
                // Container whose sole purpose is layout glue. The Field that
                // carries the actual `formElement` (derived from the
                // attribute's `frontend_input`) lives one level deeper.
                // Unwrap these so the attribute surfaces as a normal field on
                // the parent fieldset — every downstream consumer
                // (FormRenderer's `getFormValidationRules`, template walks,
                // field-state collector) then handles it uniformly.
                if ($this->isAttributeContainer($fieldsetChild)) {
                    $unwrapped = $this->unwrapAttributeContainer($fieldsetChild);
                    foreach ($unwrapped as $entry) {
                        $fieldset['fields'][] = $entry;
                        $fieldset['children'][] = ['type' => 'field', 'config' => $entry];
                    }
                    if ($unwrapped !== []) {
                        continue;
                    }
                }

                $rawForGrandchild = $rawFieldsetChildren[$fieldsetChild->getName()] ?? [];
                $primitive = $this->extractPrimitiveEntry($fieldsetChild, $rawForGrandchild);
                if ($primitive !== null) {
                    $fieldset['children'][] = $primitive;
                    $fieldset['has_primitives'] = true;
                }
            }

            usort($fieldset['fields'], fn ($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);

            // Product form's Websites tab — vendor's
            // `Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Websites`
            // emits one checkbox per website (dataScope `website_ids.<id>`) plus
            // an unselected-website `copy_to_stores.<id>` dynamicRows that only
            // works inside the legacy KO admin. Collapse all of them into a
            // single multiselect (`website_ids[]`) carrying the website list as
            // options. The save controller accepts both indexed and
            // associative shapes via `filterWebsiteIds(array_filter(...))`, so
            // posting `product[website_ids][]=<id>` is on-spec.
            $this->promoteWebsitesMultiselect($fieldset);

            $fieldset['has_fields'] = $fieldset['fields'] !== [];

            // A top-level fieldset that has no own fields, no own primitives,
            // and only nested fieldsets is a grouping wrapper — never a
            // renderable section itself. Vendor's `Magento\Catalog\Ui\
            // DataProvider\Product\Form\Modifier\Related` is the canonical
            // example: it injects a `related` parent group whose only
            // children are three sibling fieldsets (related, upsell,
            // crosssell). Keeping the parent in the section list causes a
            // name collision with its `related` child, drops the child's
            // primitive payload, and renders an empty card. Skip the
            // wrapper here so the nested fieldsets surface as the
            // independent sections the catalog manager expects.
            $isPureWrapper = $fieldset['fields'] === []
                && $fieldset['has_primitives'] === false
                && $nestedFieldsets !== [];
            if (!$isPureWrapper) {
                $fieldsets[] = $fieldset;
            }

            if ($nestedFieldsets !== []) {
                foreach ($this->sortFieldsetsByOrder($nestedFieldsets) as $nestedFieldset) {
                    $fieldsets[] = $nestedFieldset;
                }
            }
        }

        return $fieldsets;
    }

    /**
     * Process a single nested Fieldset and return it (with its fields and
     * primitive children) plus any further-nested Fieldset descendants in
     * declared sort order. This is the recursion target for fieldsets
     * nested inside other fieldsets — `collectFieldsets()` walks
     * `getChildComponents()` looking for top-level Fieldsets, so calling
     * `collectFieldsets($innerFieldset, ...)` would silently drop the
     * inner fieldset itself and only return its grandchild fieldsets.
     *
     * Mirrors the per-fieldset assembly logic in `collectFieldsets()`. The
     * shape returned matches what consumers (buildAllSections, edit.phtml)
     * already expect.
     *
     * Use case: the vendor `Catalog\…\Modifier\Related` injects three
     * sibling Fieldsets (related, upsell, crosssell) inside a parent
     * `related` Fieldset group on `product_form`. Without this helper they
     * never surface as renderable sections.
     *
     * @param  array<string, mixed> $rawParentChildren merged raw config
     *         children of the inner fieldset's parent (threaded for primitive
     *         discrimination).
     * @return list<array<string, mixed>>
     */
    private function processNestedFieldset(Fieldset $child, array $rawParentChildren): array
    {
        // Honour ComponentVisibilityInterface (same gate as the top-level
        // loop in collectFieldsets()).
        if ($child instanceof ComponentVisibilityInterface && !$child->isComponentVisible()) {
            return [];
        }

        $config = $child->getData('config') ?? [];
        $rawChild = $rawParentChildren[$child->getName()] ?? [];
        $rawFieldsetChildren = is_array($rawChild['children'] ?? null) ? $rawChild['children'] : [];


        $rawLabel = trim((string) ($config['label'] ?? ''));
        if ($rawLabel === '') {
            $rawLabel = ucwords((string) preg_replace('/[_-]+/', ' ', (string) $child->getName()));
        }

        $fieldset = [
            'name'           => $child->getName(),
            'label'          => $rawLabel,
            'sortOrder'      => (int) ($config['sortOrder'] ?? 0),
            'collapsible'    => (bool) ($config['collapsible'] ?? false),
            'opened'         => (bool) ($config['opened'] ?? true),
            'visible'        => (bool) ($config['visible'] ?? true),
            'has_fields'     => false,
            'has_primitives' => false,
            'listings'       => $this->extractListingStubs($child),
            'fields'         => [],
            'children'       => [],
        ];

        $nestedFieldsets = [];
        foreach ($child->getChildComponents() as $fieldsetChild) {
            if ($fieldsetChild instanceof Field) {
                $fieldConfig = $this->extractFieldConfig($fieldsetChild);
                if ($fieldConfig !== null) {
                    $fieldset['fields'][] = $fieldConfig;
                    $fieldset['children'][] = ['type' => 'field', 'config' => $fieldConfig];
                }
                continue;
            }

            if ($fieldsetChild instanceof Fieldset) {
                foreach ($this->processNestedFieldset($fieldsetChild, $rawFieldsetChildren) as $deeperNested) {
                    $nestedFieldsets[] = $deeperNested;
                }
                continue;
            }

            if ($this->isAttributeContainer($fieldsetChild)) {
                $unwrapped = $this->unwrapAttributeContainer($fieldsetChild);
                foreach ($unwrapped as $entry) {
                    $fieldset['fields'][] = $entry;
                    $fieldset['children'][] = ['type' => 'field', 'config' => $entry];
                }
                if ($unwrapped !== []) {
                    continue;
                }
            }

            $rawForGrandchild = $rawFieldsetChildren[$fieldsetChild->getName()] ?? [];
            $primitive = $this->extractPrimitiveEntry($fieldsetChild, $rawForGrandchild);
            if ($primitive !== null) {
                $fieldset['children'][] = $primitive;
                $fieldset['has_primitives'] = true;
            }
        }

        usort($fieldset['fields'], fn ($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);
        $fieldset['has_fields'] = $fieldset['fields'] !== [];

        $out = [$fieldset];
        if ($nestedFieldsets !== []) {
            foreach ($this->sortFieldsetsByOrder($nestedFieldsets) as $deeperNested) {
                $out[] = $deeperNested;
            }
        }
        return $out;
    }

    /**
     * Decide whether a fieldset child is an EAV `customAttributes` wrapper
     * Container — i.e. one of the per-attribute `container_<code>` shells the
     * EAV/Eav modifier emits (product form) or any equivalent wrapper that
     * only exists to host one or more Field grandchildren.
     *
     * The match is structural rather than name-based so that any EAV-aware
     * form using the same "container wrapping a field" pattern (customer
     * address fieldsets, customer form on stock Magento, custom modules)
     * benefits without per-form opt-in. Specifically: the child must be a
     * `Magento\Ui\Component\Container` (not a Fieldset / not a Field) and at
     * least one of its grandchildren must be a `Field`.
     */
    private function isAttributeContainer(UiComponentInterface $child): bool
    {
        if (!$child instanceof UiContainer) {
            return false;
        }
        // Fieldsets extend Container — guard against accidentally treating a
        // nested fieldset (already handled above) as a wrapper.
        if ($child instanceof Fieldset) {
            return false;
        }
        foreach ($child->getChildComponents() as $grandChild) {
            if ($grandChild instanceof Field) {
                return true;
            }
        }
        return false;
    }

    /**
     * Unwrap an EAV `container_<code>` shell into its inner Field entries.
     *
     * Returns the resolved field configs for each Field grandchild. Non-Field
     * grandchildren (rare — e.g. an `advanced_pricing_button` sibling sitting
     * next to the price input on the product form) emit a stub field entry
     * with `formElement: 'stub'` so the parent fieldset's `children` order
     * stays intact and the form keeps rendering instead of throwing.
     *
     * The `frontend_input -> formElement` mapping is already applied upstream
     * by Magento's `Magento\Ui\DataProvider\Mapper\FormElement` (di.xml
     * argument list — `text -> input`, `boolean -> checkbox`, `datetime ->
     * date`, etc.). The resolver respects whatever `formElement` the field
     * carries; if a field lands with an unmapped `formElement` (e.g. `image`,
     * `gallery`, `swatch_visual`) it still emits a field entry — the
     * downstream template-map decides how to render or stub.
     *
     * @return list<array<string, mixed>>
     */
    private function unwrapAttributeContainer(UiComponentInterface $container): array
    {
        // First pass: build a code => fieldConfig map for Field grandchildren
        // and a list of stub entries for non-Field grandchildren. We can't
        // emit the primary entry immediately because we need to detect a
        // `use_config_<X>` sibling (the "Use Config Settings" companion
        // checkbox vendor emits next to its main field — see Magento's
        // GiftMessage / Tax modifier for the canonical shape) and fold it
        // into the primary field's metadata so the template can render the
        // composite "Use Config Settings" switcher pattern as a single row.
        $fields = [];
        $stubs = [];
        foreach ($container->getChildComponents() as $grandChild) {
            if ($grandChild instanceof Field) {
                $fieldConfig = $this->extractFieldConfig($grandChild);
                if ($fieldConfig !== null) {
                    $fields[(string) $fieldConfig['code']] = $fieldConfig;
                }
                continue;
            }
            // Non-Field grandchild (e.g. a sibling button container). Emit a
            // stub so unknown attribute shapes degrade gracefully — the form
            // keeps loading, the stub surfaces in the field state map, and
            // the template-map renders it as a no-op.
            $name = (string) $grandChild->getName();
            if ($name === '') {
                continue;
            }
            $grandChildConfig = $grandChild->getData('config') ?? [];
            $stubs[] = [
                'code'        => $name,
                'label'       => (string) ($grandChildConfig['label'] ?? ''),
                'formElement' => 'stub',
                'dataType'    => (string) ($grandChildConfig['dataType'] ?? 'text'),
                'required'    => false,
                'visible'     => (bool) ($grandChildConfig['visible'] ?? true),
                'disabled'    => (bool) ($grandChildConfig['disabled'] ?? false),
                'sortOrder'   => (int) ($grandChildConfig['sortOrder'] ?? 0),
                'options'     => [],
                'validation'  => (array) ($grandChildConfig['validation'] ?? []),
                'rows'        => 4,
                'default'     => $grandChildConfig['default'] ?? null,
                'notice'      => (string) ($grandChildConfig['notice'] ?? ''),
                'tooltip'     => $grandChildConfig['tooltip'] ?? null,
                'placeholder' => '',
                'source'      => (string) ($grandChildConfig['source'] ?? $name),
                'dataScope'   => (string) ($grandChildConfig['dataScope'] ?? $name),
            ];
        }

        // Second pass: pair each `use_config_<X>` companion with its primary
        // `<X>` sibling. Both must live in the same attribute container — the
        // EAV modifier that emits the pattern (e.g.
        // `Magento\GiftMessage\Ui\DataProvider\Product\Modifier\GiftMessage`)
        // always nests them as siblings of the same `container_<X>` group.
        $out = [];
        $consumedCodes = [];
        foreach ($fields as $code => $fieldConfig) {
            if (isset($consumedCodes[$code])) {
                continue;
            }
            $companionCode = 'use_config_' . $code;
            if (isset($fields[$companionCode])) {
                $companion = $fields[$companionCode];
                // Attach companion metadata to the primary field. Keep the
                // companion as its own form-state entry (so its checkbox
                // POSTs as `product[use_config_<X>]`) but skip rendering it
                // as a top-level row — the primary field's template renders
                // it inline.
                $fieldConfig['use_config_companion'] = [
                    'code'      => (string) $companion['code'],
                    'label'     => (string) ($companion['label'] !== '' ? $companion['label'] : __('Use Config Settings')),
                    'dataScope' => (string) ($companion['dataScope'] ?? $companion['code']),
                    'default'   => $companion['default'] ?? null,
                ];
                // Emit a state-only companion sibling so
                // FormRenderer::getFormInitialState() hydrates its checkbox
                // state under `formState[use_config_<X>]`. The companion has
                // no field-template render path (formElement=state) —
                // resolveFieldTemplate() falls through to the unsupported
                // silent-degrade comment, leaving the inline render emitted
                // by the primary field's `renderUseConfigCompanion()` call
                // as the only DOM emitter for the toggle. This avoids
                // duplicate `product[use_config_<X>]` POST keys.
                $companion['use_config_companion_of'] = (string) $code;
                $companion['formElement'] = 'state';
                $companion['visible'] = false;
                $consumedCodes[$companionCode] = true;
                $out[] = $fieldConfig;
                $out[] = $companion;
                continue;
            }
            $out[] = $fieldConfig;
        }
        foreach ($stubs as $stub) {
            $out[] = $stub;
        }
        return $out;
    }

    /**
     * Collapse the per-website checkbox set the catalog product form's
     * Websites modifier emits into a single multiselect (`website_ids[]`) that
     * lists all websites with the product's current assignments pre-selected.
     *
     * Vendor's `Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\Websites`
     * builds the `websites` fieldset by emitting one Checkbox per website with
     * `dataScope = 'website_ids.<id>'`, plus an unselected-website
     * `copy_to_stores.<id>` `dynamicRows` whose hide/show is driven by KO
     * `imports.visible='${ns}.websites.<id>:checked'`. Neither pattern carries
     * over cleanly to the Hyvä template pipeline:
     *
     *   - Field codes are bare website IDs (`'1'`, `'2'`, …) so the per-field
     *     state collides with the namespace and POSTs as `product[website_ids][<id>]=<id|0>`.
     *   - The `copy_to_stores` dynamicRows depends on KO bindings and a
     *     mocked vendor select component we have no Hyvä equivalent for.
     *
     * The legacy save controller's `filterWebsiteIds()` accepts both
     * `product[website_ids][]` (indexed) and `product[website_ids][<id>]=<id>`
     * (associative) shapes — vendor calls `array_filter` regardless. Posting
     * the multiselect's `[]` shape is on-spec and bypasses the legacy KO
     * widget altogether.
     *
     * Detection is structural: a fieldset whose Field children all carry
     * `dataScope` matching `website_ids.<digits>`. This matches vendor's
     * Websites modifier output without name-hardcoding the fieldset.
     *
     * @param array<string, mixed> $fieldset
     */
    private function promoteWebsitesMultiselect(array &$fieldset): void
    {
        if ($fieldset['fields'] === []) {
            return;
        }

        $websiteFields = [];
        foreach ($fieldset['fields'] as $field) {
            $dataScope = (string) ($field['dataScope'] ?? '');
            if (!preg_match('/^website_ids\.(\d+)$/', $dataScope, $m)) {
                return;
            }
            $websiteFields[] = ['id' => $m[1], 'field' => $field];
        }
        if ($websiteFields === []) {
            return;
        }

        // Build options from the per-website children — vendor sets each
        // checkbox's `description` config to the website name (vendor:
        // `'description' => __($website['name'])` in the Websites modifier).
        // The `label` config is `'Websites'` on the first row and `' '` on
        // subsequent rows, so it cannot be used as the per-option label.
        $options = [];
        foreach ($websiteFields as $entry) {
            $field = $entry['field'];
            $name = trim((string) ($field['description'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($field['label'] ?? ''));
            }
            if ($name === '' || $name === 'Websites') {
                $name = (string) $entry['id'];
            }
            $options[] = [
                'value' => (string) $entry['id'],
                'label' => $name,
            ];
        }

        $sortOrder = (int) ($websiteFields[0]['field']['sortOrder'] ?? 0);

        $synthesised = [
            'code'        => 'website_ids',
            'label'       => (string) __('Websites'),
            'formElement' => 'multiselect',
            'dataType'    => 'number',
            'required'    => false,
            'visible'     => true,
            'disabled'    => false,
            'sortOrder'   => $sortOrder,
            'options'     => $options,
            'validation'  => [],
            'rows'        => 4,
            'size'        => 0,
            'default'     => null,
            'notice'      => '',
            'tooltip'     => null,
            'placeholder' => '',
            'source'      => 'product',
            'dataScope'   => 'website_ids',
        ];

        $fieldset['fields'] = [$synthesised];

        // Replace the per-website field children and drop any
        // `copy_to_stores.*` dynamicRows the modifier emitted for unselected
        // websites — these stay legacy-only.
        $newChildren = [['type' => 'field', 'config' => $synthesised]];
        foreach ($fieldset['children'] as $child) {
            if (($child['type'] ?? '') === 'field') {
                continue;
            }
            $name = (string) ($child['name'] ?? $child['config']['code'] ?? '');
            if (str_starts_with($name, 'copy_to_stores')) {
                continue;
            }
            $newChildren[] = $child;
        }
        $fieldset['children'] = $newChildren;
        $fieldset['has_primitives'] = false;
        foreach ($newChildren as $child) {
            if (($child['type'] ?? '') !== 'field') {
                $fieldset['has_primitives'] = true;
                break;
            }
        }
    }

    /**
     * Collect metadata for `insertListing` descendants of a fieldset so the
     * template can inform users which legacy MUI grid powers a stub tab.
     *
     * @return list<array{namespace: string, url: string}>
     */
    private function extractListingStubs(UiComponentInterface $component): array
    {
        $listings = [];
        foreach ($component->getChildComponents() as $child) {
            $config = $child->getData('config') ?? [];
            $componentType = (string) ($child->getData('componentType') ?? ($config['componentType'] ?? ''));
            $namespace = '';

            $childName = (string) $child->getName();
            if ($componentType === 'insertListing') {
                $namespace = (string) ($config['ns'] ?? $config['dataScope'] ?? $childName);
            } elseif (stripos($childName, 'listing') !== false && isset($config['ns'])) {
                $namespace = (string) $config['ns'];
            }

            if ($namespace !== '') {
                $listings[] = [
                    'namespace' => $namespace,
                    'url'       => $this->backendUrl->getUrl('mui/index/render', ['namespace' => $namespace]),
                ];
                continue;
            }

            // Recurse so nested containers (customer_default_billing_address_wrapper, etc.)
            // don't hide their insertListing descendants from the template.
            if ($child->getChildComponents() !== []) {
                foreach ($this->extractListingStubs($child) as $listing) {
                    $listings[] = $listing;
                }
            }
        }

        return $listings;
    }

    /**
     * Sort fieldsets by sort order while preserving insertion order ties.
     *
     * @param  list<array<string, mixed>> $fieldsets
     * @return list<array<string, mixed>>
     */
    private function sortFieldsetsByOrder(array $fieldsets): array
    {
        $indexed = [];
        foreach ($fieldsets as $index => $fieldset) {
            $indexed[] = ['index' => $index, 'fieldset' => $fieldset];
        }

        usort(
            $indexed,
            static function (array $a, array $b): int {
                $sortDiff = ((int) ($a['fieldset']['sortOrder'] ?? 0)) <=> ((int) ($b['fieldset']['sortOrder'] ?? 0));
                return $sortDiff !== 0 ? $sortDiff : ($a['index'] <=> $b['index']);
            }
        );

        return array_values(array_map(static fn (array $item): array => $item['fieldset'], $indexed));
    }

    /**
     * Extract field configuration from a UI component field.
     *
     * @return array<string, mixed>|null
     */
    private function extractFieldConfig(UiComponentInterface $field): ?array
    {
        $config = $field->getData('config') ?? [];

        $formElement = (string) ($config['formElement'] ?? 'input');
        $dataType = (string) ($config['dataType'] ?? 'text');

        // Promote chip-enabled selects to a multiselect form element. Vendor
        // ships `formElement=select` with `chipsEnabled=true` on the product
        // form's `category_ids` and a few similar chip-pickers (the UI is
        // logically a multiselect even though the underlying form-element
        // tag says select). Treating these as multiselect lets the existing
        // multiselect template render the chip list and lets hydration
        // surface the array of selected option values.
        if ($formElement === 'select' && !empty($config['chipsEnabled'])) {
            $formElement = 'multiselect';
        }
        $visible = $config['visible'] ?? true;
        $label = $this->resolveFieldLabel($field, $config, $formElement);

        // Hidden primary key fields: render as hidden inputs
        if ($visible === false || $visible === 'false') {
            return [
                'code'        => $field->getName(),
                'label'       => '',
                'formElement' => 'hidden',
                'dataType'    => $dataType,
                'required'    => false,
                'visible'     => false,
                'disabled'    => false,
                'sortOrder'   => (int) ($config['sortOrder'] ?? 0),
                'options'     => [],
                'validation'  => [],
                'rows'        => 4,
                'default'     => $config['default'] ?? null,
                'notice'      => '',
                'tooltip'     => null,
                'placeholder' => '',
                'source'      => (string) ($config['source'] ?? $field->getName()),
                'dataScope'   => $this->resolveDataScope($field, $config),
            ];
        }

        return [
            'code'        => $field->getName(),
            'label'       => $label,
            'description' => (string) ($config['description'] ?? ''),
            'formElement' => $formElement,
            'dataType'    => $dataType,
            'required'    => (bool) ($config['validation']['required-entry'] ?? false),
            'visible'     => true,
            'disabled'    => (bool) ($config['disabled'] ?? false),
            'sortOrder'   => (int) ($config['sortOrder'] ?? 0),
            'options'     => $this->resolveFieldOptions($field),
            'validation'  => (array) ($config['validation'] ?? []),
            'rows'        => (int) ($config['rows'] ?? 4),
            'size'        => (int) ($config['size'] ?? 0),
            'default'     => $config['default'] ?? null,
            'notice'      => (string) ($config['notice'] ?? ''),
            'tooltip'     => $config['tooltip'] ?? null,
            'placeholder' => (string) ($config['placeholder'] ?? ''),
            'source'      => (string) ($config['source'] ?? $field->getName()),
            'dataScope'   => $this->resolveDataScope($field, $config),
        ];
    }

    /**
     * Resolve the field label from UI component config.
     *
     * For some checkbox fields (for example, synonyms mergeOnConflict),
     * Magento stores the human-readable text under checkbox description
     * instead of the top-level field label.
     *
     * @param array<string, mixed> $config
     */
    private function resolveFieldLabel(UiComponentInterface $field, array $config, string $formElement): string
    {
        $label = trim((string) ($config['label'] ?? ''));
        if ($label !== '') {
            return $label;
        }

        if ($formElement === 'checkbox') {
            $description = trim((string) ($config['description'] ?? ''));
            if ($description !== '') {
                return $description;
            }

            foreach ($field->getChildComponents() as $child) {
                $childConfig = $child->getData('config') ?? [];
                $childDescription = trim((string) ($childConfig['description'] ?? ''));
                if ($childDescription !== '') {
                    return $childDescription;
                }
            }
        }

        return $field->getName();
    }

    /**
     * Resolve the dataScope for a field — which key in the DataProvider data
     * maps to this field.
     *
     * @param array<string, mixed> $config
     */
    private function resolveDataScope(UiComponentInterface $field, array $config): string
    {
        if (!empty($config['dataScope'])) {
            return (string) $config['dataScope'];
        }

        $context = $field->getContext();
        if ($context) {
            $dataScope = $field->getData('dataScope');
            if ($dataScope !== null && $dataScope !== '') {
                return (string) $dataScope;
            }
        }

        return $field->getName();
    }

    /**
     * Resolve options for select/multiselect fields via the shared
     * options-resolution chain.
     *
     * @return list<array{value: string, label: string}>
     */
    private function resolveFieldOptions(UiComponentInterface $field): array
    {
        $config = $field->getData('config') ?? [];
        $options = $config['options'] ?? null;
        if ($options === null) {
            return [];
        }
        return $this->resolveOptions($options, ['field' => $field->getName()]);
    }

    /**
     * Discriminate the XML primitive type for a child component then dispatch
     * to the matching extractor. Returns `null` when the type is unknown.
     *
     * @param array<string, mixed> $rawChildData
     * @return array<string, mixed>|null
     */
    private function extractPrimitiveEntry(UiComponentInterface $child, array $rawChildData = []): ?array
    {
        $componentType = $this->resolvePrimitiveComponentType($child, $rawChildData);
        $rawGrandChildren = is_array($rawChildData['children'] ?? null) ? $rawChildData['children'] : [];
        return match ($componentType) {
            'container'     => $this->extractContainerEntry($child, $rawGrandChildren),
            'component'     => $this->extractComponentEntry($child),
            'button'        => $this->extractButtonEntry($child),
            'insertListing' => $this->extractInsertListingEntry($child),
            'modal'         => $this->extractModalEntry($child, $rawGrandChildren),
            'insertForm'    => $this->extractInsertFormEntry($child),
            'dynamicRows'   => $this->extractDynamicRowsEntry($child, $rawChildData),
            default         => null,
        };
    }

    /**
     * Discriminate the XML primitive type for a child component.
     *
     * `<container>`, `<component>`, `<button>`, `<insertListing>`, and
     * `<modal>` all instantiate as `Magento\Ui\Component\Container` at
     * runtime — `instanceof` can't tell them apart. The framework only
     * populates `componentType` in the merged config when the source XML
     * explicitly set `<settings><componentType>X</componentType></settings>`,
     * which most address-fieldset children do not. Discrimination therefore
     * combines:
     *   1. explicit `componentType` (raw config + live data)
     *   2. JS component attribute (the default class default has a
     *      distinctive path — e.g. `Magento_Ui/js/form/components/insert-listing`)
     *   3. structural cues (presence of `template`, child count, config shape)
     *
     * @param array<string, mixed> $rawChildData
     */
    private function resolvePrimitiveComponentType(UiComponentInterface $child, array $rawChildData = []): string
    {
        $explicit = (string) ($rawChildData['arguments']['data']['config']['componentType']
            ?? $rawChildData['componentType']
            ?? '');
        if ($explicit !== '') {
            return $explicit;
        }
        $config = $child->getData('config') ?? [];
        $explicit = (string) ($child->getData('componentType') ?? ($config['componentType'] ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }

        $rawAttributes = (array) ($rawChildData['attributes'] ?? []);
        $jsComponent = (string) ($rawAttributes['component'] ?? ($config['component'] ?? ''));
        if ($jsComponent !== '') {
            if (str_contains($jsComponent, 'insert-listing')) {
                return 'insertListing';
            }
            if (str_contains($jsComponent, 'insert-form')) {
                return 'insertForm';
            }
            if (str_contains($jsComponent, 'modal/modal')) {
                return 'modal';
            }
            if (str_ends_with($jsComponent, '/button')
                || str_contains($jsComponent, '/components/button')) {
                return 'button';
            }
            // `dynamic-rows-tier-price`, `dynamic-rows-multiselect`, etc. all
            // hang off the base `dynamic-rows` Magento_Ui module. The bare
            // `dynamic-rows/dynamic-rows` path is the vanilla case. Match on
            // the substring so vendor subclasses route to the same primitive.
            if (str_contains($jsComponent, 'dynamic-rows')) {
                return 'dynamicRows';
            }
        }

        $rawArgsConfig = (array) ($rawChildData['arguments']['data']['config'] ?? []);
        $hasTemplate = !empty($rawAttributes['template']) || !empty($config['template']) || !empty($rawArgsConfig['template']);
        $hasChildren = !empty($rawChildData['children']) || $child->getChildComponents() !== [];
        $hasActions = !empty($config['actions']) || !empty($rawArgsConfig['actions']);
        $hasNs = !empty($config['ns']) || !empty($rawArgsConfig['ns']);

        if ($hasActions && !$hasChildren) {
            return 'button';
        }
        if ($hasNs && !$hasChildren) {
            return 'insertListing';
        }
        if ($hasTemplate && !$hasChildren) {
            return 'component';
        }
        if ($hasChildren) {
            return 'container';
        }

        $name = (string) $child->getComponentName();
        if (str_contains($name, '.')) {
            $parts = explode('.', $name);
            return (string) end($parts);
        }
        return $name;
    }

    /**
     * @param  array<string, array> $rawGrandChildren
     * @return array<string, mixed>
     */
    private function extractContainerEntry(UiComponentInterface $child, array $rawGrandChildren = []): array
    {
        $config = $child->getData('config') ?? [];
        $children = [];
        foreach ($child->getChildComponents() as $grandChild) {
            if ($grandChild instanceof Field) {
                $fieldConfig = $this->extractFieldConfig($grandChild);
                if ($fieldConfig !== null) {
                    $children[] = ['type' => 'field', 'config' => $fieldConfig];
                }
                continue;
            }
            $rawForGrandChild = $rawGrandChildren[$grandChild->getName()] ?? [];
            $primitive = $this->extractPrimitiveEntry($grandChild, $rawForGrandChild);
            if ($primitive !== null) {
                $children[] = $primitive;
            }
        }
        return [
            'type'     => 'container',
            'name'     => (string) $child->getName(),
            'template' => (string) ($config['template'] ?? ''),
            'config'   => $config,
            'children' => $children,
        ];
    }

    /**
     * Extract a `<component>` primitive. `data` carries the raw `<imports>`
     * map (provider tokens preserved verbatim) — `FormRenderer` substitutes
     * tokens against form data downstream.
     *
     * @return array<string, mixed>
     */
    private function extractComponentEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        return [
            'type'     => 'component',
            'name'     => (string) $child->getName(),
            'template' => (string) ($config['template'] ?? ''),
            'config'   => $config,
            'data'     => $this->collectRawImports($imports),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractButtonEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        $rawActions = (array) ($config['actions'] ?? []);
        $actions = [];
        foreach ($rawActions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $actions[] = [
                'targetName' => (string) ($action['targetName'] ?? ''),
                'actionName' => (string) ($action['actionName'] ?? ''),
                'params'     => (array) ($action['params'] ?? []),
            ];
        }
        return [
            'type'    => 'button',
            'name'    => (string) $child->getName(),
            'label'   => (string) ($config['title'] ?? $config['label'] ?? ''),
            'class'   => (string) ($config['buttonClasses'] ?? ''),
            'displayAsLink' => (bool) ($config['displayAsLink'] ?? false),
            'actions' => $actions,
            'imports' => $this->collectRawImports($imports),
            'config'  => $config,
        ];
    }

    /**
     * Extract a `<modal>` entry. Children (typically a single `<insertForm>`)
     * are recursed through {@see extractPrimitiveEntry()} so the modal body
     * renders inline inside the dialog.
     *
     * @param  array<string, array> $rawGrandChildren
     * @return array<string, mixed>
     */
    private function extractModalEntry(UiComponentInterface $child, array $rawGrandChildren = []): array
    {
        $config = $child->getData('config') ?? [];
        $title = (string) ($config['options']['title']
            ?? $config['title']
            ?? '');

        $children = [];
        foreach ($child->getChildComponents() as $grandChild) {
            $rawForGrandChild = $rawGrandChildren[$grandChild->getName()] ?? [];
            $primitive = $this->extractPrimitiveEntry($grandChild, $rawForGrandChild);
            if ($primitive !== null) {
                $children[] = $primitive;
            }
        }

        return [
            'type'     => 'modal',
            'name'     => (string) $child->getName(),
            'title'    => $title,
            'config'   => $config,
            'children' => $children,
        ];
    }

    /**
     * Extract an `<insertForm>` entry. Imports stay raw — the block runs
     * provider-token substitution before the template renders.
     *
     * @return array<string, mixed>
     */
    private function extractInsertFormEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        return [
            'type'    => 'insert_form',
            'name'    => (string) $child->getName(),
            'ns'      => (string) ($config['ns'] ?? $child->getName()),
            'imports' => $this->collectRawImports($imports),
            'config'  => $config,
        ];
    }

    /**
     * Extract a `<dynamicRows>` entry — a repeatable row of fields used by
     * tier prices, custom options, downloadable links, bundle items, and many
     * vendor forms. The dynamicRows element holds a single `record` container
     * child whose `<field>` children describe the columns. Each row at runtime
     * is an instance of that template populated with the parent's dataScope
     * collection from form data.
     *
     * Resolver responsibilities (request-agnostic):
     *   - emit the row's inner field config (`columns`) extracted from the
     *     `record` container's `<field>` children;
     *   - emit metadata the template needs to drive the Alpine repeater:
     *     `dataScope` (parent collection key under the form's input-name
     *     scope), `recordTemplate` name, `addButtonLabel`, `deleteButtonLabel`,
     *     `allowReorder`, `renderDefaultRecord`.
     *
     * Request-aware concerns — looking up `formData[dataScope]` for the
     * initial row payload — stay on the `FormRenderer` block / template
     * because the resolver does not see form data.
     *
     * @param  array<string, mixed> $rawChildData
     * @return array<string, mixed>
     */
    private function extractDynamicRowsEntry(UiComponentInterface $child, array $rawChildData = []): array
    {
        $config = $child->getData('config') ?? [];

        // The record container is conventionally `record`, but
        // `recordTemplate` on the parent config explicitly names it. Pull both
        // so we honour the XML override path used by some vendor modules.
        $recordTemplateName = (string) ($config['recordTemplate'] ?? 'record');

        $columns = [];
        $recordContainer = null;
        foreach ($child->getChildComponents() as $grandChild) {
            if ($recordContainer === null || $grandChild->getName() === $recordTemplateName) {
                $recordContainer = $grandChild;
                if ($grandChild->getName() === $recordTemplateName) {
                    break;
                }
            }
        }

        if ($recordContainer !== null) {
            foreach ($recordContainer->getChildComponents() as $columnComponent) {
                $columnConfig = $columnComponent->getData('config') ?? [];
                $columnComponentType = (string) ($columnConfig['componentType'] ?? '');

                // `actionDelete` columns are vendor's per-row delete affordance,
                // not `Field`s but plain Containers whose role is to render a
                // remove icon. Our template emits a delete button
                // unconditionally in the last cell, so an explicit
                // actionDelete column would render as a duplicate. Skip.
                if ($columnComponentType === 'actionDelete') {
                    continue;
                }

                if (!$columnComponent instanceof Field) {
                    continue;
                }
                $fieldConfig = $this->extractFieldConfig($columnComponent);
                if ($fieldConfig === null) {
                    continue;
                }

                // Carry `elementTmpl` and `componentType` through to the
                // dynamic-rows template so it can choose between editable
                // input vs read-only text/thumbnail cell rendering. Vendor
                // uses `ui/dynamic-rows/cells/text` for plain text display,
                // `ui/dynamic-rows/cells/thumbnail` for product images, and
                // unspecified for the default editable input.
                $fieldConfig['elementTmpl'] = (string) ($columnConfig['elementTmpl'] ?? '');
                $fieldConfig['componentType'] = $columnComponentType;
                $columns[] = $fieldConfig;
            }
            usort($columns, static fn ($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);
        }

        // `dndConfig.enabled` carries the reorder opt-in/opt-out. Default to
        // true (Magento's default behaviour) when the config doesn't say
        // otherwise. Tier prices explicitly disable reorder for example.
        $dndConfig = (array) ($config['dndConfig'] ?? []);
        $allowReorder = !array_key_exists('enabled', $dndConfig) || $dndConfig['enabled'] !== false;

        // Resolve the parent collection key. `dataScope` empty/missing falls
        // back to the component name — same fallback as `extractFieldConfig`.
        $dataScope = (string) ($config['dataScope'] ?? '');
        if ($dataScope === '') {
            $dataScope = (string) $child->getName();
        }

        // Vendor's product-form link collections (grouped `associated`,
        // related / upsell / crosssell) declare `dataScope='data.<linkType>'`
        // on the dynamicRows but the actual row list lives at
        // `data[<linkType>][<componentName>]` (`links.associated` for grouped,
        // `links.related` / `links.upsell` / `links.crosssell` for the rest).
        // The `data.` prefix is vendor's "escape the local component scope to
        // the dataProvider root" convention.
        //
        // For these collections POST also escapes the form's input-name
        // wrapper — vendor's catalog Save controller reads `links` as a
        // top-level request param via `$request->getParam('links', [])`, NOT
        // under `product[links]`. When we see the `data.` prefix we surface a
        // `topLevelScope` (e.g. `links`) plus the resolved `collectionKey`
        // (the dynamicRows' own component name, e.g. `associated`); the
        // template uses these to hydrate from
        // `formData[topLevelScope][collectionKey]` and to emit unwrapped
        // input names `<topLevelScope>[<collectionKey>][N][col]`.
        $topLevelScope = '';
        $collectionKey = '';
        if (str_starts_with($dataScope, 'data.')) {
            $tail = substr($dataScope, 5);
            if ($tail !== '') {
                $topLevelScope = $tail;
                $collectionKey = (string) $child->getName();
            }
        }

        return [
            'type'                => 'dynamic_rows',
            'name'                => (string) $child->getName(),
            'label'               => (string) ($config['label'] ?? ''),
            'dataScope'           => $dataScope,
            'topLevelScope'       => $topLevelScope,
            'collectionKey'       => $collectionKey,
            'recordTemplate'      => $recordTemplateName,
            'addButtonLabel'      => (string) ($config['addButtonLabel'] ?? __('Add')),
            'deleteButtonLabel'   => (string) ($config['deleteButtonLabel'] ?? __('Delete')),
            'allowReorder'        => $allowReorder,
            'renderDefaultRecord' => (bool) ($config['renderDefaultRecord'] ?? false),
            'columns'             => $columns,
            'visible'             => ($config['visible'] ?? true) !== false,
            'disabled'            => (bool) ($config['disabled'] ?? false),
            'sortOrder'           => (int) ($config['sortOrder'] ?? 0),
            'config'              => $config,
        ];
    }

    /**
     * Extract an `<insertListing>` entry. `request_params` carries the raw
     * `<link>` imports (provider tokens preserved verbatim) keyed by the
     * IMPORT link name; `exports` carries the matching outbound binding so
     * `FormRenderer` can translate the import name into the HTTP request
     * parameter name the listing's data provider actually reads (e.g.
     * `productId` import => `params.current_product_id` export =>
     * `current_product_id` HTTP param).
     *
     * @return array<string, mixed>
     */
    private function extractInsertListingEntry(UiComponentInterface $child): array
    {
        $config = $child->getData('config') ?? [];
        $imports = (array) ($config['imports'] ?? []);
        $exports = (array) ($config['exports'] ?? []);
        return [
            'type'           => 'insert_listing',
            'name'           => (string) $child->getName(),
            'ns'             => (string) ($config['ns'] ?? $config['dataScope'] ?? $child->getName()),
            'request_params' => $this->collectRawImports($imports),
            'exports'        => $this->collectRawImports($exports),
            'config'         => $config,
        ];
    }

    /**
     * Filter a `<imports>` block down to string-keyed string-valued entries.
     * Provider tokens stay verbatim for downstream substitution; non-string
     * values pass through (rare — the framework typically writes strings).
     *
     * @param  array<string, mixed> $imports
     * @return array<string, mixed>
     */
    private function collectRawImports(array $imports): array
    {
        $out = [];
        foreach ($imports as $linkName => $value) {
            if (!is_string($linkName) || $linkName === '') {
                continue;
            }
            $out[$linkName] = $value;
        }
        return $out;
    }

    /**
     * Walk the merged UI config for the namespace and surface every top-level
     * `<htmlContent>` child as a stub entry the form layout can render in
     * the tab nav alongside fieldsets. The stub carries the wrapped block
     * FQCN so `TabOverrideRenderer` can replace it via `tab_overrides`.
     *
     * @return list<array{type: string, name: string, label: string, sortOrder: int, visible: bool, has_fields: bool, listings: list<array{namespace: string, url: string}>, block_class: string}>
     */
    private function resolveFormHtmlContentStubs(string $namespace): array
    {
        if ($namespace === '') {
            return [];
        }

        $raw = $this->loadRawComponentData($namespace);
        if ($raw === []) {
            return [];
        }

        $root = $raw[$namespace] ?? reset($raw) ?: [];
        $children = $root['children'] ?? [];
        if (!is_array($children)) {
            return [];
        }

        $stubs = [];
        foreach ($children as $name => $childData) {
            if (!is_array($childData)) {
                continue;
            }

            $componentType = (string) ($childData['arguments']['data']['config']['componentType']
                ?? $childData['componentType']
                ?? '');
            $className = (string) ($childData['attributes']['class'] ?? '');

            $isHtmlContent = $componentType === 'htmlContent'
                || $className === HtmlContent::class
                || is_subclass_of($className, HtmlContent::class, true);

            if (!$isHtmlContent) {
                continue;
            }

            // Default to 0 (same as fieldsets) so XML-declaration order is the
            // only signal when no explicit sortOrder is set. A high default
            // (e.g. 1000) would push every stub to the end after the
            // sortOrder-primary sort in FormRenderer::getAllSections().
            $sortOrder = (int) ($childData['arguments']['data']['config']['sortOrder']
                ?? $childData['arguments']['data']['config']['sort_order']
                ?? $this->findFirstBlockArg($childData, 'sort_order')
                ?? 0);

            $stubs[] = [
                'type'        => 'listing_stub',
                'name'        => (string) $name,
                'label'       => $this->extractHtmlContentLabel((string) $name, $childData),
                'sortOrder'   => $sortOrder,
                'visible'     => true,
                'has_fields'  => false,
                'listings'    => [],
                'block_class' => $this->extractHtmlContentBlockClass($childData),
            ];
        }

        return $stubs;
    }

    /**
     * Resolve a human-readable tab label for an htmlContent child. Falls back
     * through label / tab_label arguments → block-arg lookup → derived from
     * the wrapped block name (with a small override map for names whose
     * humanized form would be misleading).
     *
     * @param array<string, mixed> $childData
     */
    private function extractHtmlContentLabel(string $name, array $childData): string
    {
        $candidates = [
            $childData['arguments']['data']['config']['label'] ?? null,
            $childData['arguments']['data']['config']['tab_label'] ?? null,
            // Wrapper-shaped htmlContent (e.g. catalog_rule_form) carries the
            // label under `arguments.data.wrapper.label` rather than `config`.
            $childData['arguments']['data']['wrapper']['label'] ?? null,
            $this->findFirstBlockArg($childData, 'tab_label'),
            $this->findFirstBlockArg($childData, 'label'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $this->escaper->escapeHtml((string) __($candidate));
            }
        }

        $blockName = (string) ($childData['arguments']['block']['name'] ?? $name);
        $base = (string) preg_replace('/^customer_edit_tab_/', '', $blockName);
        $base = (string) preg_replace('/_content$/', '', $base);

        $overrides = [
            'view'        => (string) __('Customer View'),
            'agreements'  => (string) __('Billing Agreements'),
            'cart'        => (string) __('Shopping cart'),
            'carts'       => (string) __('Shopping carts'),
            'reviews'     => (string) __('Product Reviews'),
            'wishlist'    => (string) __('Wish List'),
        ];
        if (isset($overrides[$base])) {
            return $this->escaper->escapeHtml($overrides[$base]);
        }

        return $this->escaper->escapeHtml((string) __(ucwords(str_replace('_', ' ', $base))));
    }

    /**
     * Walk a child component's `block` / `children` tree looking for an
     * argument with the given name (e.g. `tab_label`, `sort_order`).
     *
     * @param array<string, mixed> $childData
     */
    private function findFirstBlockArg(array $childData, string $argName): mixed
    {
        $stack = [$childData];
        while ($stack !== []) {
            $node = array_pop($stack);
            if (!is_array($node)) {
                continue;
            }
            if (isset($node['arguments'][$argName])) {
                return $node['arguments'][$argName];
            }
            foreach (($node['children'] ?? []) as $nested) {
                if (is_array($nested)) {
                    $stack[] = $nested;
                }
            }
        }
        return null;
    }

    /**
     * Extract the wrapped block FQCN from an `<htmlContent>` child of the
     * merged UI config. Tries direct array path, then a recursive
     * `__class__` argument lookup, then parses the inline layout-XML string
     * (the merged UI config stores the htmlContent's `<block>` raw under
     * `arguments.block.layout` for some shapes).
     *
     * @param array<string, mixed> $childData
     */
    // phpcs:disable Generic.Metrics.NestingLevel.TooHigh
    private function extractHtmlContentBlockClass(array $childData): string
    {
        $direct = $childData['arguments']['block']['class'] ?? null;
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $argLookup = $this->findFirstBlockArg($childData, '__class__');
        if (is_string($argLookup) && $argLookup !== '') {
            return $argLookup;
        }

        $layoutXml = $childData['arguments']['block']['layout'] ?? null;
        if (is_string($layoutXml) && $layoutXml !== '') {
            $previous = libxml_use_internal_errors(true);
            try {
                $sxe = simplexml_load_string($layoutXml);
                if ($sxe !== false) {
                    foreach ($sxe->xpath('//block[@class]') ?: [] as $blockNode) {
                        $attrs = $blockNode->attributes();
                        if ($attrs !== null && isset($attrs['class'])) {
                            $class = trim((string) $attrs['class']);
                            if ($class !== '') {
                                return $class;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->debug(
                    'Hyva htmlContent block class XML parse failed: ' . $e->getMessage(),
                    ['exception' => $e]
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }

        return '';
    }
    // phpcs:enable Generic.Metrics.NestingLevel.TooHigh

    /**
     * Resolve a listing UI component into a `ResolvedListing` value object.
     *
     * Primary-field fallback chain (matches the previous ListGrid behaviour):
     * explicit `$primaryFieldOverride` → data provider's
     * `getPrimaryFieldName()` → `'id'`. Forms can't reuse this chain because
     * form data providers don't always expose the method early enough in the
     * lifecycle; listings can.
     *
     * Returns `null` when the namespace is empty or the underlying component
     * cannot be created.
     */
    public function resolveListing(string $namespace, ?string $primaryFieldOverride = null): ?ResolvedListing
    {
        $component = $this->resolveUiComponent($namespace);
        if ($component === null) {
            return null;
        }

        $primaryField = $this->resolveListingPrimaryField($component, $primaryFieldOverride);
        $columnsContainer = $this->findColumnsContainer($component);

        return new ResolvedListing(
            $namespace,
            $primaryField,
            $component,
            $columnsContainer !== null ? $this->resolveListingColumns($columnsContainer, $namespace) : [],
            $columnsContainer !== null ? $this->resolveListingFilters($columnsContainer, $namespace) : [],
            $this->resolveListingToolbarButtons($component),
            $this->resolveListingMassActions($component, $namespace)
        );
    }

    private function resolveFormPrimaryField(string $namespace, ?string $override): string
    {
        if (is_string($override) && $override !== '') {
            return $override;
        }

        $raw = $this->loadRawComponentData($namespace);
        $config = $raw[$namespace]['arguments']['data']['config'] ?? [];
        $primaryFieldName = $config['primaryFieldName'] ?? null;
        if (is_string($primaryFieldName) && $primaryFieldName !== '') {
            return $primaryFieldName;
        }

        return 'id';
    }

    private function resolveListingPrimaryField(UiComponentInterface $component, ?string $override): string
    {
        if (is_string($override) && $override !== '') {
            return $override;
        }

        try {
            $dataProvider = $component->getContext()->getDataProvider();
            if ($dataProvider !== null && method_exists($dataProvider, 'getPrimaryFieldName')) {
                $name = (string) $dataProvider->getPrimaryFieldName();
                if ($name !== '') {
                    return $name;
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva listing primary field resolution failed: ' . $e->getMessage(),
                ['namespace' => $component->getName(), 'exception' => $e]
            );
        }

        return 'id';
    }

    private function findColumnsContainer(UiComponentInterface $component): ?UiComponentInterface
    {
        foreach ($component->getChildComponents() as $child) {
            if ($child->getComponentName() === ListingColumns::NAME) {
                return $child;
            }
        }
        return null;
    }

    /**
     * @return array<string, array{label: string, display?: string, value_map?: array<string, string>, sortable?: bool, bodyTmpl?: string, isHtmlFormatted?: bool}>
     */
    private function resolveListingColumns(UiComponentInterface $columnsContainer, string $namespace): array
    {
        try {
            $result = [];
            foreach ($columnsContainer->getChildComponents() as $name => $column) {
                if ($name === 'ids' || $name === 'actions') {
                    continue;
                }
                $config = $column->getData('config') ?? [];
                if (!is_array($config)) {
                    continue;
                }
                $visible = $config['visible'] ?? true;
                if ($visible === false || $visible === 'false') {
                    continue;
                }
                $entry = ['label' => (string) ($config['label'] ?? $name)];
                if (($config['dataType'] ?? null) === 'select') {
                    $options = $this->resolveColumnValueMap($column);
                    if ($options !== []) {
                        $entry['value_map'] = $options;
                    }
                }
                if ($name === 'is_active') {
                    $entry['display'] = 'status_pill';
                }
                if (($config['component'] ?? null) === 'Magento_Ui/js/grid/columns/thumbnail') {
                    $entry['display'] = 'thumbnail';
                }
                if (isset($config['sortable'])) {
                    $entry['sortable'] = $config['sortable'] !== false;
                }
                if (isset($config['bodyTmpl'])) {
                    $entry['bodyTmpl'] = $config['bodyTmpl'];
                    $entry['isHtmlFormatted'] = $config['bodyTmpl'] === 'ui/grid/cells/html';
                }
                $result[$name] = $entry;
            }
            return $result;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva listing columns resolution failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    private function resolveColumnValueMap(UiComponentInterface $column): array
    {
        $config = $column->getData('config');
        if (!is_array($config) || !isset($config['options'])) {
            return [];
        }
        $optionsArray = $this->resolveOptions($config['options'], ['column' => $column->getName()]);
        $map = [];
        foreach ($optionsArray as $opt) {
            $map[$opt['value']] = $opt['label'];
        }
        return $map;
    }

    /**
     * @return list<array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>}>
     */
    private function resolveListingFilters(UiComponentInterface $columnsContainer, string $namespace): array
    {
        try {
            $filters = [];
            foreach ($columnsContainer->getChildComponents() as $name => $column) {
                if ($name === 'ids' || $name === 'actions') {
                    continue;
                }
                $config = $column->getData('config') ?? [];
                if (!is_array($config)) {
                    continue;
                }
                $filterType = $config['filter'] ?? null;
                if ($filterType === null || $filterType === '') {
                    continue;
                }
                $label = (string) ($config['label'] ?? $name);

                if ($filterType === 'text') {
                    $filters[] = ['key' => $name, 'label' => $label, 'type' => 'text'];
                    continue;
                }
                if ($filterType === 'textRange') {
                    $filters[] = ['key' => $name . '_from', 'label' => $label . ' (From)', 'type' => 'text'];
                    $filters[] = ['key' => $name . '_to', 'label' => $label . ' (To)', 'type' => 'text'];
                    continue;
                }
                if ($filterType === 'dateRange') {
                    $filters[] = ['key' => $name . '_from', 'label' => $label . ' (From)', 'type' => 'date'];
                    $filters[] = ['key' => $name . '_to', 'label' => $label . ' (To)', 'type' => 'date'];
                    continue;
                }
                if ($filterType === 'select') {
                    $options = $this->resolveOptions($config['options'] ?? null, ['column' => $name]);
                    $filters[] = ['key' => $name, 'label' => $label, 'type' => 'select', 'options' => $options];
                }
            }
            return $filters;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva listing filters resolution failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
            return [];
        }
    }

    /**
     * @return list<array{name: string, label: string, url: string, class: string, sort_order: int}>
     */
    private function resolveListingToolbarButtons(UiComponentInterface $component): array
    {
        $raw = $component->getData('buttons') ?? [];
        if (!is_array($raw)) {
            return [];
        }

        $buttons = [];
        foreach ($raw as $name => $buttonData) {
            if (is_string($buttonData)) {
                $resolved = $this->resolveButtonProvider($buttonData);
                if (($resolved['label'] ?? '') !== '') {
                    $url = $this->resolveButtonUrl($resolved);
                    if ($url !== '') {
                        $buttons[] = $this->normalizeListingButton(is_string($name) ? $name : '', $resolved, $url);
                    }
                }
                continue;
            }
            if (!is_array($buttonData)) {
                continue;
            }
            foreach ($buttonData as $subKey => $subValue) {
                if (is_string($subValue) && str_contains($subValue, '\\')) {
                    $resolved = $this->resolveButtonProvider($subValue);
                    if (($resolved['label'] ?? '') !== '') {
                        $url = $this->resolveButtonUrl($resolved);
                        if ($url !== '') {
                            $buttons[] = $this->normalizeListingButton(is_string($subKey) ? $subKey : '', $resolved, $url);
                        }
                    }
                }
            }
            if (($buttonData['label'] ?? '') === '') {
                continue;
            }
            $url = $this->resolveButtonUrl($buttonData);
            if ($url === '') {
                continue;
            }
            $buttons[] = $this->normalizeListingButton(is_string($name) ? $name : '', $buttonData, $url);
        }

        usort($buttons, static fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
        return array_values($buttons);
    }

    /**
     * @param  array<string, mixed> $buttonData
     * @return array{name: string, label: string, url: string, class: string, sort_order: int}
     */
    private function normalizeListingButton(string $name, array $buttonData, string $url): array
    {
        return [
            'name' => $name,
            'label' => (string) $buttonData['label'],
            'url' => $url,
            'class' => (string) ($buttonData['class'] ?? 'secondary'),
            'sort_order' => (int) ($buttonData['sort_order'] ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveButtonProvider(string $providerClass): array
    {
        try {
            $provider = $this->buttonProviderFactory->create($providerClass);
            $data = $provider->getButtonData();
            return is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva button provider failed: ' . $e->getMessage(),
                ['provider' => $providerClass, 'exception' => $e]
            );
            return [];
        }
    }

    /**
     * @param array<string, mixed> $buttonData
     */
    private function resolveButtonUrl(array $buttonData): string
    {
        if (!empty($buttonData['url'])) {
            $path = is_string($buttonData['url'])
                ? $buttonData['url']
                : (string) ($buttonData['url']['path'] ?? '');
            return $path !== '' ? $this->backendUrl->getUrl($path) : '';
        }
        if (!empty($buttonData['on_click']) && is_string($buttonData['on_click'])) {
            if (preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/', $buttonData['on_click'], $m)) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * @return list<array{type: string, label: string, url: string, confirm?: array}>
     */
    private function resolveListingMassActions(UiComponentInterface $component, string $namespace): array
    {
        try {
            $listingTop = $component->getComponent('listing_top');
            if ($listingTop === null) {
                return [];
            }
            $massAction = $listingTop->getComponent('listing_massaction');
            if ($massAction === null) {
                return [];
            }
            $config = $massAction->getData('config');
            if (!is_array($config) || !isset($config['actions']) || !is_array($config['actions'])) {
                return [];
            }

            $actions = [];
            foreach ($config['actions'] as $actionConfig) {
                if (!is_array($actionConfig)) {
                    continue;
                }
                $type = (string) ($actionConfig['type'] ?? '');
                $label = (string) ($actionConfig['label'] ?? '');
                $urlData = $actionConfig['url'] ?? null;
                if ($urlData === null) {
                    continue;
                }
                $urlPath = is_string($urlData) ? $urlData : (string) ($urlData['path'] ?? '');
                if ($type === '' || $label === '' || $urlPath === '') {
                    continue;
                }
                $action = [
                    'type' => $type,
                    'label' => $label,
                    'url' => $this->backendUrl->getUrl($urlPath),
                ];
                if (isset($actionConfig['confirm']) && is_array($actionConfig['confirm'])) {
                    $action['confirm'] = $actionConfig['confirm'];
                }
                $actions[] = $action;
            }
            return $actions;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva listing mass actions resolution failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
            return [];
        }
    }

    /**
     * Load the raw merged UI component XML config for the given namespace.
     *
     * Uses `DataInterfaceFactory` — the same path `UiComponentFactory::create()`
     * uses — which guarantees the merged XML tree is populated even when
     * child components (like `htmlContent`) would later fail to instantiate.
     *
     * @return array<string, array>
     */
    private function loadRawComponentData(string $namespace): array
    {
        try {
            $config = $this->uiConfigFactory->create(['componentName' => $namespace]);
            $componentData = $config->get($namespace);
            if (is_array($componentData)) {
                return [$namespace => $componentData];
            }
        } catch (\Throwable $e) {
            $this->logger->debug(
                'Hyva: failed to read raw UI config',
                ['namespace' => $namespace, 'exception' => $e->getMessage()]
            );
        }
        return [];
    }

    /**
     * Instantiate a Magento UI component by namespace, prepare its child tree,
     * and return it. Cached per request so repeat lookups for the same
     * namespace share one instance and one round of `prepare()` calls.
     *
     * Returns `null` when the namespace is empty or the top-level component
     * cannot be created. A failed instantiation is logged at warning level
     * (one bad form must not 500 the admin).
     */
    public function resolveUiComponent(string $namespace): ?UiComponentInterface
    {
        if ($namespace === '') {
            return null;
        }

        if (isset($this->componentInstantiated[$namespace])) {
            return $this->componentCache[$namespace];
        }
        $this->componentInstantiated[$namespace] = true;

        try {
            $component = $this->uiComponentFactory->create($namespace);
            $this->prepareComponent($component);
            return $this->componentCache[$namespace] = $component;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Hyva UI component creation failed: ' . $e->getMessage(),
                ['namespace' => $namespace, 'exception' => $e]
            );
            return $this->componentCache[$namespace] = null;
        }
    }

    /**
     * Recursively prepare a UI component (matches `Magento\Ui\Controller\Index\Render`).
     */
    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }

    /**
     * Resolve a UI component options source into a flat list of `{value, label}`
     * entries. Nested option groups are flattened with NBSP indentation in the
     * label so listings (which don't render groups) and forms (which do) can
     * consume the same shape.
     *
     * Accepts the same shapes Magento itself accepts for options:
     *   - an already-resolved array
     *   - an object implementing `OptionSourceInterface` or exposing `toOptionArray()`
     *   - a class-name string resolved via the object manager
     *
     * Errors are logged at warning level and the resolution returns `[]` —
     * a single misconfigured option source must not break the form or grid render.
     *
     * @param  array<string, mixed> $diagnosticContext Extra log context (e.g. `['field' => 'foo']`).
     * @return list<array{value: string, label: string}>
     */
    public function resolveOptions(mixed $source, array $diagnosticContext = []): array
    {
        if (is_array($source)) {
            return $this->flattenOptions($source);
        }

        if (is_object($source)) {
            try {
                if ($source instanceof OptionSourceInterface
                    || method_exists($source, 'toOptionArray')
                ) {
                    return $this->flattenOptions($source->toOptionArray());
                }
            } catch (\Throwable $e) {
                $this->logger->debug(
                    'Hyva options resolution from object failed: ' . $e->getMessage(),
                    $diagnosticContext + ['exception' => get_class($e)]
                );
            }
            return [];
        }

        if (is_string($source) && $source !== '') {
            try {
                $instance = $this->objectManager->get($source);
                if ($instance instanceof OptionSourceInterface
                    || method_exists($instance, 'toOptionArray')
                ) {
                    return $this->flattenOptions($instance->toOptionArray());
                }
            } catch (\Throwable $e) {
                $this->logger->warning(
                    'Hyva options resolution from class failed: ' . $e->getMessage(),
                    $diagnosticContext + ['class' => $source, 'exception' => get_class($e)]
                );
            }
        }

        return [];
    }

    /**
     * @param  array<int|string, mixed>            $options
     * @return list<array{value: string, label: string}>
     */
    private function flattenOptions(array $options, int $depth = 0): array
    {
        $flat = [];
        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }
            $value = $option['value'] ?? null;
            $label = (string) ($option['label'] ?? '');

            if (is_array($value)) {
                foreach ($this->flattenOptions($value, $depth + 1) as $nested) {
                    $flat[] = $nested;
                }
                continue;
            }

            $prefix = $depth > 0 ? str_repeat("\xc2\xa0\xc2\xa0", $depth) : '';
            $flat[] = ['value' => (string) ($value ?? ''), 'label' => $prefix . $label];

            // Magento's jstree-style options carry their children under
            // `optgroup` (e.g. the category tree on the product form's
            // `category_ids` field). Recurse so child categories surface as
            // selectable options alongside their parent, indented one level
            // deeper.
            if (isset($option['optgroup']) && is_array($option['optgroup'])) {
                foreach ($this->flattenOptions($option['optgroup'], $depth + 1) as $nested) {
                    $flat[] = $nested;
                }
            }
        }
        return $flat;
    }
}
