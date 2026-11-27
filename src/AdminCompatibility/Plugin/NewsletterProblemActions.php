<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\NewsletterProblems;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\View;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Newsletter\Controller\Adminhtml\Problem\Grid;

class NewsletterProblemActions
{
    private const MESSAGE_GROUP = NewsletterProblems::SUBMISSION;

    private bool $redirect = false;
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly RedirectFactory $redirects,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Grid $controller, callable $proceed)
    {
        if (!$this->request->isPost() || $this->request->getPostValue(NewsletterProblems::SUBMISSION) !== '1') {
            return $proceed();
        }
        $ids = $this->request->getPostValue('problem');
        $unsubscribe = $this->request->getPostValue('_unsubscribe');
        $delete = $this->request->getPostValue('_delete');
        if ((!is_array($ids) || !$ids || !array_is_list($ids)
                || array_filter($ids, static fn (mixed $id): bool => !is_string($id) || !preg_match('/\A[1-9]\d{0,9}\z/', $id)))
            || !(($unsubscribe === '1' && $delete === null) || ($delete === '1' && $unsubscribe === null))
        ) {
            $this->messages->addErrorMessage(__('Select the problem reports and one action.'), self::MESSAGE_GROUP);
        } else {
            $this->request->setParams(['problem' => $ids, '_unsubscribe' => $unsubscribe ?? '', '_delete' => $delete ?? '']);
            $this->redirect = true;
            try {
                $proceed();
            } finally {
                $this->redirect = false;
                $this->messages->addMessages($this->pendingMessages, self::MESSAGE_GROUP);
                $this->pendingMessages = [];
            }
        }

        return $this->redirects->create()->setPath('newsletter/problem/index');
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->redirect) {
            // The stock fragment drains the default group before rendering.
            $this->pendingMessages = $this->messages->getMessages(true)->getItems();
        }
    }

    public function aroundRenderLayout(View $view, callable $proceed, $output = '')
    {
        if ($this->redirect) {
            return $view;
        }
        if ($this->request->getFullActionName() === 'newsletter_problem_index' && $this->request->isGet()
            && !$this->request->getQuery('ajax')
        ) {
            $view->getLayout()->getMessagesBlock()->addMessages($this->messages->getMessages(true, self::MESSAGE_GROUP));
        }

        return $proceed($output);
    }
}
