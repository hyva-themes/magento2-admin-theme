<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Setup\Patch\Data;

use Magento\Customer\Model\Customer;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;

class AddCustomerNote implements DataPatchInterface, PatchRevertableInterface
{
    public function __construct(private readonly ModuleDataSetupInterface $setup, private readonly CustomerSetupFactory $customerSetupFactory)
    {
    }

    public function apply()
    {
        $customerSetup = $this->customerSetupFactory->create(['setup' => $this->setup]);
        $customerSetup->addAttribute(Customer::ENTITY, 'claude_tmp_note', [
            'type' => 'varchar', 'label' => 'Claude customer note', 'input' => 'text', 'required' => false,
            'visible' => true, 'user_defined' => true, 'system' => false, 'position' => 999,
        ]);
        $attribute = $customerSetup->getEavConfig()->getAttribute(Customer::ENTITY, 'claude_tmp_note');
        $attribute->addData(['used_in_forms' => ['adminhtml_customer'], 'attribute_set_id' => 1, 'attribute_group_id' => 1]);
        $attribute->save();
        return $this;
    }

    public function revert()
    {
        $this->customerSetupFactory->create(['setup' => $this->setup])->removeAttribute(Customer::ENTITY, 'claude_tmp_note');
    }

    public static function getDependencies() { return []; }
    public function getAliases() { return []; }
}
