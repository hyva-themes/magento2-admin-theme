<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\SearchSynonymDraft;
use Hyva\AdminCompatibility\Model\Form\UiForm;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Search\Api\Data\SynonymGroupInterface;
use Magento\Search\Controller\Adminhtml\Synonyms\Edit;
use Magento\Search\Controller\RegistryConstants;
use Psr\Log\LoggerInterface;

class SearchSynonymPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private const ACTION = 'search_synonyms_edit';
    private const FORM = 'search_synonyms_form';
    private const ID = 'group_id';

    private bool $checked = false;
    private ?array $prepared = null;
    private array $pendingMessages = [];

    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly UiForm $forms,
        private readonly UrlInterface $urls,
        private readonly ManagerInterface $messages,
        private readonly SearchSynonymDraft $draft,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false): void
    {
        if (!$isView && $this->request->getFullActionName() === self::ACTION) {
            $this->pendingMessages = $this->messages->getMessages()->getItems();
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function afterCreate(PageFactory $factory, Page $page): Page
    {
        if ($this->prepared !== null && $this->pendingMessages
            && $this->request->getFullActionName() === self::ACTION
        ) {
            $block = $page->getLayout()->getMessagesBlock();
            foreach ($this->pendingMessages as $message) {
                if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                    $block->addMessage($message);
                }
            }
        }
        return $page;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $group = $this->registry->registry(RegistryConstants::SEARCH_SYNONYMS);
        $id = $request->getParam(self::ID);
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax() || $request->getParam('isAjax')
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE) || !$group instanceof SynonymGroupInterface
            || ($id !== null && ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1))
            || (int) $group->getGroupId() !== (int) $id
        ) {
            return false;
        }

        if (!$this->checked) {
            $this->checked = true;
            try {
                $this->prepared = $this->prepare($theme, $group, (int) $id);
            } catch (\Throwable $error) {
                $this->logger->debug('Cannot translate the search synonym form.', ['exception' => $error]);
            }
        }
        return $this->prepared !== null;
    }

    private function prepare(ThemeInterface $theme, SynonymGroupInterface $group, int $id): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_search_synonym_form']);
        $update->load(['admin-1column', self::ACTION]);
        $components = $update->asSimplexml()->xpath('//block|//uiComponent') ?: [];
        if (count($components) !== 1 || $components[0]->getName() !== 'uiComponent'
            || (string) $components[0]['name'] !== self::FORM
        ) {
            return null;
        }
        $editor = $this->forms->prepare(self::FORM, Edit::ADMIN_RESOURCE, $this->request, static function (array $record) use ($group, $id): array {
            $record[self::ID] = $id ?: '';
            // Keep the pending values Magento restored into the registered model.
            if ($id || $group->getSynonymGroup() !== null) {
                $record['scope_id'] = $group->getWebsiteId() . ':' . $group->getStoreId();
                $record['synonyms'] = $group->getSynonymGroup() ?? '';
            }
            return $record;
        });
        if ($editor === null || $editor['primaryField'] !== self::ID || $editor['requestField'] !== self::ID
            || $editor['action'] !== $this->urls->getUrl('search/synonyms/save')
        ) {
            return null;
        }

        $fields = array_column(array_merge(...array_column($editor['groups'], 'fields')), 'type', 'name');
        if (($fields['scope_id'] ?? '') !== 'select' || ($fields['synonyms'] ?? '') !== 'textarea'
            || ($fields['mergeOnConflict'] ?? '') !== 'checkbox'
            || !in_array(self::ID, array_column($editor['hidden'], 'name'), true)
        ) {
            return null;
        }
        $editor['backLabel'] = __('Search Synonyms');
        $editor['reset'] = $editor['reset']
            ? ($id ? $this->urls->getUrl('search/synonyms/edit', [self::ID => $id]) : $this->urls->getUrl('search/synonyms/new'))
            : '';

        return $this->draft->prepare($this->request, $id, $editor);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
