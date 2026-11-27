<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Backend\Model\Auth\Session;
use Magento\Config\Model\Config\Backend\Baseurl;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\OrderCancellation\Model\Config\Backend\Reasons;
use Magento\Securitytxt\Model\Config\Backend\SecureUrl;
use Magento\Framework\Serialize\Serializer\Serialize;

class SectionDraft
{
    public const FLOW = 'hyva_admin_config_flow';
    public const PROOF = 'hyva_admin_config_proof';
    public const DISCARD = 'hyva_admin_config_discard';

    private const SESSION_KEY = 'hyva_admin_config_drafts';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly DataPersistorInterface $data,
        private readonly ResourceConnection $resources,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly array $sections = []
    ) {
    }

    public function supports(string $section): bool
    {
        return isset($this->sections[$section]);
    }

    public function flow(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) ? $value : null;
    }

    public function accepts(array $section, string $flow, mixed $proof): bool
    {
        return $this->supportsForm($section) && is_string($proof)
            && hash_equals($this->sign($section, $flow), $proof);
    }

    public function prepare(array $section, mixed $candidate, mixed $discard): array
    {
        if (!$this->supportsForm($section)) {
            return $section;
        }
        $flow = $this->flow($candidate) ?? bin2hex(random_bytes(16));
        $key = $this->sign($section, $flow);
        $section['draftQuery'] = [self::FLOW => $flow, self::PROOF => $key];
        $draft = $this->drafts()[$key] ?? null;
        if ($draft === null) {
            return $section;
        }

        $reset = $this->sign($section, $flow, $draft['revision']);
        $changes = $draft['fields'];
        if ((is_string($discard) && hash_equals($reset, $discard))
            || $draft['snapshot'] !== $this->snapshot($section)
            || ($groups = $this->restore($section['id'], $section['groups'], $changes)) === null || $changes
        ) {
            $this->clear($section, $flow);
            return $section;
        }

        $section['groups'] = $groups;
        $section['discardQuery'] = [self::FLOW => $flow, self::DISCARD => $reset];
        return $section;
    }

    public function capture(array $section, array $groups): ?array
    {
        $fields = iterator_to_array($this->fields($section['groups']));
        $changes = [];
        $submitted = $this->submitted($groups, $section['id']);
        if ($submitted === null) {
            return null;
        }
        foreach ($submitted as $path => $value) {
            $field = $fields[$path] ?? [];
            // PHP parses Magento's [value]_disabled input as an empty value.
            if (!empty($field['multiselectDisabledMarker']) && count($value) === 2
                && ($value['inherit'] ?? null) === '1' && ($value['value'] ?? null) === ''
            ) {
                $value = ['inherit' => '1'];
            }
            if ($section['id'] === 'sales' && $value === ['inherit' => '1'] && !empty($field['inherit'])
                && !$field['disabled'] && !$field['readonly'] && $field['canInherit'] && !$field['inheritDisabled']
                && $this->hasPreparedNames('sales', $field, $path)
            ) {
                continue;
            }
            if ($section['id'] === 'currency' && in_array($field['type'] ?? null, ['password', 'time'], true)) {
                if (!$this->unchangedCurrencyControl($field, $path, $value)) {
                    return null;
                }
                continue;
            }
            if (!$this->isPreparedField($section['id'], $field, $path) || !$this->isValid($field, $value)) {
                return null;
            }
            $changed = isset($value['inherit']) ? !$field['inherit']
                : $field['inherit'] || !$this->matchesValue($field, $value['value']);
            if (!$changed) {
                continue;
            }
            if (!$this->supportsField($section['id'], $field, $path)) {
                return null;
            }
            $changes[$path] = $value;
        }

        return $changes;
    }

    public function isRejection(array $section, array $changes, string $path, string $backend): bool
    {
        $prefix = $section['id'] . '/';
        if (!str_starts_with($path, $prefix)
            || ($this->sections[$section['id']][substr($path, strlen($prefix))] ?? null) !== $backend
        ) {
            return false;
        }
        if ($backend === Reasons::class) {
            return ($changes[$path]['value'] ?? null) === ['__empty' => ''];
        }
        return $section['id'] === 'currency' ? $changes !== [] : isset($changes[$path]['value']);
    }

    public function snapshot(array $section): string
    {
        $db = $this->resources->getConnection();
        $paths = array_keys(iterator_to_array($this->fields($section['groups'])));
        $rows = $db->fetchPairs($db->select()->from($this->resources->getTableName('core_config_data'), ['path', 'value'])
            ->where('scope = ?', $section['scope'])->where('scope_id = ?', $section['scopeId'])
            ->where('path IN (?)', $paths)->order('path'));
        return hash('sha256', $this->serializer->serialize($rows));
    }

    public function remember(array $section, string $flow, array $fields, string $snapshot): void
    {
        $drafts = $this->drafts();
        $key = $this->sign($section, $flow);
        unset($drafts[$key]);
        $drafts[$key] = [
            'revision' => bin2hex(random_bytes(16)),
            'fields' => $fields,
            'snapshot' => $snapshot,
        ];
        $this->data->set(self::SESSION_KEY, array_slice($drafts, -6, null, true));
    }

    public function clear(array $section, string $flow): void
    {
        $drafts = $this->drafts();
        $key = $this->sign($section, $flow);
        if (isset($drafts[$key])) {
            unset($drafts[$key]);
            $this->data->set(self::SESSION_KEY, $drafts);
        }
    }

    private function submitted(array $groups, string $prefix): ?array
    {
        $result = [];
        foreach ($groups as $group => $entry) {
            if (!$this->isSegment($group) || !is_array($entry) || array_diff(array_keys($entry), ['fields', 'groups'])) {
                return null;
            }
            $fields = $entry['fields'] ?? [];
            $nested = $entry['groups'] ?? [];
            if (!is_array($fields) || !is_array($nested)) {
                return null;
            }
            $path = $prefix . '/' . $group;
            foreach ($fields as $id => $field) {
                if (!$this->isSegment($id) || !is_array($field)) {
                    return null;
                }
                $result[$path . '/' . $id] = $field;
            }
            if ($nested && ($children = $this->submitted($nested, $path)) === null) {
                return null;
            }
            if ($nested) {
                $result += $children;
            }
        }

        return $result;
    }

    private function isSegment(mixed $segment): bool
    {
        return is_string($segment) && preg_match('/\A[a-zA-Z0-9_]+\z/', $segment);
    }

    private function fields(array $groups): iterable
    {
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if ($item['kind'] === 'group') {
                    yield from $this->fields([$item]);
                } else {
                    yield $item['configPath'] => $item;
                }
            }
        }
    }

    private function supportsField(string $section, array $field, string $path): bool
    {
        $relative = substr($path, strlen($section) + 1);
        $allowed = $this->sections[$section][$relative] ?? null;
        return $allowed !== null && ($field['backendModel'] ?? null) === $allowed
            && $this->isPreparedField($section, $field, $path);
    }

    private function isPreparedField(string $section, array $field, string $path): bool
    {
        if (!$field || $field['disabled'] || $field['readonly'] || !$this->hasPreparedNames($section, $field, $path)) {
            return false;
        }
        if ($path === 'sales/cancellation/reasons') {
            return $field['type'] === 'rows' && $field['backendModel'] === Reasons::class
                && ($field['controlBlock'] ?? null) === 'rows' && array_keys($field['columns']) === ['description']
                && $field['columns']['description']['options'] === null
                && $field['columns']['description']['validation'] === ['required-entry'];
        }
        return in_array($field['type'], ['select', 'multiselect', 'text', 'textarea'], true) && !isset($field['controlBlock']);
    }

    private function unchangedCurrencyControl(array $field, string $path, array $payload): bool
    {
        if ($field['disabled'] || $field['readonly'] || !$this->hasPreparedNames('currency', $field, $path)) {
            return false;
        }
        if ($payload === ['inherit' => '1']) {
            return $field['inherit'] && $field['canInherit'] && !$field['inheritDisabled'];
        }
        if ($field['inherit']) {
            return false;
        }

        if ($field['type'] === 'password') {
            return $field['backendModel'] === Encrypted::class && !isset($field['controlBlock'])
                && preg_match('/\A\**\z/', (string) $field['value'])
                && $payload === ['value' => (string) $field['value']];
        }

        return $path === 'currency/import/time' && ($field['controlBlock'] ?? null) === 'time'
            && $payload === ['value' => array_map(static fn ($part): string => sprintf('%02d', (int) $part), $field['value'])];
    }

    private function hasPreparedNames(string $section, array $field, string $path): bool
    {
        $segments = explode('/', substr($path, strlen($section) + 1));
        $id = array_pop($segments);
        $name = 'groups[' . implode('][groups][', $segments) . '][fields][' . $id . ']';
        $valueName = $name . '[value]' . (in_array($field['type'], ['multiselect', 'time'], true) ? '[]' : '');
        return $field['name'] === $valueName && $field['inheritName'] === $name . '[inherit]';
    }

    private function isValid(array $field, array $payload): bool
    {
        if ($payload === ['inherit' => '1']) {
            return $field['canInherit'] && !$field['inheritDisabled'];
        }

        if (array_keys($payload) !== ['value']) {
            return false;
        }
        $value = $payload['value'];
        if ($field['type'] === 'rows') {
            return $this->validReasonRows($value);
        }
        if ($field['type'] === 'multiselect') {
            if ($value === '' || $value === []) {
                return $field['canBeEmpty']
                    || ($value === '' && !$field['required'] && !empty($field['multiselectDisabledMarker']));
            }
            if (!is_array($value) || !array_is_list($value)) {
                return false;
            }
            $choices = $this->choices($field);
            foreach ($value as $choice) {
                if (!is_string($choice) || !in_array($choice, $choices, true)) {
                    return false;
                }
            }
            return count($value) === count(array_unique($value));
        }
        if (!is_string($value) || strlen($value) > 16384) {
            return false;
        }
        $backend = $field['backendModel'];
        if (in_array($backend, [SecureUrl::class, Baseurl::class], true) && $value !== '') {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
            $url = parse_url($value);
            if ($url === false || isset($url['user']) || isset($url['pass'])
                || ($backend === Baseurl::class && (isset($url['query']) || isset($url['fragment'])
                    || preg_match('/[@\x00-\x1f\x7f]/', $value)))
            ) {
                return false;
            }
        }
        return $field['type'] !== 'select' || in_array($value, $this->choices($field), true);
    }

    private function validReasonRows(mixed $value): bool
    {
        if (!is_array($value) || ($value['__empty'] ?? null) !== '') {
            return false;
        }
        unset($value['__empty']);
        foreach ($value as $id => $row) {
            if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $id) || !is_array($row)
                || array_keys($row) !== ['description'] || !is_string($row['description'])
                || trim($row['description']) === '' || strlen($row['description']) > 16384
            ) {
                return false;
            }
        }
        return true;
    }

    private function choices(array $field): array
    {
        return array_map('strval', array_column(array_filter($field['options'], static fn (mixed $option): bool =>
            is_array($option) && empty($option['disabled']) && empty($option['attributes']['disabled'])
            && is_scalar($option['value'] ?? null)), 'value'));
    }

    private function matchesValue(array $field, string|array $value): bool
    {
        if ($field['type'] === 'rows') {
            unset($value['__empty']);
            return $value === $field['rows'];
        }
        if ($field['type'] !== 'multiselect') {
            return $value === (string) $field['value'];
        }

        $current = is_array($field['value']) ? $field['value'] : explode(',', (string) $field['value']);
        $current = array_filter($current, static fn ($selected): bool => $selected !== '');
        $submitted = $value === '' ? [] : $value;
        return !array_diff($current, $submitted) && !array_diff($submitted, $current);
    }

    private function supportsForm(array $section): bool
    {
        if (!$this->supports($section['id'])) {
            return false;
        }
        if (!in_array($section['id'], ['currency', 'sales'], true)) {
            return true;
        }
        $scoped = $section['scopeId'] > 0
            && in_array($section['scope'], [PreparedForm::SCOPE_WEBSITES, PreparedForm::SCOPE_STORES], true);
        if ($section['id'] === 'currency') {
            return $scoped || ($section['scope'] === PreparedForm::SCOPE_DEFAULT && $section['scopeId'] === 0);
        }
        if (!$scoped) {
            return false;
        }

        $fields = iterator_to_array($this->fields($section['groups']));
        $reasons = 'sales/cancellation/reasons';
        return $this->supportsField('sales', $fields[$reasons] ?? [], $reasons);
    }

    private function restore(string $section, array $groups, array &$changes): ?array
    {
        foreach ($groups as &$group) {
            foreach ($group['items'] as &$field) {
                if ($field['kind'] === 'group') {
                    $field = $this->restore($section, [$field], $changes)[0] ?? null;
                    if ($field === null) {
                        return null;
                    }
                } elseif (isset($changes[$field['configPath']])) {
                    $value = $changes[$field['configPath']];
                    if (!$this->supportsField($section, $field, $field['configPath']) || !$this->isValid($field, $value)) {
                        return null;
                    }
                    $field['inherit'] = isset($value['inherit']);
                    $field['value'] = $value['value'] ?? $field['value'];
                    if ($field['type'] === 'rows' && !$field['inherit']) {
                        $field['rows'] = array_diff_key($value['value'], ['__empty' => true]);
                    }
                    unset($changes[$field['configPath']]);
                }
            }
            unset($field);
        }
        unset($group);

        return $groups;
    }

    private function drafts(): array
    {
        return (array) $this->data->get(self::SESSION_KEY);
    }

    private function sign(array $section, string $flow, string $revision = ''): string
    {
        return $this->encryptor->hash(implode(':', [
            self::SESSION_KEY, $section['id'], $section['scope'], $section['scopeId'], $flow, $revision,
            $this->session->getUser()?->getId(), $this->formKey->getFormKey(),
        ]));
    }
}
