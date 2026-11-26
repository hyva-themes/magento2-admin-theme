<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Api;

use Magento\Framework\View\Element\Block\ArgumentInterface;

interface MediaGalleryActionsProviderInterface extends ArgumentInterface
{
    public function getUrls(string $folder, array $roots): array;

    public function usesRecoverableDeletion(): bool;
}
