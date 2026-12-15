<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Theme\Block\Adminhtml\Design\Config\Edit as Buttons;
use Magento\Theme\Model\Design\Config\DataProvider;
use Magento\Ui\Config\DataFactory;

class Configuration
{
    public const FORM_NAMESPACE = 'design_config_form';

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly UrlInterface $url,
        private readonly ConfigurationFields $fields
    ) {
    }

    public function prepare(string $scope, int $scopeId, string $scopeTitle): ?array
    {
        $namespace = self::FORM_NAMESPACE;
        $declaration = $this->uiConfig->create(['componentName' => $namespace])->get($namespace)['arguments']['data'] ?? [];
        if (($declaration['buttons'] ?? []) != [
            'back' => Buttons\BackButton::class,
            'save' => Buttons\SaveButton::class,
            'save_and_continue' => Buttons\SaveAndContinueButton::class,
        ] || ($declaration['js_config']['component'] ?? null) !== 'Magento_Ui/js/form/form'
            || ($declaration['template'] ?? null) !== 'templates/form/collapsible'
        ) {
            return null;
        }

        $context = $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create($namespace, null, ['context' => $context, 'structure' => $this->structures->create()]);
        $this->prepareComponent($form);
        $provider = $context->getDataProvider();
        $expected = $this->url->getUrl('theme/design_config/save');
        if (!$provider instanceof DataProvider || $provider->getPrimaryFieldName() !== 'scope'
            || $provider->getRequestFieldName() !== 'scope' || ($provider->getConfigData()['submit_url'] ?? null) !== $expected
        ) {
            return null;
        }

        $data = $form->getDataSourceData()['data'] ?? [];
        $dataScopeId = $data['scope_id'] ?? ($scope === 'default' ? 0 : -1);
        if (($data['scope'] ?? null) !== $scope || (int) $dataScopeId !== $scopeId) {
            return null;
        }
        unset($data['scope'], $data['scope_id']);
        $groups = $this->fields->translate($form, $data);
        if ($groups === null) {
            return null;
        }

        return [
            'groups' => $groups,
            'scope' => $scope,
            'scopeId' => $scopeId,
            'scopeTitle' => $scopeTitle,
            'action' => $expected,
            'backUrl' => $this->url->getUrl('theme/design_config/index'),
        ];
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
