<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Form\RatingDraft;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Review\Block\Adminhtml\Rating\Edit as RatingEditor;
use Magento\Review\Block\Adminhtml\Rating\Edit\Tab\Form as RatingFields;
use Magento\Review\Block\Adminhtml\Rating\Edit\Tabs;
use Magento\Review\Controller\Adminhtml\Rating;
use Magento\Review\Controller\Adminhtml\Rating\Edit;
use Magento\Review\Model\RatingFactory;
use Psr\Log\LoggerInterface;

class RatingFormPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'review_rating_edit';

    private ?array $prepared = null;
    private array $pendingMessages = [];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly Session $session,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly RatingFactory $ratings,
        private readonly LegacyFields $fields,
        private readonly RatingDraft $ratingDraft,
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        if ($type !== ResultFactory::TYPE_PAGE || $this->request->getFullActionName() !== self::ACTION) {
            return null;
        }

        $this->pendingMessages = $this->messages->getMessages()->getItems();
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$type, ['isIsolated' => true] + $arguments] : null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->authorization->isAllowed(Rating::ADMIN_RESOURCE) || $request->getParam('ajax')) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $id = $request->getParam('id');
        if (($id !== null && ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1))
            || $this->registry->registry('rating_data') !== null
        ) {
            return false;
        }

        $draft = $this->session->getRatingData();
        $flow = $this->ratingDraft->editFlow($this->request, (int) $id);
        if ($flow !== null) {
            $this->session->unsRatingData();
        }
        $registered = false;
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_rating_edit']);
            $update->load(['admin-2columns-left', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if ($layout->getChildNames('content') || $layout->getChildNames('left')) {
                return false;
            }
            if ($id !== null) {
                $rating = $this->ratings->create()->load((int) $id);
                if ((int) $rating->getId() !== (int) $id) {
                    return false;
                }
                $this->registry->register('rating_data', $rating);
                $registered = true;
            }

            $block = $layout->createBlock(RatingFields::class);
            if (!in_array($block::class, [RatingFields::class, RatingFields::class . '\\Interceptor'], true)
                || $block->getTemplate() !== 'Magento_Review::rating/form.phtml'
            ) {
                return false;
            }
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof Form || ($data = $this->fields->translate($form)) === null) {
                return false;
            }
            $params = $id === null ? [] : ['id' => (int) $id];
            $this->prepared = $this->ratingDraft->prepare($this->request, (int) $id, $flow, $data + [
                'reset' => $block->getUrl('review/rating/edit', $params),
                'deletePost' => $id === null ? null : [
                    'url' => $block->getUrl('review/rating/delete', $params),
                    'label' => __('Delete Rating'),
                    'prompt' => __('Delete this rating?'),
                ],
            ]);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the rating editor.', ['exception' => $error]);
        } finally {
            if ($registered) {
                $this->registry->unregister('rating_data');
            }
            if ($flow !== null || ($this->prepared === null && $draft)) {
                $this->session->setRatingData($draft);
            }
        }

        return $this->prepared !== null;
    }

    public function afterExecute(Edit $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $blocks = $layout->getAllBlocks();
            $legacy = array_filter($blocks, static fn ($block): bool => $block instanceof RatingEditor || $block instanceof Tabs);
            foreach ($blocks as $block) {
                if (in_array($block, $legacy, true)
                    || ($block instanceof ToolbarButton && in_array($block->getContext(), $legacy, true))
                ) {
                    $layout->unsetElement($block->getNameInLayout());
                }
            }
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
