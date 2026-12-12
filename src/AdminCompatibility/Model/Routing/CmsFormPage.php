<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Cms\EditDraft;
use Hyva\AdminCompatibility\Model\Cms\Form;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Value;
use Magento\Cms\Controller\Adminhtml\Block\Edit as BlockEdit;
use Magento\Cms\Controller\Adminhtml\Page\Edit as PageEdit;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class CmsFormPage implements RouteCapabilityInterface, PageHooksInterface
{
    private bool $checked = false;
    private ?array $prepared = null;
    private array $messages = [];

    public function __construct(
        private readonly Form $form,
        private readonly AuthorizationInterface $authorization,
        private readonly DataPersistorInterface $data,
        private readonly EditDraft $draft,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $kind = CmsFrame::kind($request);
        if ($kind === null || $request->getParam('isAjax') || CmsFrame::isRequested($request)
            || !$this->authorization->isAllowed($kind === 'page' ? PageEdit::ADMIN_RESOURCE : BlockEdit::ADMIN_RESOURCE)
        ) {
            return false;
        }

        $idField = $kind . '_id';
        $id = $request->getParam($idField);
        if ($id !== null && Value::id($id) === null) {
            return false;
        }
        if (!$this->checked) {
            $this->checked = true;
            $this->messages = $this->messageManager->getMessages()->getItems();
            $key = 'cms_' . $kind;
            $context = $this->draft->enter($this->request, $kind, (int) $id);
            $stock = $this->data->get($key);
            $matches = !$context['owned'] && is_array($stock) && $stock && (int) ($stock[$idField] ?? 0) === (int) $id;
            try {
                if ($stock) {
                    $this->data->clear($key);
                }
                $editor = $this->form->prepare(
                    $kind,
                    (int) $id,
                    $matches ? $stock : $context['values'],
                    $context['pageRevision'] === null ? $context['flow'] : null
                );
                if ($editor !== null) {
                    $this->prepared = $this->draft->decorate($kind, (int) $id, $editor, $context);
                }
            } catch (NoSuchEntityException) {
                return false;
            } catch (\Throwable $error) {
                $this->diagnostics->record('form-preparation-failed', [
                    'component' => 'cms_' . $kind . '_form',
                ]);
                $this->logger->warning('Hyvä Admin could not prepare the CMS form.', ['exception' => $error]);
            } finally {
                if ($stock && (!$matches || $this->prepared === null)) {
                    $this->data->set($key, $stock);
                }
            }
        }

        return $this->prepared !== null && $this->prepared['kind'] === $kind && $this->prepared['id'] === (int) $id;
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($isView || CmsFrame::kind($this->request) === null || CmsFrame::isRequested($this->request)) {
            return null;
        }
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return null;
    }

    public function afterCreate(PageFactory $factory, Page $result): Page
    {
        if (!$this->messages || $this->prepared === null || CmsFrame::kind($this->request) === null) {
            return $result;
        }
        $layout = $result->getLayout();
        if (!$layout->getBlock('hyva.admin.cms.editor')) {
            return $result;
        }
        $messages = $layout->getMessagesBlock();
        foreach ($this->messages as $message) {
            if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                $messages->addMessage($message);
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
