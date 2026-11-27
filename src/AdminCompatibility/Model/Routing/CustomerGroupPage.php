<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Customer\GroupDraft;
use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Customer\Block\Adminhtml\Group\Edit as GroupEditor;
use Magento\Customer\Block\Adminhtml\Group\Edit\Form as GroupForm;
use Magento\Customer\Controller\Adminhtml\Group;
use Magento\Customer\Controller\Adminhtml\Group\NewAction;
use Magento\Customer\Controller\RegistryConstants;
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
use Psr\Log\LoggerInterface;

class CustomerGroupPage implements RouteCapabilityInterface, ArgumentInterface
{
    private ?array $prepared = null;

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly GroupDraft $draft,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$request instanceof Http || !$request->isGet() || !$this->authorization->isAllowed(Group::ADMIN_RESOURCE)) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $id = $request->getParam('id');
        if ($id !== null && ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id))) {
            return false;
        }
        $stock = $this->session->getCustomerGroupData();
        $groupId = $id === null ? null : (int) $id;
        $owner = $this->draft->owner($request, $groupId);
        if ($stock && ($owner === null || !$this->draft->has($owner))) {
            return false;
        }
        $registryKey = RegistryConstants::CURRENT_GROUP_ID;
        $register = $id !== null && $this->registry->registry($registryKey) === null;
        if ($register) {
            $this->registry->register($registryKey, $id);
        }

        try {
            if ($stock) {
                $this->session->setCustomerGroupData(null);
            }
            $block = $this->layouts->create()->createBlock(GroupForm::class, 'group_form');
            $form = $block->getForm();
            if ($form instanceof Form && $form->getMethod() === 'post'
                && $form->getAction() === $block->getUrl('customer/group/save')
                && ($data = $this->fields->translate($form)) !== null
            ) {
                $this->prepared = $this->draft->apply($request, $groupId, $data);
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the customer group form.', ['exception' => $error]);
        } finally {
            if ($stock) {
                $this->session->setCustomerGroupData($stock);
            }
            if ($register) {
                $this->registry->unregister($registryKey);
            }
        }

        return $this->prepared !== null;
    }

    public function afterExecute(NewAction $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $editor = $layout->getBlock('group');
            if ($editor instanceof GroupEditor) {
                foreach ($layout->getAllBlocks() as $block) {
                    if ($block instanceof ToolbarButton && $block->getContext() === $editor) {
                        $layout->unsetElement($block->getNameInLayout());
                    }
                }
            }
            $layout->unsetElement('group');
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
