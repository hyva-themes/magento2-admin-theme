<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class OriginalToolbarActions
{
    public function __construct(
        private readonly ButtonProviderFactory $providers,
        private readonly AuthorizationInterface $authorization,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(array $buttons, array $core, string $namespace): ?array
    {
        $original = [];
        foreach ($buttons as $name => $provider) {
            if (isset($core[$name]) && $core[$name] === $provider) {
                continue;
            }
            if (isset($core[$name]) || !is_string($provider) || !is_a($provider, ButtonProviderInterface::class, true)) {
                $this->diagnostics->record('form-toolbar-button-unsupported', [
                    'component' => $namespace, 'button' => $name, 'class' => $provider,
                ]);
                return null;
            }

            $button = $this->providers->create($provider)->getButtonData();
            $resource = $button['aclResource'] ?? null;
            $label = $button['label'] ?? null;
            if (!$button || !empty($button['disabled'])
                || (is_string($resource) && !$this->authorization->isAllowed($resource))
            ) {
                continue;
            }
            if (($resource !== null && !is_string($resource))
                || (!is_string($label) && !$label instanceof Phrase) || trim((string) $label) === ''
            ) {
                $this->diagnostics->record('form-toolbar-button-unsupported', [
                    'component' => $namespace, 'button' => $name, 'class' => $provider,
                ]);
                return null;
            }
            $original[$name] = (string) $label;
        }

        return $original;
    }
}
