<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Product\Configurations;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Model\CallbackPool;
use Psr\Log\LoggerInterface;

/**
 * Magento's save creates the new variations of a configurations change before it saves the product. When the product
 * then fails (a URL key in use, for instance), they would stay behind unlinked, and saving the restored change again
 * would create them a second time with "-1" SKUs. The variations are saved with their product or not at all.
 */
class SaveGeneratedVariationsTogether
{
    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly DataPersistorInterface $drafts,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $matrix = $request instanceof Http && $request->isPost() ? $request->getPost(Configurations::MATRIX) : null;
        $rows = is_string($matrix) ? json_decode($matrix, true) : null;
        if (!is_array($rows) || !array_filter($rows, static fn (mixed $row): bool => is_array($row) && !empty($row['newProduct']))) {
            return $proceed();
        }

        $connection = $this->resources->getConnection();
        $pool = spl_object_hash($connection);
        $connection->beginTransaction();
        try {
            $result = $proceed();
        } catch (\Throwable $error) {
            $connection->rollBack();
            CallbackPool::clear($pool);
            throw $error;
        }
        // Magento's save keeps the post as a draft when the product could not be saved.
        if ($this->drafts->get('catalog_product') !== null) {
            $connection->rollBack();
            CallbackPool::clear($pool);
            return $result;
        }
        $connection->commit();
        // What Magento runs after a save commits (reindexing the products, for instance) waited for this commit.
        if ($connection->getTransactionLevel() === 0) {
            foreach (CallbackPool::get($pool) as $callback) {
                try {
                    call_user_func($callback);
                } catch (\Exception $error) {
                    $this->logger->critical($error);
                }
            }
        }
        return $result;
    }
}
