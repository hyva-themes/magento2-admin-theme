<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Plugin;

use ClaudeTmp\Extension\Model\Values;

/** Adds the extension value to the category and CMS page form data. */
class FormValues
{
    public function __construct(private readonly Values $values, private readonly \ClaudeTmp\Extension\Model\Broken $broken)
    {
    }

    public function afterGetData($subject, $result)
    {
        $type = match (true) {
            $subject instanceof \Magento\Cms\Model\Page\DataProvider => 'cms_page',
            $subject instanceof \Magento\Cms\Model\Block\DataProvider => 'cms_block',
            $subject instanceof \Magento\Customer\Model\Customer\DataProviderWithDefaultAddresses => 'customer',
            default => 'category',
        };
        $providerOnly = $this->broken->part('provider_only');
        foreach ((array) $result as $id => $row) {
            if (!is_numeric($id) || !is_array($row)) {
                continue;
            }
            if ($type === 'customer') {
                if ($providerOnly) {
                    $result[$id]['customer'] = \ClaudeTmp\Extension\Model\ProviderOnly::values($type, (int) $id) + ($row['customer'] ?? []);
                    $result[$id]['claude_tmp_top'] = 'customer-top-' . $id;
                }
                continue;
            }
            if ($type !== 'cms_block') {
                $result[$id]['claude_tmp_text'] = $this->values->load($type, (int) $id)['claude_tmp_text'] ?? '';
            }
            if ($providerOnly) {
                $result[$id] = \ClaudeTmp\Extension\Model\ProviderOnly::values($type, (int) $id) + $result[$id];
            }
        }
        return $result;
    }
}
