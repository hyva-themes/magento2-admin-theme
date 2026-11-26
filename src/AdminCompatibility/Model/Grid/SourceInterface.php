<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Element\Block\ArgumentInterface;

interface SourceInterface extends ArgumentInterface
{
    public function getGrid(): array;
}
