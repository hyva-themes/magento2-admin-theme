<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

final class OptionalContent implements ArgumentInterface
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function render(AbstractBlock $form, string $alias): string
    {
        $layout = $form->getLayout();
        $name = $layout->getChildName($form->getNameInLayout(), $alias);
        $content = '';
        foreach ($name ? $layout->getChildNames($name) : [] as $child) {
            try {
                $content .= $layout->renderElement($child);
            } catch (\Throwable $error) {
                $this->logger->debug('Optional admin form content is unavailable.', [
                    'slot' => $name, 'block' => $child, 'errorType' => $error::class,
                ]);
            }
        }
        return $content;
    }
}
