<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\ConfigurableSourceQuantities;
use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Hyva\AdminCompatibility\Model\Product\SaveRequest\NativeSaveRequest;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Psr\Log\LoggerInterface;

/**
 * Magento's save creates the new variations of a configurations change, and saves the changes to existing variations
 * (enabled or disabled, price, quantity, quantities per source), before it saves the product. When the product then
 * fails (a URL key in use, for instance), they would stay behind: new variations unlinked, so that saving the restored
 * change again would create them a second time with "-1" SKUs, and edited variations changed although the page says
 * the save was rejected. On saves from Hyvä Admin's product page, the variations are saved with their product or not
 * at all.
 */
class SaveGeneratedVariationsTogether
{
    private const DRAFT = 'catalog_product';

    /**
     * Plugin on the product save that keeps variation changes only with their product.
     *
     * @param ResourceConnection $resources
     * @param DataPersistorInterface $drafts
     * @param CurrentTheme $currentTheme
     * @param ManagerInterface $messages
     * @param RedirectFactory $redirects
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly DataPersistorInterface $drafts,
        private readonly CurrentTheme $currentTheme,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects,
        private readonly LoggerInterface $logger,
        private readonly NativeSaveRequest $nativeRequest
    ) {
    }

    /**
     * Run the product save in one transaction, rolled back when the product is rejected.
     *
     * @param Save $subject
     * @param callable $proceed
     * @return mixed
     * @throws \Throwable What the save threw, after the rollback.
     */
    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $this->nativeRequest;
        $connection = $this->resources->getConnection();
        if (!$this->appliesTo($request) || $connection->getTransactionLevel() !== 0) {
            return $proceed();
        }

        // Only this save's outcome counts: a draft an earlier rejected save left in the session is held aside.
        $earlier = $this->drafts->get(self::DRAFT);
        $this->drafts->clear(self::DRAFT);
        $successes = $this->messages->getMessages(false)->getItemsByType(MessageInterface::TYPE_SUCCESS);
        $connection->beginTransaction();
        try {
            $result = $proceed();
        } catch (\Throwable $error) {
            $connection->rollBack();
            $this->keep($earlier);
            throw $error;
        }
        // Magento's save keeps the post as a draft when the product could not be saved.
        if ($this->drafts->get(self::DRAFT) !== null) {
            $connection->rollBack();
            return $result;
        }
        try {
            // Fails when a part of the save rolled its own work back: nothing of it may stay.
            $connection->commit();
        } catch (\Exception $error) {
            $this->logger->error('A product save with variation changes was rolled back.', ['exception' => $error]);
            $connection->rollBack();
            return $this->reject($request, $successes);
        }
        // A successful save ends any earlier draft, as Magento's own save does. What waited for the commit (reindexing
        // the variations, for instance) runs now: Magento's ExecuteCommitCallbacks plugin on the connection.
        return $result;
    }

    /**
     * Whether the save comes from Hyvä Admin's product page with new or changed variations.
     *
     * @param mixed $request
     * @return bool
     */
    private function appliesTo(mixed $request): bool
    {
        // Hyvä Admin's own pages; the original product page it opens with hyva_admin_legacy=1 keeps Magento's save.
        // (The product page's revision field is gone by now: ProductEditSave takes it off the post.)
        if (!$request instanceof Http || !$request->isPost() || !$this->currentTheme->isEnabled()) {
            return false;
        }
        if ($request->getPost(ConfigurableVariantValues::PROOF) !== null
            || $request->getPost(ConfigurableSourceQuantities::FIELD) !== null
        ) {
            return true;
        }
        $matrix = $request->getPost(Configurations::MATRIX);
        $rows = is_string($matrix) ? json_decode($matrix, true) : null;
        // A new variation, or an existing one Magento saves itself (UpdateConfigurations saves rows with was_changed).
        return is_array($rows) && (bool) array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row)
                && (!empty($row['newProduct']) || !empty($row['was_changed']))
        );
    }

    /**
     * Put back the draft an earlier rejected save left, unless this save left its own.
     *
     * @param mixed $earlier
     * @return void
     */
    private function keep(mixed $earlier): void
    {
        if ($earlier !== null && $this->drafts->get(self::DRAFT) === null) {
            $this->drafts->set(self::DRAFT, $earlier);
        }
    }

    /**
     * Magento already reported a success: replace it with the rejection it turned out to be.
     *
     * The post is kept as Magento keeps a rejected save.
     *
     * @param Http $request
     * @param MessageInterface[] $successes Success messages from before this save.
     * @return mixed
     */
    private function reject(Http $request, array $successes): mixed
    {
        $messages = $this->messages->getMessages(false);
        $kept = array_filter(
            $messages->getItems(),
            static fn (MessageInterface $message): bool => !$message->getIsSticky()
                && ($message->getType() !== MessageInterface::TYPE_SUCCESS || in_array($message, $successes, true))
        );
        $messages->clear();
        foreach ($kept as $message) {
            $messages->addMessage($message);
        }
        $this->messages->addErrorMessage(__('The product could not be saved. Review your changes and save again.'));
        $this->drafts->set(self::DRAFT, $request->getPostValue());

        $id = (int) $request->getParam('id');
        $set = (int) $request->getParam('set');
        return $this->redirects->create()->setPath(
            $id ? 'catalog/*/edit' : 'catalog/*/new',
            $id
                ? ['id' => $id, '_current' => true, 'set' => $set]
                : ['set' => $set, 'type' => $request->getParam('type')]
        );
    }
}
