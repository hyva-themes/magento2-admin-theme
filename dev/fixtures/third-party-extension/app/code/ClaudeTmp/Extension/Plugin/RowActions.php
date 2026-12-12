<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Plugin;

use Magento\Framework\UrlInterface;

/** Adds a Delete action (harmless: it only reports) and a confirmed custom action to the product and order rows. */
class RowActions
{
    public function __construct(private readonly UrlInterface $urls)
    {
    }

    public function afterPrepareDataSource($subject, array $dataSource): array
    {
        $order = $subject instanceof \Magento\Sales\Ui\Component\Listing\Column\ViewAction;
        $name = $subject->getData('name');
        $dataSource['data']['items'] ??= [];
        foreach ($dataSource['data']['items'] as &$item) {
            $id = $order ? ($item['entity_id'] ?? null) : ($item['entity_id'] ?? null);
            if (!$id) {
                continue;
            }
            $kind = $order ? 'order' : 'product';
            $item[$name]['claude_tmp_delete'] = [
                'href' => $this->urls->getUrl('claude_tmp/' . $kind . '/ping', ['id' => $id, 'op' => 'delete']),
                'label' => __('Delete (Claude Tmp)'),
                'confirm' => ['title' => __('Delete %1?', $id), 'message' => __('Claude Tmp only reports this request.')],
                'post' => true,
            ];
            $item[$name]['claude_tmp_ping'] = [
                'href' => $this->urls->getUrl('claude_tmp/' . $kind . '/ping', ['id' => $id, 'op' => 'ping']),
                'label' => __('Ping Claude Tmp'),
                'confirm' => ['title' => __('Ping'), 'message' => __('Send a ping for %1?', $id)],
            ];
        }
        return $dataSource;
    }
}
