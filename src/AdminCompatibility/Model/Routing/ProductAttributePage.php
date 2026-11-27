<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\ProductAttribute\Form;
use Hyva\AdminCompatibility\Model\ProductAttribute\FormDraft;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute as AttributeAction;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute\Edit;
use Magento\Catalog\Controller\Adminhtml\Product\Attribute\Save;
use Magento\Catalog\Model\Product\Attribute\Frontend\Inputtype\Presentation;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Config;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

class ProductAttributePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ROUTE = 'catalog/product_attribute/';
    private ?array $data = null;
    private array $flash = [];
    private bool $untranslatedDraft = false;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly AttributeFactory $attributes,
        private readonly Config $eav,
        private readonly Presentation $presentation,
        private readonly Registry $registry,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly Form $form,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly FormDraft $drafts,
        private readonly ManagerInterface $messages
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $id = $request->getParam('attribute_id');
        $draft = $request instanceof Http && $request->getParam(FormDraft::RESET) !== '1' ? $this->drafts->get($request) : null;
        $stockDraft = $this->session->getAttributeData();
        if (!$request instanceof Http || !$this->authorization->isAllowed(AttributeAction::ADMIN_RESOURCE)
            || $request->getParam('popup') || $request->getParam('isAjax') || $request->getParam('attribute')
            || $request->getParam('set') || $request->getParam('group') || $this->untranslatedDraft
            || ($stockDraft && $stockDraft !== ($draft['stock'] ?? null))
            || ($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1))
        ) {
            return false;
        }
        if ($this->data !== null) {
            return $this->data['id'] === (int) $id;
        }

        $current = $this->registry->registry('entity_attribute');
        $hiddenFields = $this->registry->registry('attribute_type_hidden_fields');
        try {
            $entity = $this->eav->getEntityType(ProductAttributeInterface::ENTITY_TYPE_CODE);
            $attribute = $this->attributes->create()->setEntityTypeId($entity->getId());
            if ($id) {
                $attribute->load($id);
                if (!$attribute->getId() || (int) $attribute->getEntityTypeId() !== (int) $entity->getId()) {
                    return false;
                }
            }
            $attribute->setFrontendInput($this->presentation->getPresentationInputType($attribute));
            $this->replaceRegistry('entity_attribute', $attribute);
            $this->registry->unregister('attribute_type_hidden_fields');

            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_product_attribute']);
            $update->load(['admin-2columns-left', 'default', 'catalog_product_attribute_edit']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $additional = json_decode((string) $attribute->getData('additional_data'), true);
            $swatch = $additional['swatch_input_type'] ?? '';
            $fields = $this->form->prepare($layout, in_array($swatch, ['visual', 'text'], true) ? 'swatch_' . $swatch : null);
            if ($fields === null) {
                return false;
            }
            if ($draft !== null && ($fields = $this->drafts->restore($fields, $draft)) === null) {
                return false;
            }

            $params = $id ? ['attribute_id' => (int) $id] : [];
            $saveParams = $params + [FormDraft::MARKER => '1'];
            $this->data = [
                'id' => (int) $id,
                'action' => $this->urls->getUrl(self::ROUTE . 'save', $saveParams),
                'continueUrl' => $this->urls->getUrl(self::ROUTE . 'save', $saveParams + ['back' => 'edit']),
                'validate' => $this->urls->getUrl(self::ROUTE . 'validate', $params),
                'reset' => $this->urls->getUrl(self::ROUTE . ($id ? 'edit' : 'new'), $params + [FormDraft::RESET => '1']),
                'deletePost' => $id && $attribute->getIsUserDefined() ? [
                    'url' => $this->urls->getUrl(self::ROUTE . 'delete', $params),
                    'label' => __('Delete Attribute'),
                    'prompt' => __('Delete this product attribute?'),
                ] : null,
            ] + $fields;
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the product attribute form.', ['exception' => $error]);
        } finally {
            $this->replaceRegistry('entity_attribute', $current);
            $this->replaceRegistry('attribute_type_hidden_fields', $hiddenFields);
        }
        return $this->data !== null;
    }

    public function beforeExecute(Edit|Save $action): void
    {
        $request = $action->getRequest();
        if ($action instanceof Edit && $request instanceof Http) {
            $stockDraft = $this->session->getAttributeData();
            $this->untranslatedDraft = $stockDraft && $stockDraft !== ($this->drafts->get($request)['stock'] ?? null);
            $this->drafts->beforeEdit($request);
            if ($this->drafts->get($request) !== null) {
                $this->flash = $this->messages->getMessages()->getItems();
            }
        }
    }

    public function afterExecute(Edit|Save $action, ResultInterface $result): ResultInterface
    {
        if ($action instanceof Save) {
            $request = $action->getRequest();
            if ($request instanceof Http) {
                $this->drafts->capture($request);
            }
        } elseif ($result instanceof Page && $this->flash && $this->data !== null) {
            $layout = $result->getLayout();
            if ($layout->getBlock('hyva.admin.product.attribute.form')) {
                $block = $layout->getMessagesBlock();
                foreach ($this->flash as $message) {
                    if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                        $block->addMessage($message);
                    }
                }
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->data;
    }

    private function replaceRegistry(string $key, mixed $value): void
    {
        $this->registry->unregister($key);
        if ($value !== null) {
            $this->registry->register($key, $value);
        }
    }
}
