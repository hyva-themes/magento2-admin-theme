<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Set\Main\Formset;
use Magento\Catalog\Controller\Adminhtml\Product\Set;
use Magento\Catalog\Model\Entity\Product\Attribute\Group\AttributeMapperInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Eav\Api\AttributeSetRepositoryInterface;
use Magento\Eav\Api\Data\AttributeSetInterface;
use Magento\Eav\Model\Config;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutFactory;
use Psr\Log\LoggerInterface;

class AttributeSetPage implements RouteCapabilityInterface, ArgumentInterface
{
    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly AttributeSetRepositoryInterface $sets,
        private readonly Config $eav,
        private readonly Registry $registry,
        private readonly LayoutFactory $layouts,
        private readonly LegacyFields $fields,
        private readonly AttributeCollectionFactory $attributes,
        private readonly GroupCollectionFactory $groups,
        private readonly AttributeMapperInterface $attributeMapper,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        if (!$this->authorization->isAllowed(Set::ADMIN_RESOURCE) || $request->getParam('isAjax')) {
            return false;
        }
        $id = $request->getParam('id');
        $editing = $request->getActionName() === 'edit';
        if ($editing ? !((is_string($id) || is_int($id)) && ctype_digit((string) $id) && (int) $id > 0)
            : ($id !== null || $request->getActionName() !== 'add')
        ) {
            return false;
        }
        $id = (int) $id;
        if ($this->prepared !== null) {
            return $this->prepared['id'] === $id;
        }

        try {
            $type = $this->eav->getEntityType(ProductAttributeInterface::ENTITY_TYPE_CODE);
            $typeId = (int) $type->getId();
            $set = $editing ? $this->sets->get($id) : null;
            if ($set && (int) $set->getEntityTypeId() !== $typeId) {
                return false;
            }
            $form = $this->translateForm($typeId);
            if ($form === null) {
                return false;
            }

            $data = [
                'id' => $id,
                'action' => $this->urls->getUrl('catalog/product_set/save', $editing ? ['id' => $id] : []),
                'backUrl' => $this->urls->getUrl('catalog/product_set/index'),
            ] + $form;

            if ($set) {
                if (count($form['groups']) !== 1 || count($form['groups'][0]['fields']) !== 1 || $form['hidden']) {
                    return false;
                }
                $tree = $this->prepareTree($set);
                if ($tree === null) {
                    return false;
                }
                $data += [
                    'tree' => $tree,
                    'nameField' => $form['groups'][0]['fields'][0],
                    'deleteUrl' => $id === (int) $type->getDefaultAttributeSetId()
                        ? null
                        : $this->urls->getUrl('catalog/product_set/delete', ['id' => $id]),
                    'reset' => $this->urls->getUrl('catalog/product_set/edit', ['id' => $id]),
                ];
            }
            $this->prepared = $data;
        } catch (NoSuchEntityException) {
            return false;
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not prepare the attribute set.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function translateForm(int $typeId): ?array
    {
        $registered = $this->registry->registry('entityType');
        if ($registered !== null && (int) $registered !== $typeId) {
            return null;
        }
        if ($registered === null) {
            $this->registry->register('entityType', $typeId);
        }
        try {
            $layout = $this->layouts->create();
            $block = $layout->createBlock(Formset::class, 'hyva_attribute_set_preflight');
            $class = $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
            if ($class !== Formset::class) {
                return null;
            }
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof Form || $form->getMethod() !== 'post'
                || $form->getAction() !== $this->urls->getUrl('catalog/product_set/save')
                || !$form->getUseContainer()
            ) {
                return null;
            }
            $name = $form->getElement('attribute_set_name');
            if (!$name || $name->getType() !== 'text' || !$name->getRequired()
                || $name->getName() !== 'attribute_set_name' || $name->getDisabled()
            ) {
                return null;
            }
            $tokens = preg_split('/\s+/', trim((string) $name->getClass()), -1, PREG_SPLIT_NO_EMPTY);
            $name->setClass(implode(' ', array_diff($tokens, ['validate-no-html-tags'])));
            $name->setMaxlength(min(255, (int) $name->getMaxlength() ?: 255));

            return $this->fields->translate($form);
        } finally {
            if ($registered === null) {
                $this->registry->unregister('entityType');
            }
        }
    }

    private function prepareTree(AttributeSetInterface $set): ?array
    {
        $original = $this->registry->registry('current_attribute_set');
        if ($original !== null && (int) $original->getId() !== (int) $set->getAttributeSetId()) {
            return null;
        }
        if ($original === null) {
            $this->registry->register('current_attribute_set', $set);
        }
        try {
            return $this->attributeTree((int) $set->getAttributeSetId());
        } finally {
            if ($original === null) {
                $this->registry->unregister('current_attribute_set');
            }
        }
    }

    private function attributeTree(int $id): ?array
    {
        $groups = [];
        foreach ($this->groups->create()->setAttributeSetFilter($id)->setSortOrder() as $group) {
            $attributes = [];
            foreach ($this->attributes->create()->setAttributeGroupFilter((int) $group->getId())->addVisibleFilter() as $attribute) {
                $node = $this->mapAttribute($attribute, true);
                if ($node === null) {
                    return null;
                }
                $attributes[] = $node;
            }
            $groups[] = [
                'id' => (string) $group->getId(),
                'name' => (string) $group->getAttributeGroupName(),
                'attributes' => $attributes,
            ];
        }

        $unassigned = [];
        $assigned = [0, ...$this->attributes->create()->setAttributeSetFilter($id)->getAllIds()];
        foreach ($this->attributes->create()->setAttributesExcludeFilter($assigned)->addVisibleFilter() as $attribute) {
            $node = $this->mapAttribute($attribute, false);
            if ($node === null) {
                return null;
            }
            $unassigned[] = $node;
        }

        return ['groups' => $groups, 'unassigned' => $unassigned];
    }

    private function mapAttribute(Attribute $attribute, bool $assigned): ?array
    {
        $node = $this->attributeMapper->map($attribute);
        if (empty($node['allowDrag']) || !isset($node['is_unassignable'])) {
            return null;
        }

        return [
            'id' => (int) $node['id'],
            'name' => (string) $node['text'],
            'entityId' => $assigned ? (int) ($node['entity_id'] ?? 0) : 0,
            'removable' => (bool) $node['is_unassignable'],
        ];
    }
}
