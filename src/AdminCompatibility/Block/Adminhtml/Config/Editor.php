<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Config;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Config\SectionDraft;
use Hyva\AdminCompatibility\Model\Config\SectionForm;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Template;
use Magento\Backend\Model\Auth\Session;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\View\Element\AbstractBlock;

class Editor extends Template
{
    private const EDIT = 'adminhtml/system_config/edit';
    private const HELP_TAGS = ['a', 'b', 'br', 'code', 'em', 'i', 'li', 'ol', 'p', 'small', 'strong', 'ul'];

    public function __construct(
        Template\Context $context,
        private readonly SectionForm $sectionForm,
        private readonly Structure $structure,
        private readonly Session $authSession,
        private readonly SectionDraft $drafts,
        private readonly FallbackDiagnostics $diagnostics,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getSectionForm(): ?array
    {
        $section = $this->sectionForm->get($this->getSectionId(), true);
        if ($section === null) {
            return null;
        }
        $field = $this->getChildBlock('field');
        if (!$field) {
            $this->diagnostics->record('config-missing-control-block', [
                'section' => $section['preparedId'], 'block' => 'field',
            ]);
            return null;
        }

        if (!$this->hasFieldControls($field, $section['groups'])) {
            return null;
        }
        $section = $this->drafts->prepare(
            $section,
            $this->getRequest()->getQueryValue(SectionDraft::FLOW),
            $this->getRequest()->getQueryValue(SectionDraft::DISCARD)
        );

        // A recovered draft's values may show or hide other fields and rows.
        return isset($section['discardQuery']) ? $this->sectionForm->judgeDependencies($section) : $section;
    }

    private function hasFieldControls(AbstractBlock $field, array $items): bool
    {
        foreach ($items as $item) {
            if ($item['kind'] === 'group') {
                if (!$this->hasFieldControls($field, $item['items'])) {
                    return false;
                }
                continue;
            }
            $alias = $item['controlBlock'] ?? null;
            $control = $alias === null ? null : $field->getChildBlock($alias);
            if (($item['type'] === 'action' || $alias !== null) && !$control) {
                $this->diagnostics->record('config-missing-control-block', [
                    'path' => $item['configPath'] ?? $item['id'] ?? '',
                    'fieldType' => $item['type'],
                    'block' => $alias ?? '',
                ]);
                return false;
            }
            foreach ($item['columns'] ?? [] as $column) {
                if (isset($column['controlBlock']) && !$control?->getChildBlock($column['controlBlock'])) {
                    $this->diagnostics->record('config-missing-control-block', [
                        'path' => $item['configPath'] ?? $item['id'] ?? '',
                        'block' => $column['controlBlock'],
                    ]);
                    return false;
                }
            }
        }

        return true;
    }

    public function getSections(): array
    {
        $tabs = [];
        $scope = $this->getScopeParameters();
        foreach ($this->structure->getTabs() as $tab) {
            $links = [];
            foreach ($tab->getChildren() as $section) {
                $id = $section->getId();
                $links[] = [
                    'label' => $section->getLabel(),
                    'url' => $this->getUrl(self::EDIT, ['section' => $id] + $scope),
                    'current' => $id === $this->getSectionId(),
                ];
            }
            if ($links) {
                $tabs[] = [
                    'label' => $tab->getLabel(),
                    'links' => $links,
                    'current' => in_array(true, array_column($links, 'current'), true),
                ];
            }
        }

        return $tabs;
    }

    /** The tab (group of sections) the current section is listed under, for the page header's lead. */
    public function getTabLabel(array $tabs): string
    {
        foreach ($tabs as $tab) {
            if ($tab['current']) {
                return (string) $tab['label'];
            }
        }

        return '';
    }

    /**
     * The settings a section form shows: every labelled field but hidden inputs, headings and actions, in nested groups
     * too, whether or not its dependencies show it now. A button (Validate VAT Number) or a field without a label is
     * not a setting.
     */
    public function countSettings(array $items): int
    {
        $count = 0;
        foreach ($items as $item) {
            if (($item['kind'] ?? '') === 'group') {
                $count += $this->countSettings($item['items']);
            } elseif (!in_array($item['type'] ?? '', ['hidden', 'heading', 'action'], true)
                && trim((string) ($item['label'] ?? '')) !== ''
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function getScopeUrls(Switcher $switcher): array
    {
        $scope = $this->getScopeParameters();
        $section = ['section' => $this->getSectionId()];
        $groups = [];
        foreach ($switcher->getWebsites() as $website) {
            $options = [];
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $options[] = [
                        'level' => 'view',
                        'id' => (int) $store->getId(),
                        'label' => $store->getName(),
                        'url' => $this->getUrl(self::EDIT, $section + ['store' => $store->getId()]),
                        'current' => in_array($scope['store'] ?? '', [(string) $store->getId(), $store->getCode()], true),
                    ];
                }
            }
            if ($options && $switcher->isWebsiteSwitchEnabled()) {
                array_unshift($options, [
                    'level' => 'website',
                    'id' => (int) $website->getId(),
                    'label' => __('Website %1', $website->getName()),
                    'url' => $this->getUrl(self::EDIT, $section + ['website' => $website->getId()]),
                    'current' => !isset($scope['store']) && in_array(
                        $scope['website'] ?? '',
                        [(string) $website->getId(), $website->getCode()],
                        true
                    ),
                ]);
            }
            if ($options) {
                $groups[] = ['label' => $website->getName(), 'options' => $options];
            }
        }

        return [
            'default' => $switcher->hasDefaultOption() ? [
                'url' => $this->getUrl(self::EDIT, $section),
                'current' => !$scope,
            ] : null,
            'groups' => $groups,
        ];
    }

    public function getSaveUrl(array $query = []): string
    {
        return $this->getUrl('adminhtml/system_config/save', ['section' => $this->getSectionId()]
            + $this->getScopeParameters() + $this->getCountryParameters() + ['_query' => $query]);
    }

    public function getDraftDiscardUrl(array $query): string
    {
        return $this->getUrl(self::EDIT, ['section' => $this->getSectionId(), '_query' => $query]
            + $this->getScopeParameters() + $this->getCountryParameters());
    }

    /**
     * Where a setting set at a wider scope (LockedRows) can be changed: this section at the default or at the store
     * view's website, at the setting.
     */
    public function getLockedRowUrl(array $row): string
    {
        return $this->getUrl(self::EDIT, ['section' => $this->getSectionId()]
            + ($row['website'] !== null ? ['website' => $row['website']] : [])
            + $this->getCountryParameters()) . '#' . rawurlencode((string) $row['id']);
    }

    public function getGroupStateUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/state', ['section' => $this->getSectionId()]
            + $this->getScopeParameters() + $this->getCountryParameters());
    }

    public function canPersistGroupState(string $id): bool
    {
        return isset($this->structure->getSectionList()[$id]);
    }

    public function getPayflowActivationUrl(array $activation): string
    {
        return $this->getUrl(self::EDIT, [
            'section' => 'payment',
            'group' => $activation['group'],
            'field' => $activation['field'],
        ] + $this->getScopeParameters() + $this->getCountryParameters());
    }

    public function getSectionLabel(): string
    {
        return (string) $this->structure->getElement($this->getSectionId())->getLabel();
    }

    public function getFrameUrl(): string
    {
        $this->diagnostics->useFallback('embedded');
        $params = $this->getScopeParameters() + $this->getCountryParameters() + [
            'section' => $this->getSectionId(),
            '_query' => [LegacyFrame::PARAM => '1'],
        ];
        foreach (['group', 'field'] as $key) {
            $value = $this->getRequest()->getParam($key);
            if (is_string($value) && preg_match('/\A[a-zA-Z0-9_]+\z/', $value)) {
                $params[$key] = $value;
            }
        }
        if (isset($params['group'], $params['field'])) {
            $preparedSection = $this->structure->getElement($params['section'])->getId();
            $params['_fragment'] = implode('_', [$preparedSection, $params['group'], $params['field']]);
        }

        return $this->getUrl(self::EDIT, $params);
    }

    private function getCountryParameters(): array
    {
        return $this->getSectionId() === 'payment' ? PaymentSection::getCountryParameters($this->getRequest()) : [];
    }

    public function getHelpHtml(string $description): string
    {
        // Comments shipped by modules can be malformed (Magento_Analytics closes a `</br>`). Escaper turns every libxml
        // warning into an exception, logs it and drops the comment; collecting the warnings instead lets libxml repair
        // the markup, and Escaper still strips every tag and attribute it does not allow from the repaired document.
        $errors = libxml_use_internal_errors(true);
        try {
            $html = $this->_escaper->escapeHtml($description, self::HELP_TAGS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
        return preg_replace('/(<[a-z][a-z0-9]*\b[^<>]*?)\s+style="[^"]*"/i', '$1', $html) ?? $html;
    }

    public function isGroupOpen(array $group): bool
    {
        $extra = $this->authSession->getUser()?->getExtra();
        $selected = $this->getRequest()->getParam('group');
        $selected = is_string($selected) ? $this->getSectionId() . '_' . str_replace('/', '_', $selected) : '';

        return $selected === $group['id'] || (bool) ($extra['configState'][$group['id']] ?? true);
    }

    private function getSectionId(): string
    {
        $section = $this->getRequest()->getParam('section');
        return is_string($section) ? $section : '';
    }

    private function getScopeParameters(): array
    {
        $scope = [];
        foreach (['website', 'store'] as $name) {
            $value = $this->getRequest()->getParam($name);
            if ($value && is_scalar($value)) {
                $scope[$name] = (string) $value;
            }
        }
        return $scope;
    }
}
