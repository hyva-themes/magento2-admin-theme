<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Psr\Log\LoggerInterface;

/**
 * The allow-list of user settings codes. A module registers its own in di.xml:
 *
 *     <type name="Hyva\AdminShell\Model\UserSettings\CodeRegistry">
 *         <arguments>
 *             <argument name="codes" xsi:type="array">
 *                 <item name="vendor_feature" xsi:type="array">
 *                     <item name="maxSize" xsi:type="number">8192</item>
 *                     <item name="inline" xsi:type="boolean">true</item>
 *                     <item name="sanitiser" xsi:type="object">Vendor\Module\Model\FeatureSanitiser</item>
 *                 </item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * Optional fields: maxSize (bytes of stored JSON, default 16 KB, at most 1 MB), inline (default false; ignored above
 * 64 KB), client (default true: readable and writable through the endpoint), aclResource and sanitiser (an
 * UserSettingSanitiserInterface). Remove a code with xsi:type="null". A definition that can't work is left out
 * with a warning in the log.
 */
class CodeRegistry
{
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';
    public const DEFAULT_MAX_SIZE = 16384;
    public const MAX_SIZE = 1048576;
    public const INLINE_MAX_SIZE = 65536;

    /** @var array<string, CodeDefinition>|null */
    private ?array $definitions = null;

    /**
     * @param array<string, array<string, mixed>|null> $codes
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly array $codes = []
    ) {
    }

    public function get(string $code): ?CodeDefinition
    {
        return $this->getAll()[$code] ?? null;
    }

    /**
     * @return array<string, CodeDefinition>
     */
    public function getAll(): array
    {
        if ($this->definitions === null) {
            $this->definitions = [];
            foreach ($this->codes as $code => $definition) {
                if ($definition === null) {
                    continue;
                }
                $built = $this->build((string) $code, $definition);
                if ($built !== null) {
                    $this->definitions[$built->code] = $built;
                }
            }
        }

        return $this->definitions;
    }

    private function build(string $code, mixed $definition): ?CodeDefinition
    {
        $sanitiser = is_array($definition) ? ($definition['sanitiser'] ?? null) : null;
        $maxSize = is_array($definition) ? (int) ($definition['maxSize'] ?? self::DEFAULT_MAX_SIZE) : 0;
        $problem = !preg_match(self::CODE_PATTERN, $code) ? 'the code must be lowercase letters, digits and _'
            : (!is_array($definition) ? 'the definition must be an array'
            : ($maxSize < 2 || $maxSize > self::MAX_SIZE ? 'maxSize must be between 2 and ' . self::MAX_SIZE
            : ($sanitiser !== null && !$sanitiser instanceof UserSettingSanitiserInterface
                ? 'the sanitiser must implement ' . UserSettingSanitiserInterface::class : '')));
        if ($problem !== '') {
            $this->logger->warning(sprintf('Hyvä Admin user settings code "%s" left out: %s.', $code, $problem));
            return null;
        }
        $acl = $definition['aclResource'] ?? null;

        return new CodeDefinition(
            $code,
            $maxSize,
            (bool) ($definition['inline'] ?? false) && $maxSize <= self::INLINE_MAX_SIZE,
            (bool) ($definition['client'] ?? true),
            is_string($acl) && $acl !== '' ? $acl : null,
            $sanitiser
        );
    }
}
