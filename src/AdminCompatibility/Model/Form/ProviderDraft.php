<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\App\Request\DataPersistor;

class ProviderDraft
{
    private ?array $cleared = null;

    public function prepare(callable $translate): ?array
    {
        if ($this->cleared !== null) {
            return $translate();
        }
        $this->cleared = [];
        $prepared = null;
        try {
            $prepared = $translate();
            return $prepared;
        } finally {
            $cleared = $this->cleared;
            $this->cleared = null;
            if ($prepared === null) {
                foreach ($cleared as $key => [$persistor, $value]) {
                    $persistor->set($key, $value);
                }
            }
        }
    }

    public function beforeClear(DataPersistor $subject, mixed $key): void
    {
        if ($this->cleared === null || !is_string($key) || isset($this->cleared[$key])) {
            return;
        }
        // Magento providers can consume pending input while preparing data for the form.
        $value = $subject->get($key);
        if ($value !== null) {
            $this->cleared[$key] = [$subject, $value];
        }
    }
}
