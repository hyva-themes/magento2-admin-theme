<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Customer\Controller\Adminhtml\Index\Edit;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

class CustomerActivityAccess
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly PageFactory $pages,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(Edit $subject, callable $proceed): ResultInterface|ResponseInterface
    {
        $request = $subject->getRequest();
        $views = [$request->getParam(Activity::VIEW)];
        if ($request->getParam('active_tab') === 'review' && $this->currentTheme->isSwitchedOn()) {
            $views[] = Activity::REVIEWS;
        }
        foreach ($views as $view) {
            $resource = is_string($view) ? (Activity::RESOURCES[$view] ?? null) : null;
            if ($resource && !$this->authorization->isAllowed($resource)) {
                return $this->pages->create(true)
                    ->addHandle(['default', 'adminhtml_denied'])
                    ->setStatusHeader(403, '1.1', 'Forbidden');
            }
        }

        return $proceed();
    }
}
