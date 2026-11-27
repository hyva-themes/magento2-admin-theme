<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\NewsletterQueueDraft;
use Hyva\AdminCompatibility\Model\Form\NewsletterQueueFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Newsletter\SourceControls;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\Editor;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Newsletter\Block\Adminhtml\Queue\Edit;
use Magento\Newsletter\Block\Adminhtml\Queue\Edit\Form as QueueForm;
use Magento\Newsletter\Controller\Adminhtml\Queue as QueueController;
use Magento\Newsletter\Controller\Adminhtml\Template as TemplateController;
use Magento\Newsletter\Model\Queue;
use Psr\Log\LoggerInterface;

class NewsletterQueuePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'newsletter_queue_edit';
    private const STOCK = 'queue_edit';
    private const REGISTRY = 'current_queue';

    private ?array $prepared = null;
    private bool $controllerReady = false;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly NewsletterQueueFields $fields,
        private readonly NewsletterQueueDraft $draft,
        private readonly SourceControls $source,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::ACTION && $this->registry->registry(self::REGISTRY) instanceof Queue) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $queue = $this->registry->registry(self::REGISTRY);
        if (!$this->controllerReady || !$request instanceof Http || !$request->isGet() || !$queue instanceof Queue
            || $request->getFullActionName() !== self::ACTION
            || !$this->authorization->isAllowed(QueueController::ADMIN_RESOURCE)
            || !$this->authorization->isAllowed(TemplateController::ADMIN_RESOURCE)
        ) {
            return false;
        }

        if ($this->prepared !== null) {
            return true;
        }

        try {
            $id = $request->getParam('id');
            $templateId = $request->getParam('template_id');
            if (!$this->matchesEntry($queue, $id, $templateId)) {
                return false;
            }
            $this->prepared = $this->prepareEditor($theme, $queue, (int) $id, (int) $templateId);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento newsletter queue editor.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function matchesEntry(Queue $queue, mixed $id, mixed $templateId): bool
    {
        if (($id === null) === ($templateId === null)) {
            return false;
        }
        $entry = $id ?? $templateId;
        if ((!is_int($entry) && !is_string($entry)) || !ctype_digit((string) $entry) || (int) $entry < 1) {
            return false;
        }
        if ($id !== null) {
            return (int) $queue->getId() === (int) $id && !$queue->isNew()
                && in_array((int) $queue->getQueueStatus(), [
                    Queue::STATUS_NEVER, Queue::STATUS_PAUSE, Queue::STATUS_SENDING, Queue::STATUS_SENT, Queue::STATUS_CANCEL,
                ], true);
        }
        if (!$queue->isNew() || (int) $queue->getTemplateId() !== (int) $templateId) {
            return false;
        }
        $template = $queue->getTemplate();

        return (int) $template->getId() === (int) $templateId && !$template->getIsSystem();
    }

    private function prepareEditor(ThemeInterface $theme, Queue $queue, int $id, int $templateId): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_newsletter_queue_edit']);
        $update->load(['admin-1column', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $editor = $layout->getBlock(self::STOCK);
        if (!$editor instanceof Edit || !in_array($editor::class, [Edit::class, Edit::class . '\\Interceptor'], true)
            || $editor->getTemplate() !== 'Magento_Newsletter::queue/edit.phtml'
            || $layout->getChildNames(self::STOCK) || array_diff($layout->getChildNames('content'), [self::STOCK])
        ) {
            return null;
        }
        $block = $layout->createBlock(QueueForm::class);
        if (!$block instanceof QueueForm
            || !in_array($block::class, [QueueForm::class, QueueForm::class . '\\Interceptor'], true)
            || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml'
        ) {
            return null;
        }
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        if (!$form instanceof Form || ($data = $this->fields->translate($form)) === null) {
            return null;
        }
        $fieldTypes = array_column(array_merge(...array_column($data['groups'], 'fields')), 'type', 'name');
        if (array_diff_assoc([
            'start_at' => 'queue_datetime', 'subject' => 'text', 'sender_name' => 'text',
            'sender_email' => 'email', 'text' => 'textarea', 'styles' => 'textarea',
        ], $fieldTypes) || (($fieldTypes['stores'] ?? null) !== 'multiselect' && ($fieldTypes['stores[]'] ?? null) !== 'hidden')
        ) {
            return null;
        }

        $readOnly = $id !== 0 && (bool) $editor->getIsPreview();
        $args = $id ? ['id' => $id] : ['template_id' => $templateId];
        $type = $id ? $queue->getType() : $queue->getTemplate()->getTemplateType();
        $content = $form->getElement('text');
        if (!$readOnly && (int) $type === Queue::TYPE_HTML && $content instanceof Editor) {
            $data += $this->source->prepare($content, true);
        }

        $data += [
            'action' => $editor->getSaveUrl(),
            'backUrl' => $editor->getUrl($id ? 'newsletter/queue/index' : 'newsletter/template/index'),
            'backLabel' => $id ? __('Newsletter Queue') : __('Newsletter Templates'),
            'reset' => $readOnly ? null : $editor->getUrl('newsletter/queue/edit', $args),
            'preview' => $readOnly ? $editor->getPreviewUrl() : $editor->getUrl('newsletter/queue/preview'),
            'previewType' => (int) $type === Queue::TYPE_TEXT ? Queue::TYPE_TEXT : Queue::TYPE_HTML,
            'readOnly' => $readOnly,
            'canResume' => (bool) $editor->getCanResume(),
            'saveLabel' => __('Save Newsletter'),
        ];

        return $readOnly ? $data : $this->draft->prepare($this->request, $args, $data);
    }
}
