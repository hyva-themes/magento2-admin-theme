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
            if ($this->broken->part('provider_only')) {
                $data[$id]['product'] = \ClaudeTmp\Extension\Model\ProviderOnly::values('product', $id) + $data[$id]['product'];
                $data[$id]['product']['claude_tmp_invisible'] = 'product-invisible-' . $id;
                $data[$id]['claude_tmp_top'] = 'product-top-' . $id;
            }
        }
        return $data;
    }

    public function modifyMeta(array $meta)
    {
        if ($this->broken->part('provider_only')) {
            // Keep the product native: give the custom-component fields Magento's own component, and add a field that is not visible.
            foreach (['claude_tmp_custom', 'claude_tmp_mixin'] as $field) {
                $meta['claude_tmp']['children'][$field]['arguments']['data']['config']['component'] = 'Magento_Ui/js/form/element/abstract';
            }
            $meta['claude_tmp']['children']['claude_tmp_invisible']['arguments']['data']['config'] = [
                'componentType' => 'field', 'formElement' => 'input', 'dataType' => 'text', 'visible' => false,
                'label' => 'Claude invisible', 'dataScope' => 'claude_tmp_invisible', 'sortOrder' => 70,
            ];
        }
        if ($this->broken->is('js_field')) {
            $meta['claude_tmp']['children']['claude_tmp_custom']['arguments']['data']['config']['throwOnLoad'] = true;
        }
        if ($this->broken->is('unknown_component')) {
            $meta['claude_tmp']['children']['claude_tmp_text']['arguments']['data']['config']['component'] = 'ClaudeTmp_Extension/js/form/does-not-exist';
        }
        return $meta;
    }
}
