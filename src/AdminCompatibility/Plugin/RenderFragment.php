<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\FragmentResponse;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Page;

/**
 * Answers a script's fragment request (a GET with one of the configured headers set to "fragment") with only the
 * named block of the page instead of the whole page. The headers and blocks are listed in di.xml.
 */
class RenderFragment
{
    /**
     * @param array<string, string> $fragmentBlocks request header => block name in the page layout
     */
    public function __construct(
        private readonly FragmentResponse $fragments,
        private readonly array $fragmentBlocks = []
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if ($response instanceof HttpInterface) {
            foreach ($this->fragmentBlocks as $header => $block) {
                if ($this->fragments->isRequested($header) && ($element = $page->getLayout()->getBlock($block))) {
                    if ($element->getData('fragment_parent')) {
                        $block = $element->getParentBlock()->getNameInLayout();
                    }
                    return $this->fragments->render($page, $response, $block, $header);
                }
            }
        }

        return $proceed($response);
    }
}
