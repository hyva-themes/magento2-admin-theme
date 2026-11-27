<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\TemplateFormExtensionInterface;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Newsletter\SourceControls;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Editor;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Newsletter\Block\Adminhtml\Template\Edit;
use Magento\Newsletter\Block\Adminhtml\Template\Edit\Form as TemplateForm;
use Magento\Newsletter\Controller\Adminhtml\Template as TemplateController;
use Magento\Newsletter\Controller\Adminhtml\Template\Save;
use Magento\Newsletter\Model\Template;
use Psr\Log\LoggerInterface;

class NewsletterTemplatePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'newsletter_template_edit';
    private const STOCK = 'template_edit';
    private const MODEL = '_current_template';
    private const DRAFT = 'newsletter_template_form_data';
    private const NATIVE = 'hyva_admin_newsletter_template';
    private const RETRY = 'hyva_admin_newsletter_retry';
    private const FIELDS = [
        'code' => 'code', 'subject' => 'subject', 'sender_name' => 'sender_name',
        'sender_email' => 'sender_email', 'text' => 'text', 'styles' => 'template_styles',
    ];

    private ?array $prepared = null;
    private bool $controllerReady = false;
    private array $draftMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly SourceControls $source,
        private readonly LoggerInterface $logger,
        private readonly ManagerInterface $messages,
        private readonly ?TemplateFormExtensionInterface $extension = null
    ) {
    }

    public function afterExecute(Save $controller, mixed $result): mixed
    {
        if (!$this->request->isPost() || $this->request->isAjax()
            || $this->request->getPostValue(self::NATIVE) !== '1'
            || $this->request->getFullActionName() !== 'newsletter_template_new'
            || $this->request->getBeforeForwardInfo('action_name') !== 'save'
            || $this->request->getBeforeForwardInfo('route_name') !== 'newsletter'
            || $this->request->getBeforeForwardInfo('controller_name') !== 'template'
        ) {
            return $result;
        }

        $id = $this->entryId($this->request->getParam('id'));
        if ($id === null || $this->draft($id) === null) {
            return $result;
        }

        $args = $id ? ['id' => $id] : [];
        $args['_query'] = [self::RETRY => '1'];
        $this->request->setDispatched(true);

        return $controller->getResponse()->setRedirect($controller->getUrl('newsletter/template/edit', $args), 303);
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION && $this->registry->registry(self::MODEL) instanceof Template) {
            $this->controllerReady = true;
            if ($this->request->getParam(self::RETRY) === '1') {
                $this->draftMessages = $this->messages->getMessages()->getItems();
            }
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function beforeRenderLayout(View $view): void
    {
        if (empty($this->prepared['rejectedDraft']) || !$this->draftMessages) {
            return;
        }
        $messages = $view->getLayout()->getMessagesBlock();
        foreach ($this->draftMessages as $message) {
            if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                $messages->addMessage($message);
            }
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $model = $this->registry->registry(self::MODEL);
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet() || !$model instanceof Template
            || $request->getFullActionName() !== self::ACTION
            || !$this->authorization->isAllowed(TemplateController::ADMIN_RESOURCE)
        ) {
            return false;
        }
        $id = $this->entryId($request->getParam('id'));
        if ($id === null || (int) $model->getId() !== $id) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $draft = [];
        if ($this->session->getData(self::DRAFT)) {
            if ($request->getParam(self::RETRY) !== '1' || ($draft = $this->draft($id)) === null) {
                return false;
            }
        }
        try {
            $this->prepared = $this->prepareEditor($theme, $model, $draft);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento newsletter template editor.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareEditor(ThemeInterface $theme, Template $model, array $draft): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_newsletter_template']);
        $update->load(['admin-1column', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $editor = $layout->getBlock(self::STOCK);
        if (!$editor instanceof Edit || !in_array($editor::class, [Edit::class, Edit::class . '\\Interceptor'], true)
            || $editor->getTemplate() !== 'Magento_Newsletter::template/edit.phtml'
            || $layout->getChildNames(self::STOCK)
        ) {
            return null;
        }
        $expected = [self::STOCK, ...($this->extension?->layoutBlockNames() ?? [])];
        if (array_diff($layout->getChildNames('content'), $expected)) {
            return null;
        }
        $block = $layout->createBlock(TemplateForm::class);
        if (!$block instanceof TemplateForm
            || !in_array($block::class, [TemplateForm::class, TemplateForm::class . '\\Interceptor'], true)
            || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml'
        ) {
            return null;
        }
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        $content = $form instanceof Form ? $form->getElement('text') : null;
        if (!$content instanceof Editor
            || !in_array($content::class, [Editor::class, \Magento\PageBuilder\Block\Element\Editor::class], true)
            || $content->getName() !== 'text'
            || $content->getStyle() !== 'height:36em;' || $content->getData('state') !== 'html'
            || $form->getMethod() !== 'post' || $form->getAction() !== $editor->getSaveUrl()
        ) {
            return null;
        }
        // Take the prepared source value without feeding email markup through an HTML editor.
        $content->setType('textarea')->setStyle(null);
        if ($content->getValue() instanceof Phrase) {
            $content->setValue((string) $content->getValue());
        }
        $id = (int) $model->getId();
        $contentEditor = $this->extension ? $this->extension->prepare($layout, $form, $editor, $id) : [];
        if ($contentEditor === null || ($draft && !$this->restoreDraft($form, $draft))) {
            return null;
        }
        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }
        $args = $id ? ['id' => $id] : [];
        $copy = ($draft['_save_as_flag'] ?? '') === '1';
        $source = $editor->isTextType() ? [] : $this->source->prepare($content);

        return $data + [
            'action' => $form->getAction(),
            'reset' => $editor->getUrl('newsletter/template/edit', $args),
            'preview' => $editor->getPreviewUrl(),
            'templateId' => $id,
            'templateType' => $editor->getTemplateType(),
            'canConvert' => !$editor->isTextType(),
            'templateCode' => (string) $model->getTemplateCode(),
            'contentEditor' => $contentEditor,
            'newsletterTemplate' => true,
            'rejectedDraft' => (bool) $draft,
            'changeTypeFlag' => $draft['_change_type_flag'] ?? '',
            'saveAsFlag' => $draft['_save_as_flag'] ?? $editor->getSaveAsFlag(),
            'saveLabel' => $copy ? __('Save Copy') : __('Save Template'),
            'canCopy' => !$copy,
            'deletePost' => !$id ? null : [
                'url' => $editor->getDeleteUrl(),
                'label' => __('Delete Template'),
                'prompt' => __('Delete this newsletter template?'),
            ],
        ] + $source;
    }

    private function entryId(mixed $id): ?int
    {
        if ($id === null) {
            return 0;
        }
        return (is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0 ? (int) $id : null;
    }

    private function draft(int $id): ?array
    {
        $draft = $this->session->getData(self::DRAFT);
        $flags = ['_change_type_flag', '_save_as_flag', ...($this->extension?->draftFlags() ?? [])];
        if (!is_array($draft) || ($draft[self::NATIVE] ?? null) !== '1'
            || $this->entryId($draft['id'] ?? null) !== $id
            || array_diff(array_keys($draft), [...array_keys(self::FIELDS), ...$flags, self::NATIVE, 'id', 'form_key', 'key'])
        ) {
            return null;
        }
        foreach (array_keys(self::FIELDS) as $name) {
            if ($name !== 'styles' || array_key_exists($name, $draft)) {
                if (!is_string($draft[$name] ?? null)) {
                    return null;
                }
            }
        }
        foreach ($flags as $flag) {
            if (isset($draft[$flag]) && !in_array($draft[$flag], ['', '0', '1'], true)) {
                return null;
            }
        }

        return !$id && ($draft['_save_as_flag'] ?? '') === '1' ? null : $draft;
    }

    private function restoreDraft(Form $form, array $draft): bool
    {
        if ($this->extension && !$this->extension->restore($form, $draft)) {
            return false;
        }
        foreach (self::FIELDS as $name => $id) {
            if (isset($draft[$name])) {
                $field = $form->getElement($id);
                if (!$field || $field->getName() !== $name || $field->getDisabled()) {
                    return false;
                }
                $field->setValue($draft[$name]);
            }
        }

        return true;
    }
}
