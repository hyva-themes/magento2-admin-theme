<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Serialize\SerializerInterface;

class FallbackDiagnostics
{
    private const IDENTIFIER = '~\A[\w.\\\\-]+(?:(?:::|/)[\w.\\\\-]+)*\z~';
    private array $reasons = [];
    private array $modes = [];

    public function __construct(
        private readonly State $state,
        private readonly Http $request,
        private readonly SerializerInterface $serializer
    ) {
    }

    public function canReport(): bool
    {
        return $this->state->getMode() === State::MODE_DEVELOPER;
    }

    /** Context contains layout and component identifiers from Magento metadata. */
    public function record(string $code, array $context = []): void
    {
        if (!$this->canReport() || !$this->isIdentifier($code)) {
            return;
        }

        $context = array_filter($context, fn (mixed $value, string|int $key): bool =>
            is_string($key) && $this->isIdentifier($key) && $this->isIdentifier($value), ARRAY_FILTER_USE_BOTH);
        ksort($context);
        $action = $this->getAction();
        if (count($this->reasons[$action] ?? []) < 16) {
            $reason = ['code' => $code] + $context;
            $this->reasons[$action][$this->serializer->serialize($reason)] = $reason;
        }
    }

    public function useFallback(string $mode): void
    {
        if ($this->canReport() && in_array($mode, ['compatibility-shell', 'embedded', 'original-page', 'legacy-theme'], true)) {
            $this->modes[$this->getAction()] = $mode;
        }
    }

    public function getReport(): ?array
    {
        $action = $this->getAction();
        if (!$this->canReport() || !isset($this->modes[$action]) || !$this->isIdentifier($action)) {
            return null;
        }

        $mode = $this->modes[$action];
        $reasons = match ($mode) {
            'original-page' => [['code' => 'original-page-requested']],
            default => array_values($this->reasons[$action] ?? [['code' => 'no-native-renderer']]),
        };

        return ['route' => $action, 'mode' => $mode, 'reasons' => $reasons];
    }

    private function getAction(): string
    {
        return strtolower($this->request->getFullActionName());
    }

    private function isIdentifier(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 180 && preg_match(self::IDENTIFIER, $value) === 1;
    }
}
