<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\EmailTemplateDraft;
use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\TemplateFormExtensionInterface;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Email\Block\Adminhtml\Template\Edit;
use Magento\Email\Block\Adminhtml\Template\Edit\Form as StockForm;
use Magento\Email\Controller\Adminhtml\Email\Template as TemplateController;
use Magento\Email\Model\BackendTemplate;
use Magento\Email\Model\BackendTemplateFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Note;
use Magento\Framework\Data\Form\Element\Textarea;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Psr\Log\LoggerInterface;

class EmailTemplatePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'adminhtml_email_template_edit';
    private const INDEX = 'adminhtml_email_template_index';
    private const STOCK = 'template_edit';
    private const NATIVE = 'hyva.admin.email.template';

    private bool $controllerReady = false;
    private ?array $prepared = null;
    private array $draftMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly Response $response,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly BackendTemplateFactory $templates,
        private readonly TemplateResource $resource,
        private readonly LegacyFields $fields,
        private readonly OriginalPage $originalPage,
        private readonly LoggerInterface $logger,
        private readonly ManagerInterface $messages,
        private readonly EmailTemplateDraft $drafts,
        private readonly ?TemplateFormExtensionInterface $extension = null
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        $action = $this->request->getFullActionName();
        if ($action === self::ACTION && $this->request->isPost()
            && $this->request->getPost('hyva_admin_email_template') === '1'
            && $this->request->getBeforeForwardInfo('action_name') === 'save'
            && $this->session->getData(EmailTemplateDraft::STOCK)
        ) {
            $this->draftMessages = $this->messages->getMessages(true)->getItems();
        }
        if (in_array($action, [self::ACTION, self::INDEX], true)) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet()
            || $request->getFullActionName() !== self::ACTION || $request->getParam('ajax')
            || !$this->authorization->isAllowed(TemplateController::ADMIN_RESOURCE)
            || $this->session->getData(EmailTemplateDraft::STOCK)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        $id = $request->getParam('id');
        if ($id !== null && ((!is_string($id) && !is_int($id)) || !preg_match('/\A[1-9]\d{0,9}\z/', (string) $id))) {
            return false;
        }
        $owner = $this->drafts->owner((int) $id, $request->getQueryValue(EmailTemplateDraft::FLOW));
        $draft = $this->drafts->get($owner, $request->getQueryValue(EmailTemplateDraft::DISCARD));
        try {
            $model = $this->templates->create();
            if ($id !== null) {
                $this->resource->load($model, (int) $id);
                if ((int) $model->getId() !== (int) $id) {
                    return false;
                }
            }
            $this->prepared = $this->prepareForm($theme, $model, $owner, $draft);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento email template editor.', ['exception' => $error]);
        }
        if ($draft) {
            $this->draftMessages = $this->messages->getMessages()->getItems();
            if ($this->prepared === null) {
                $this->session->setData(EmailTemplateDraft::STOCK, $draft['values']);
            }
        }

        return $this->prepared !== null;
    }

    public function aroundRenderLayout(View $view, callable $proceed, $output = '')
    {
        if ($this->draftMessages) {
            $messages = $view->getLayout()->getMessagesBlock();
            foreach ($this->draftMessages as $message) {
                if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                    $messages->addMessage($message);
                }
            }
            $this->draftMessages = [];
        }
        if ($this->request->getFullActionName() !== self::ACTION || $this->prepared === null) {
            return $proceed($output);
        }
        $layout = $view->getLayout();
        $native = $layout->getBlock(self::NATIVE);
        if (!$native || $native->getData('view_model') !== $this) {
            return $proceed($output);
        }
        $stock = $layout->getBlock(self::STOCK);
        if (!$this->stockForm($layout, $stock, $this->prepared['templateId'])) {
            if ($this->prepared['draft']) {
                $this->session->setData(EmailTemplateDraft::STOCK, $this->prepared['draft']['values']);
            }
            $this->response->setRedirect($this->originalPage->getUrl());
            return $view;
        }
        foreach ($this->toolbar($layout, $stock) as $button) {
            $layout->unsetElement($button->getNameInLayout());
        }
        $layout->unsetElement(self::STOCK);

        return $proceed($output);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareForm(ThemeInterface $theme, BackendTemplate $model, int|string $owner, ?array $draft): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_email_template']);
        $update->load(['admin-1column', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        if (array_diff($layout->getChildNames('content'), $this->extension?->layoutBlockNames() ?? [])) {
            return null;
        }
        $editor = $layout->createBlock(Edit::class, self::STOCK, ['data' => ['email_template' => $model]]);
        $id = (int) $model->getId();
        $block = $this->stockForm($layout, $editor, $id);
        if (!$block) {
            return null;
        }
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || !$this->prepareSource($form)) {
            return null;
        }
        $contentEditor = $this->extension ? $this->extension->prepare($layout, $form, $editor, $id) : [];
        if ($contentEditor === null) {
            return null;
        }
        $fieldset = $form->getElement('base_fieldset');
        $fieldset->addField('orig_template_code', 'hidden', [
            'name' => 'orig_template_code',
            'value' => (string) $editor->getOrigTemplateCode(),
        ]);
        $originalVariables = $form->getElement('orig_template_variables');
        if (($originalVariables && !is_scalar($originalVariables->getValue()) && $originalVariables->getValue() !== null)
            || ($draft && !$this->restore($form, $draft['values']))
        ) {
            return null;
        }
        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }
        $editor->setTemplate('')->toHtml();

        return $data + [
            'action' => $editor->getSaveUrl(),
            'reset' => $editor->getUrl('adminhtml/email_template/edit', $this->drafts->route($owner, $draft['discard'] ?? null)),
            'preview' => $editor->getPreviewUrl(),
            'previewUsesId' => false,
            'templateId' => $id,
            'templateType' => $editor->isTextType() ? TemplateTypesInterface::TYPE_TEXT : TemplateTypesInterface::TYPE_HTML,
            'changeTypeFlag' => $draft['values']['_change_type_flag'] ?? '',
            'draftFlow' => is_string($owner) ? $owner : null,
            'draft' => $draft,
            'canConvert' => !$editor->isTextType(),
            'canCopy' => false,
            'contentEditor' => $contentEditor,
            'saveLabel' => __('Save Template'),
            'deletePost' => !$id ? null : [
                'url' => $editor->getDeleteUrl(),
                'label' => __('Delete Template'),
                'prompt' => __('Delete this email template?'),
            ],
            'loadUrl' => $id ? null : $editor->getLoadUrl(),
            'templateOptions' => $id ? [] : $editor->getTemplateOptions(),
            'usage' => $editor->getCurrentlyUsedForPaths(false),
        ];
    }

    private function restore(Form $form, array $values): bool
    {
        if ($this->extension && !$this->extension->restore($form, $values)) {
            return false;
        }
        unset($values['_change_type_flag']);
        $values = array_diff_key($values, array_flip($this->extension?->draftFlags() ?? []));
        foreach ($values as $name => $value) {
            $field = $form->getElement($name);
            if (!$field || $field->getDisabled() || $field->getReadonly()) {
                return false;
            }
            $field->setValue($value);
        }

        return true;
    }

    private function prepareSource(Form $form): bool
    {
        $source = $form->getElement('template_text');
        $usage = $form->getElement('currently_used_for');
        $variable = $form->getElement('insert_variable');
        if (!$source instanceof Textarea || $source->getName() !== 'template_text' || $source->getStyle() !== 'height:24em;'
            || !$usage || $usage->getType() !== 'label' || $usage->getContainerId() !== 'currently_used_for'
            || !$variable instanceof Note || !is_string($variable->getText())
        ) {
            return false;
        }
        $source->setStyle(null);
        $fieldset = $form->getElement('base_fieldset');
        $fieldset->removeField('currently_used_for');
        $fieldset->removeField('insert_variable');

        return true;
    }

    private function stockForm(LayoutInterface $layout, mixed $editor, int $id): ?StockForm
    {
        if (!$editor instanceof Edit || !in_array($editor::class, [Edit::class, Edit::class . '\\Interceptor'], true)
            || $editor->getTemplate() !== 'Magento_Email::template/edit.phtml'
            || (int) $editor->getEmailTemplate()->getId() !== $id
        ) {
            return null;
        }
        $form = $editor->getChildBlock('form');
        $load = $editor->getChildBlock('load_button');
        $keys = array_map(
            static fn (ToolbarButton $button): ?string => $button->getButtonItem()?->getButtonKey(),
            $this->toolbar($layout, $editor)
        );
        $expected = ['back_button', 'reset_button', 'preview_button', 'save_button'];
        if ($id) {
            $expected[] = 'delete_button';
        }
        if (!$editor->isTextType()) {
            array_push($expected, 'convert_button_button', 'convert_button_back_button');
        }
        if (!$form instanceof StockForm
            || !in_array($form::class, [StockForm::class, StockForm::class . '\\Interceptor'], true)
            || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || !$load instanceof ToolbarButton || $load->getButtonItem()?->getButtonKey() !== 'load_button'
            || array_diff($layout->getChildNames(self::STOCK), [$form->getNameInLayout(), $load->getNameInLayout()])
            || count($keys) !== count($expected) + 1 || array_diff($expected, $keys)
        ) {
            return null;
        }

        return $form;
    }

    private function toolbar(LayoutInterface $layout, Edit $editor): array
    {
        return array_filter($layout->getAllBlocks(), static fn ($block): bool =>
            $block instanceof ToolbarButton && $block->getContext() === $editor);
    }
}
