<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Ui\Modifier;

use ClaudeTmp\Extension\Model\Broken;
use ClaudeTmp\Extension\Model\Values;
use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\AbstractModifier;

class Product extends AbstractModifier
{
    public function __construct(private readonly LocatorInterface $locator, private readonly Values $values, private readonly Broken $broken)
    {
    }

    public function modifyData(array $data)
    {
        $id = (int) $this->locator->getProduct()->getId();
        if ($id) {
            $data[$id]['product'] = $this->values->load('product', $id) + ($data[$id]['product'] ?? []);
        }
        return $data;
    }

    public function modifyMeta(array $meta)
    {
        if ($this->broken->is('js_field')) {
            $meta['claude_tmp']['children']['claude_tmp_custom']['arguments']['data']['config']['throwOnLoad'] = true;
        }
        if ($this->broken->is('unknown_component')) {
            $meta['claude_tmp']['children']['claude_tmp_text']['arguments']['data']['config']['component'] = 'ClaudeTmp_Extension/js/form/does-not-exist';
        }
        return $meta;
    }
}
