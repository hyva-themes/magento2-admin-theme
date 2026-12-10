<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Form\DiscoveredForm;
use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Layout;

class ReplaceDiscoveredComponents implements ObserverInterface
{
    public function __construct(
        private readonly DiscoveredListing $listing,
        private readonly DiscoveredForm $form
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');
        if (!$layout instanceof Layout) {
            return;
        }
        $replacedForm = $this->form->placeAtOriginalPosition($layout) ? [] : $this->form->getReplacedElements($layout);
        foreach ($this->listing->getNativeCompanions($layout) as $name => $alias) {
            $move = $layout->getNode()->addChild('move');
            $move->addAttribute('element', $name);
            $move->addAttribute('destination', 'hyva.admin.grid');
            $move->addAttribute('as', $alias);
        }
        foreach ([...$this->listing->getReplacedElements($layout), ...$replacedForm] as $name) {
            $reference = $layout->getNode()->addChild('referenceBlock');
            $reference->addAttribute('name', $name);
            $reference->addAttribute('remove', 'true');
        }
        foreach ($this->form->getRetainedElements($layout) as $name) {
            $reference = $layout->getNode()->addChild('referenceBlock');
            $reference->addAttribute('name', $name);
            $reference->addAttribute('class', Text::class);
            $reference->addAttribute('display', 'false');
        }
    }
}
