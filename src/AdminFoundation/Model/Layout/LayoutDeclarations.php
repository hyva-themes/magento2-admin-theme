<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\App\Cache\Type\Layout;
use Magento\Framework\Url\ScopeResolverInterface;
use Magento\Framework\View\Model\Layout\Merge;

class LayoutDeclarations
{
    private const CACHE_KEY = 'HYVA_ADMIN_LAYOUT_DECLARATIONS_';

    private array $declarations = [];

    public function __construct(
        private readonly Layout $cache,
        private readonly ScopeResolverInterface $scopes
    ) {
    }

    /**
     * @return array<string, string[]>
     */
    public function pageLayouts(Merge $update): array
    {
        return $this->load($update)['layouts'];
    }

    /**
     * @return string[]
     */
    public function replacementHandles(Merge $update): array
    {
        return $this->load($update)['replacements'];
    }

    private function load(Merge $update): array
    {
        $key = self::CACHE_KEY . $update->getTheme()->getId() . '_' . $this->scopes->getScope()->getId();
        return $this->declarations[$key] ??= $this->read($update, $key);
    }

    private function read(Merge $update, string $key): array
    {
        $cached = $this->cache->load($key);
        $data = is_string($cached) ? json_decode($cached, true) : null;
        if (is_array($data) && isset($data['layouts'], $data['replacements'])) {
            return $data;
        }

        $layouts = [];
        $replacements = [];
        foreach ($update->getFileLayoutUpdatesXml()->children() as $declaration) {
            $id = (string) $declaration['id'];
            if ($declaration->getName() === 'handle' && isset($declaration['layout'])) {
                $layouts[$id][] = (string) $declaration['layout'];
            }
            foreach ($declaration->update as $include) {
                if ((string) $include['handle'] === HyvaHandles::REPLACEMENT_CONTENT) {
                    $replacements[$id] = $id;
                }
            }
        }
        $data = ['layouts' => $layouts, 'replacements' => array_values($replacements)];
        $this->cache->save(json_encode($data, JSON_THROW_ON_ERROR), $key);

        return $data;
    }
}
