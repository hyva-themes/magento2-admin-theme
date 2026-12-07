<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ProviderInterface;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Indexer\Model\Indexer\CollectionFactory;

/**
 * Invalid indexers, linking to Index Management. Replaces Magento's indexer Invalid system message.
 *
 * A full reindex can outlast a web request on a real catalog, so the panel leaves it to cron or the CLI.
 */
class InvalidIndexers implements ProviderInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    public function getItems(): array
    {
        $titles = [];
        foreach ($this->collectionFactory->create()->getItems() as $indexer) {
            if ($indexer instanceof IndexerInterface && $indexer->isInvalid()) {
                $titles[] = (string) $indexer->getTitle();
            }
        }
        if (!$titles) {
            return [];
        }

        return [new Item(
            'magento_indexer.invalid',
            count($titles) === 1
                ? __('%1 needs a reindex', $titles[0])
                : __('%1 indexers need a reindex', count($titles)),
            count($titles) === 1
                ? __('Cron rebuilds it on its next run. Until then the store can show out-of-date data.')
                : __('%1. Cron rebuilds them on its next run.', implode(', ', $titles)),
            Item::SEVERITY_MAJOR,
            [new Action('review', __('Review'), new Link('indexer/indexer/list'))],
            'Magento_Indexer::index',
            count: count($titles) > 1 ? count($titles) : null
        )];
    }
}
