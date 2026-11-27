<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\SearchTermDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\Search\Block\Adminhtml\Term\Edit as TermEdit;
use Magento\Search\Block\Adminhtml\Term\Edit\Form as TermForm;
use Magento\Search\Controller\Adminhtml\Term\Edit;
use Magento\Search\Model\Query;
use Psr\Log\LoggerInterface;

class SearchTermPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'search_term_edit';
    private const BLOCK = 'adminhtml.search.term.edit';

    private ?array $prepared = null;
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly SearchTermDraft $draft,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeExecute(Edit $action): void
    {
        $this->pendingMessages = $this->messageManager->getMessages()->getItems();
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        if ($type !== ResultFactory::TYPE_PAGE || $this->request->getFullActionName() !== self::ACTION
            || !$this->registry->registry('current_catalog_search') instanceof Query
        ) {
            return null;
        }

        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $query = $this->registry->registry('current_catalog_search');
        $id = $request->getParam('id');
        if (!$this->authorization->isAllowed('Magento_Search::search') || !$query instanceof Query
            || ($id !== null && ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1))
            || (int) $query->getId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_search_term']);
            $update->load(['admin-1column', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $editor = $layout->getBlock(self::BLOCK);
            if (!$editor instanceof TermEdit
                || !in_array($editor::class, [TermEdit::class, TermEdit::class . '\\Interceptor'], true)
                || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
                || $layout->getChildNames('content') !== [self::BLOCK]
            ) {
                return false;
            }
            $formBlock = $editor->getChildBlock('form');
            if (!$formBlock instanceof TermForm
                || !in_array($formBlock::class, [TermForm::class, TermForm::class . '\\Interceptor'], true)
                || $layout->getChildNames(self::BLOCK) !== [$formBlock->getNameInLayout()]
            ) {
                return false;
            }
            $saveUrl = $editor->getUrl('search/term/save');
            $formBlock->setData('action', $saveUrl)->setTemplate('')->toHtml();
            $form = $formBlock->getForm();
            if ($form instanceof Form && $form->getMethod() === 'post' && $form->getAction() === $saveUrl
                && ($data = $this->fields->translate($form)) !== null
                && ($actions = $this->prepareActions($layout, $editor, (int) $id)) !== null
            ) {
                $this->prepared = $this->draft->prepare(
                    $this->request,
                    (int) $id,
                    $data + ['action' => $form->getAction()] + $actions
                );
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the search term form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    private function prepareActions(LayoutInterface $layout, TermEdit $editor, int $id): ?array
    {
        $back = $editor->getBackUrl();
        $expected = [
            'back_button' => ['onclick' => sprintf('setLocation(\'%s\')', $back)],
            'reset_button' => ['onclick' => 'setLocation(window.location.href)'],
            'save_button' => ['data_attribute' => ['mage-init' => ['button' => ['event' => 'save', 'target' => '#edit_form']]]],
        ];
        $delete = $id ? $editor->getUrl('search/term/delete', ['id' => $id]) : '';
        if ($delete) {
            $message = $editor->escapeJs($editor->escapeHtml(__('Are you sure you want to do this?')));
            $expected['delete_button'] = ['onclick' => sprintf('deleteConfirm(\'%s\', \'%s\', {data: {}})', $message, $delete)];
        }

        $labels = [];
        $presentation = array_fill_keys(['id', 'button_key', 'region', 'level', 'sort_order', 'label', 'class'], true);
        foreach ($layout->getAllBlocks() as $block) {
            if (!$block instanceof ToolbarButton || $block->getContext() !== $editor) {
                continue;
            }
            $button = $block->getButtonItem();
            if (!$button || !$editor->canRender($button)) {
                continue;
            }
            $key = $button->getButtonKey();
            $label = $button->getLabel();
            if (!isset($expected[$key]) || isset($labels[$key])
                || (!is_string($label) && !$label instanceof Phrase) || (string) $label === ''
                || array_diff_key($button->getData(), $presentation) !== $expected[$key]
            ) {
                return null;
            }
            $labels[$key] = $label;
        }
        if ($back !== $editor->getUrl('search/term/index') || !isset($labels['back_button'], $labels['save_button'])) {
            return null;
        }

        return [
            'backUrl' => $back,
            'saveLabel' => $labels['save_button'],
            'reset' => isset($labels['reset_button'])
                ? $editor->getUrl($id ? 'search/term/edit' : 'search/term/new', $id ? ['id' => $id] : [])
                : '',
            'deletePost' => isset($labels['delete_button']) ? [
                'url' => $delete,
                'label' => $labels['delete_button'],
                'prompt' => __('Delete this search term?'),
            ] : null,
        ];
    }

    public function afterExecute(Edit $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $editor = $layout->getBlock(self::BLOCK);
            foreach ($layout->getAllBlocks() as $block) {
                if ($block instanceof ToolbarButton && $block->getContext() === $editor) {
                    $layout->unsetElement($block->getNameInLayout());
                }
            }
            $layout->unsetElement(self::BLOCK);
            $layout->initMessages();
            $messages = $layout->getMessagesBlock();
            foreach ($this->pendingMessages as $message) {
                if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                    $messages->addMessage($message);
                }
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
