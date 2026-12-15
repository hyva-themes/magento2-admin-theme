<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Store\FormDraft;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\System\Store\Edit as StoreEdit;
use Magento\Backend\Block\System\Store\Edit\Form as StoreForm;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Controller\Adminhtml\System\Store as StoreController;
use Magento\Backend\Controller\Adminhtml\System\Store\EditStore;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Registry;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\Website;
use Psr\Log\LoggerInterface;

class StoreFormPage implements RouteCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    public const EDIT_ACTION = 'adminhtml_system_store_editstore';

    private const TYPES = [
        'website' => [Website::class, StoreForm\Website::class, 'website_id', 'deleteWebsite'],
        'group' => [Group::class, StoreForm\Group::class, 'group_id', 'deleteGroup'],
        'store' => [Store::class, StoreForm\Store::class, 'store_id', 'deleteStore'],
    ];

    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly LayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly LoggerInterface $logger,
        private readonly FormDraft $drafts
    ) {
    }

    public function beforeCreate(PageFactory $factory): void
    {
        if (strtolower($this->request->getFullActionName()) === self::EDIT_ACTION && $this->registry->registry('store_data')) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$this->authorization->isAllowed(StoreController::ADMIN_RESOURCE) || $request->getParam('isAjax')) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $type = $this->registry->registry('store_type');
        $action = $this->registry->registry('store_action');
        $model = $this->registry->registry('store_data');
        if (!is_string($type) || !isset(self::TYPES[$type]) || !in_array($action, ['add', 'edit'], true)) {
            return false;
        }
        [$modelClass, $blockClass, $idField, $deleteAction] = self::TYPES[$type];
        $post = $this->registry->registry('store_post_data');
        $pending = $this->drafts->trusted($post);
        if ($post && !$pending) {
            return false;
        }
        $requestedId = $request->getParam($idField);
        $id = $model instanceof $modelClass ? (int) $model->getId() : 0;
        $sameScope = $pending && $pending['type'] === $type && $pending['action'] === $action && $pending['id'] === $id;
        if ($pending && !$sameScope) {
            $this->registry->unregister('store_post_data');
        }
        if (!$model instanceof $modelClass || $model->isReadOnly()
            || ($action === 'add' && ($model->getId() || $requestedId !== null))
            || ($action === 'edit' && ((!is_string($requestedId) && !is_int($requestedId))
                || !ctype_digit((string) $requestedId) || (int) $requestedId <= 0 || (int) $requestedId !== (int) $model->getId()))
        ) {
            return false;
        }

        $discard = in_array($request->getParam(FormDraft::DISCARD), ['1', 1], true);
        if ($discard) {
            $this->drafts->clear($type, $action, $id);
        }
        $draft = $discard ? null : ($sameScope ? $pending : $this->drafts->get($type, $action, $id));
        if ($sameScope) {
            $this->registry->unregister('store_post_data');
        }
        try {
            $block = $this->layouts->create()->createBlock($blockClass, 'hyva.admin.stock.store.form');
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof Form || $form->getMethod() !== 'post' || $model->isReadOnly()
                || $form->getAction() !== $block->getUrl('adminhtml/system_store/save')
            ) {
                return false;
            }
            $form->addField(FormDraft::PROOF, 'hidden', [
                'name' => FormDraft::PROOF,
                'value' => $this->drafts->proof($type, $action, $id),
            ]);
            $data = $this->fields->translate($form);
            if ($data !== null && $draft) {
                $data = $this->drafts->restore($data, $draft);
            }
            if ($data === null) {
                return false;
            }

            [$saveLabel, $deleteLabel] = match ($type) {
                'website' => [__('Save Website'), __('Delete Website')],
                'group' => [__('Save Store'), __('Delete Store')],
                'store' => [__('Save Store View'), __('Delete Store View')],
            };
            [$route, $params] = $this->drafts->entry($type, $action, $id);
            $this->prepared = $data + [
                'action' => $form->getAction(),
                'reset' => $block->getUrl($route, $draft ? $params + ['_query' => [FormDraft::DISCARD => 1]] : $params),
                'saveLabel' => $saveLabel,
                'deleteLabel' => $deleteLabel,
                'deleteUrl' => $action === 'edit' && $model->isCanDelete()
                    ? $block->getUrl('adminhtml/system_store/' . $deleteAction, ['item_id' => $model->getId()]) : null,
                'confirmation' => $this->confirmation($type, $action, $model),
                // Values of a refused save: the form starts with unsaved changes.
                'draft' => (bool) $draft,
            ];
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the store form.', ['exception' => $error]);
        } finally {
            if ($sameScope && !$discard && $this->prepared === null) {
                $this->registry->register('store_post_data', $post);
            }
        }

        return $this->prepared !== null;
    }

    public function afterExecute(EditStore $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $editors = array_filter($layout->getChildBlocks('content'), static fn ($block): bool => $block instanceof StoreEdit);
            foreach ($layout->getAllBlocks() as $block) {
                if (in_array($block, $editors, true)
                    || ($block instanceof ToolbarButton && in_array($block->getContext(), $editors, true))
                ) {
                    $layout->unsetElement($block->getNameInLayout());
                }
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function confirmation(string $type, string $action, Website|Group|Store $model): ?array
    {
        $always = $type === 'store' && $action === 'add';
        if ($action === 'add' && !$always) {
            return null;
        }
        $fields = match ($type) {
            'website' => ['default_group_id'],
            'group' => ['root_category_id', 'default_store_id'],
            'store' => ['group_id'],
        };
        $values = [];
        foreach ($fields as $name) {
            $values[$type . '[' . $name . ']'] = (string) $model->getData($name);
        }

        return ['always' => $always, 'values' => $values];
    }
}
