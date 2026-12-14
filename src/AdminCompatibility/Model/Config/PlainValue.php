<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Backend\File;
use Magento\Config\Model\Config\Backend\Serialized;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\Value;
use ReflectionMethod;

/**
 * Whether a configuration field's stored value may be read and shown as it is, outside its own form: by the read-only
 * rows of a wider scope (LockedRows) and by value search.
 *
 * Only plain fields qualify: of the given types, without a renderer of their own, not sensitive, and whose backend
 * model (if any) does not change the value when it loads (Magento's form shows what the load step returns, which for
 * Encrypted, Serialized and others is not the stored value). The load step counts as changed when the backend model
 * or a class between it and Magento's config value declares _afterLoad() or afterLoad().
 */
class PlainValue
{
    private const UNSAFE = [Encrypted::class, Serialized::class, File::class];
    private const LOAD_STEPS = ['_afterLoad', 'afterLoad'];

    /** @var array<string, bool> By backend model class. */
    private array $loadsAsStored = [];
    private ?array $baseClasses = null;

    public function __construct(private readonly TypePool $typePool)
    {
    }

    /**
     * @param list<string> $types The field types whose values are plain enough to show.
     */
    public function isReadable(string $type, string $frontendModel, string $backendModel, string $path, array $types): bool
    {
        if (!in_array($type, $types, true) || $frontendModel !== '' || $path === '') {
            return false;
        }
        $backendModel = ltrim($backendModel, '\\');
        if ($backendModel !== '' && !$this->loadsAsStored($backendModel)) {
            return false;
        }

        return !$this->typePool->isPresent($path, TypePool::TYPE_SENSITIVE);
    }

    private function loadsAsStored(string $class): bool
    {
        if (isset($this->loadsAsStored[$class])) {
            return $this->loadsAsStored[$class];
        }
        $plain = class_exists($class);
        foreach (self::UNSAFE as $unsafe) {
            $plain = $plain && !is_a($class, $unsafe, true);
        }
        if ($plain) {
            $this->baseClasses ??= [Value::class, ...array_values(class_parents(Value::class))];
            foreach (self::LOAD_STEPS as $method) {
                if (method_exists($class, $method)
                    && !in_array((new ReflectionMethod($class, $method))->getDeclaringClass()->getName(), $this->baseClasses, true)
                ) {
                    $plain = false;
                }
            }
        }

        return $this->loadsAsStored[$class] = $plain;
    }
}
