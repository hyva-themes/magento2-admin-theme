<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Magento\Config\Block\System\Config\Form\Field\Heading;
use Magento\Config\Model\Config\Structure\Element\Dependency\Field as Dependency;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\FieldFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * The settings of a website or store view page that exist in the section but are set at a wider scope (D-007): each
 * is shown in place as a read-only row, never a control, with a way to the scope where it can be changed.
 *
 * Which fields: those of the groups on the page that Magento does not show at this scope but would show at the website
 * (from a store view) or at the default, by the field's own visibility rules at that scope (showIn*, if_module_enabled
 * and config-path visibility), as Magento's Field::isVisible() decides them. A row whose dependencies on settings that
 * are not on the page are unmet is left out, as Magento's dependency mapper would hide it; dependencies on fields of the
 * page are kept for config.js. Groups Magento hides entirely at this scope are not added.
 *
 * The value shown is the one in effect at this scope, and only where it is safe and simple: a text field's or text
 * area's text, a select's option labels, nothing for anything else. Nothing is read for a field PlainValue does not allow: obscured,
 * password, sensitive, drawn by its own renderer, or with a backend model that changes the value when it loads.
 *
 * An Adobe Commerce role limited to some websites sees neither the value nor the way to a scope it cannot open (the
 * default; a website it does not have explicitly): the row keeps its label and its scope tag, as text.
 */
class LockedRows
{
    /** A multiselect's labels shown before "+n", like a picker's tokens on one line. */
    private const LABELS = 2;

    private const TEXT_LIMIT = 160;

    public function __construct(
        private readonly FieldFactory $fieldFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PlainValue $plainValue,
        private readonly StoreManagerInterface $storeManager,
        private readonly AdminGwsRole $gwsRole
    ) {
    }

    /**
     * @param PreparedForm $form An initialised form.
     * @param array<string, string> $values The page's field values by element id (dependency sources).
     * @return array<string, list<array>> Rows by the id of the group they belong to, each with the id of the item it
     *     goes before ('before', null for the end of the group).
     */
    public function collect(PreparedForm $form, array $values): array
    {
        // The form names its scope "stores" or "websites"; structure elements judge visibility by "store", "website".
        $scope = (string) $form->getScope();
        [$here, $wider] = match ($scope) {
            ScopeInterface::SCOPE_STORES => [
                ScopeInterface::SCOPE_STORE,
                [ScopeInterface::SCOPE_WEBSITE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT],
            ],
            ScopeInterface::SCOPE_WEBSITES => [ScopeInterface::SCOPE_WEBSITE, [ScopeConfigInterface::SCOPE_TYPE_DEFAULT]],
            default => ['', []],
        };
        if (!$wider || $this->storeManager->isSingleStoreMode()) {
            return [];
        }
        $website = $scope === ScopeInterface::SCOPE_STORES
            ? (int) $this->storeManager->getStore($form->getScopeId())->getWebsiteId()
            : (int) $form->getScopeId();

        $included = $form->getData('included_group_paths');
        $rows = [];
        foreach ($form->getGroupData() as $groupId => $group) {
            $children = array_filter((array) ($group['children'] ?? []), 'is_array');
            uasort($children, static fn (array $a, array $b): int
                => (float) ($a['sortOrder'] ?? 0) <=> (float) ($b['sortOrder'] ?? 0));
            $pending = [];
            foreach ($children as $child) {
                if (!isset($child['id'], $child['path'])) {
                    continue;
                }
                $elementId = str_replace('/', '_', $child['path'] . '/' . $child['id']);
                if (($child['_elementType'] ?? '') !== 'field') {
                    // A subgroup on the page: pending rows go before it.
                    $rows[$groupId] = [...($rows[$groupId] ?? []), ...$this->place($pending, $elementId)];
                    $pending = [];
                    continue;
                }
                $allowed = is_array($included) ? ($included[$child['path']] ?? true) : true;
                if (is_array($allowed) && !isset($allowed[$child['id']])) {
                    continue;
                }
                $field = $this->fieldFactory->create();
                $field->setData($child, $here);
                // A field on the page is never also a row.
                if ($field->isVisible() || array_key_exists($elementId, $values)) {
                    $rows[$groupId] = [...($rows[$groupId] ?? []), ...$this->place($pending, $elementId)];
                    $pending = [];
                    continue;
                }
                $row = $this->row($field, $child, $here, $wider, $form, $values, $elementId, $website);
                if ($row !== null) {
                    $pending[] = $row;
                }
            }
            if ($pending) {
                $rows[$groupId] = [...($rows[$groupId] ?? []), ...$this->place($pending, null)];
            }
        }

        return $rows;
    }

    private function place(array $rows, ?string $before): array
    {
        return array_map(static fn (array $row): array => $row + ['before' => $before], $rows);
    }

    private function row(
        Field $field,
        array $data,
        string $here,
        array $wider,
        PreparedForm $form,
        array $values,
        string $elementId,
        int $website
    ): ?array {
        $type = (string) ($data['type'] ?? 'text');
        // A payment method's "Applicable Countries" is a select of its own type.
        if ($type === 'allowspecific') {
            $type = 'select';
        }
        $frontend = ltrim((string) ($data['frontend_model'] ?? ''), '\\');
        if (in_array($type, ['hidden', 'label'], true) || ($frontend !== '' && is_a($frontend, Heading::class, true))) {
            return null;
        }
        // A row is named by its label; a field without one (a lone button) has nothing to show.
        if (trim((string) $field->getLabel()) === '') {
            return null;
        }
        $editAt = null;
        foreach ($wider as $candidate) {
            $field->setData($data, $candidate);
            if ($field->isVisible()) {
                $editAt = $candidate;
                break;
            }
        }
        if ($editAt === null) {
            return null;
        }
        // Dependencies as Magento maps them for this page: a rule on a setting that is not on the page is only
        // returned when that setting's value does not meet it.
        $field->setData($data, $here);
        $depends = [];
        foreach ($field->getDependencies('', $form->getStoreCode()) as $dependency) {
            /** @var Dependency $dependency */
            if (!array_key_exists($dependency->getId(), $values)) {
                return null;
            }
            $depends[] = [
                'id' => $dependency->getId(),
                'values' => array_map('strval', $dependency->getValues()),
                'negative' => (bool) $dependency->isNegative(),
            ];
        }
        // Through the field, as Magento's form reads it: PayPal maps a merchant country's section (payment_us/…) back
        // to the stored path (payment/…) in a plugin on getConfigPath().
        $path = (string) ($field->getConfigPath() ?: $field->getPath());
        $canOpen = $editAt === ScopeInterface::SCOPE_WEBSITE
            ? $this->gwsRole->allowsScope(ScopeInterface::SCOPE_WEBSITES, $website)
            : $this->gwsRole->allowsScope(ScopeConfigInterface::SCOPE_TYPE_DEFAULT);

        $shown = $canOpen
            ? $this->display($field, $data, $type, $frontend, $path, (string) $form->getScope(), (int) $form->getScopeId())
            : null;

        return [
            'kind' => 'locked',
            'id' => $elementId,
            'label' => (string) $field->getLabel(),
            'value' => $shown['text'] ?? null,
            // How the row is drawn: the kind of control it stands for, shown disabled ('switch' for a Yes/No select,
            // with 'on' its state where its value is read).
            'control' => ($shown['switch'] ?? false) ? 'switch'
                : (in_array($type, ['select', 'multiselect', 'textarea'], true) ? $type : 'text'),
            'on' => $shown['on'] ?? null,
            'editAt' => $editAt,
            'canOpen' => $canOpen,
            'website' => $editAt === ScopeInterface::SCOPE_WEBSITE ? $website : null,
            'websiteName' => $editAt === ScopeInterface::SCOPE_WEBSITE ? $this->websiteName($website) : '',
            'depends' => $depends,
            'dependencyHidden' => !array_reduce(
                $depends,
                static fn (bool $met, array $rule): bool => $met
                    && in_array($values[$rule['id']], $rule['values'], true) !== $rule['negative'],
                true
            ),
        ];
    }

    /** The website's name, for the lock Aside's "Change it on …"; empty when it cannot be read. */
    private function websiteName(int $website): string
    {
        try {
            return (string) $this->storeManager->getWebsite($website)->getName();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * The value in effect here as plain text, or null where none is shown; for a select whose options are Yes and
     * No, also that it is one ('switch') and whether it is on.
     *
     * @return array{text: string, switch: bool, on: ?bool}|null
     */
    private function display(
        Field $field,
        array $data,
        string $type,
        string $frontend,
        string $path,
        string $scope,
        int $scopeId
    ): ?array {
        if (!$this->plainValue->isReadable(
            $type,
            $frontend,
            (string) ($data['backend_model'] ?? ''),
            $path,
            ['text', 'textarea', 'select', 'multiselect']
        )) {
            return null;
        }
        $value = $this->scopeConfig->getValue($path, $scope, $scopeId);
        if ($value !== null && !is_scalar($value)) {
            return null;
        }
        $value = (string) $value;
        if ($type === 'text' || $type === 'textarea') {
            return ['text' => mb_strlen($value) > self::TEXT_LIMIT ? mb_substr($value, 0, self::TEXT_LIMIT - 1) . '…' : $value,
                'switch' => false, 'on' => null];
        }

        try {
            $labels = $this->labels($field->getOptions());
        } catch (Throwable) {
            return null;
        }
        $switch = $type === 'select' && ($labels === ['1' => (string) __('Yes'), '0' => (string) __('No')]
            || $labels === ['0' => (string) __('No'), '1' => (string) __('Yes')]);
        if ($value === '') {
            return ['text' => '', 'switch' => $switch, 'on' => $switch ? false : null];
        }
        $chosen = $type === 'multiselect' ? array_filter(explode(',', $value), 'strlen') : [$value];
        $names = [];
        foreach ($chosen as $option) {
            if (isset($labels[$option])) {
                $names[] = $labels[$option];
            } elseif ($type !== 'multiselect') {
                // A select whose value is not one of its options: Magento's own select would show another option.
                return null;
            }
            // A multiselect leaves out a stored value that is no longer an option, as Magento's control does (Allowed
            // Countries keeps codes such as AN and FX that the country list dropped).
        }
        $shown = array_slice($names, 0, self::LABELS);
        $more = count($names) - count($shown);

        return [
            'text' => implode(', ', $shown) . ($more > 0 ? ' +' . $more : ''),
            'switch' => $switch,
            'on' => $switch ? $value === '1' : null,
        ];
    }

    /**
     * @return array<string, string> Option labels by value, optgroups flattened.
     */
    private function labels(array $options): array
    {
        $labels = [];
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                $labels[(string) $key] = (string) $option;
            } elseif (is_array($option['value'] ?? null)) {
                $labels += $this->labels($option['value']);
            } elseif (is_scalar($option['value'] ?? null) && (string) $option['value'] !== '') {
                // An option without a value ("--Please Select--") is no value: it reads "Not set".
                $labels[(string) $option['value']] = trim(strip_tags((string) ($option['label'] ?? '')));
            }
        }

        return $labels;
    }
}
