<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model;

use InvalidArgumentException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class ViewModelRegistry
{
    public function __construct(private readonly ObjectManagerInterface $objectManager)
    {
    }

    /**
     * @template T of ArgumentInterface
     * @param class-string<T> $viewModelClass
     * @return T
     */
    public function require(string $viewModelClass): ArgumentInterface
    {
        $viewModel = $this->objectManager->get($viewModelClass);
        if (!$viewModel instanceof ArgumentInterface) {
            throw new InvalidArgumentException($viewModelClass . ' must implement ' . ArgumentInterface::class);
        }

        return $viewModel;
    }
}
