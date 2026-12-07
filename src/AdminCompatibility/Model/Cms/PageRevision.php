<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Form\EditRevisionToken;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class PageRevision
{
    public const FIELD = 'hyva_admin_cms_page_revision';

    public function __construct(
        private readonly EditRevisionToken $tokens,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function issue(string $flow, array $groups): string
    {
        $values = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                $values[$field['name']] = $this->tokens->fingerprint($this->controlValue($field));
            }
        }
        return $this->tokens->issue(['context' => $flow, 'fields' => $values]);
    }

    public function read(string $flow, mixed $token): ?array
    {
        $data = $this->tokens->read($token);
        return ($data['context'] ?? null) === $flow && is_array($data['fields'] ?? null) ? $data['fields'] : null;
    }

    public function merge(array $baseline, array $groups, array $submitted, array &$post): array
    {
        $conflicts = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                $name = $field['name'];
                if (!isset($baseline[$name]) || !array_key_exists($name, $submitted)) {
                    continue;
                }
                $current = $this->tokens->fingerprint($this->controlValue($field));
                if ($baseline[$name] === $current) {
                    continue;
                }
                $attempt = $this->tokens->fingerprint($submitted[$name]);
                if ($attempt === $baseline[$name]) {
                    $post[$name] = $this->submittedValue($field);
                } elseif ($attempt !== $current) {
                    $conflicts[] = $field['label'];
                }
            }
        }
        return $conflicts;
    }

    private function submittedValue(array $field): mixed
    {
        $value = $this->controlValue($field);
        if ($field['type'] !== 'date' || $value === '') {
            return $value;
        }
        return $this->timezone->formatDateTime(
            new \DateTimeImmutable($value, new \DateTimeZone('UTC')),
            \IntlDateFormatter::SHORT,
            \IntlDateFormatter::NONE,
            null,
            'UTC',
            $this->timezone->getDateFormatWithLongYear()
        );
    }

    private function controlValue(array $field): mixed
    {
        if ($field['type'] !== 'checkbox') {
            return $field['value'];
        }
        $map = $field['valueMap'];
        return (string) $field['value'] === (string) $map['true'] ? (string) $map['true'] : (string) $map['false'];
    }
}
