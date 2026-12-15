<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config;

use Magento\Config\Block\System\Config\Form;
use Magento\Config\Model\Config\Structure\Element\Dependency\Field as Dependency;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\Data\Form\AbstractForm;
use Magento\Framework\Data\Form\Element\Fieldset;

class PreparedForm extends Form
{
    private array $dependencies = [];
    private array $fieldPaths = [];
    private array $groupData = [];

    public function getSectionCode()
    {
        return $this->getData('section');
    }

    public function getDependencies(string $elementId): array
    {
        return $this->dependencies[$elementId] ?? [];
    }

    public function getFieldPath(string $elementId): string
    {
        return $this->fieldPaths[$elementId] ?? '';
    }

    /**
     * The structure data of each group on the form, by its fieldset id (LockedRows reads the fields Magento leaves
     * out at this scope from it). Cloned field sets are left out.
     *
     * @return array<string, array>
     */
    public function getGroupData(): array
    {
        return $this->groupData;
    }

    public function initFields(Fieldset $fieldset, Group $group, Section $section, $fieldPrefix = '', $labelPrefix = '')
    {
        // Taken first: subgroups reuse the same structure element while their fields are added.
        if ($fieldPrefix === '' && !$group->shouldCloneFields()) {
            $this->groupData[(string) $fieldset->getId()] = $group->getData();
        }

        return parent::initFields($fieldset, $group, $section, $fieldPrefix, $labelPrefix);
    }

    protected function _initGroup(Group $group, Section $section, AbstractForm $form)
    {
        $paths = $this->getData('included_group_paths');
        if ($paths === null || isset($paths[$group->getPath()])) {
            parent::_initGroup($group, $section, $form);
        }
    }

    protected function _initElement(Field $field, Fieldset $fieldset, $path, $fieldPrefix = '', $labelPrefix = '')
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.DiscouragedWithAlternative -- This is a config path, not a filesystem path.
        $included = $this->getData('included_group_paths')[dirname($field->getPath())] ?? true;
        if (is_array($included) && !isset($included[$field->getId()])) {
            return;
        }
        $this->fieldPaths[$this->_generateElementId($field->getPath($fieldPrefix))] = $path;
        parent::_initElement($field, $fieldset, $path, $fieldPrefix, $labelPrefix);
    }

    protected function _populateDependenciesBlock(array $dependencies, $elementId, $elementName): void
    {
        $this->dependencies[$elementId] = array_values(array_map(static fn (Dependency $dependency): array => [
            'id' => $dependency->getId(),
            'values' => array_map('strval', $dependency->getValues()),
            'negative' => (bool) $dependency->isNegative(),
        ], $dependencies));
    }
}
