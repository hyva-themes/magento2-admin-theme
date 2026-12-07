<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Form\OriginalToolbarActions;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Config\DataFactory;

class Form
{
    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization,
        private readonly Manager $modules,
        private readonly ResolverInterface $locale,
        private readonly FormFields $fields,
        private readonly SaveActions $saveActions,
        private readonly OriginalToolbarActions $originalToolbar,
        private readonly DeleteAction $deleteAction,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly PageRevision $revisions,
        private readonly array $externalEditor = [],
        private readonly ?ExternalEditorAccessInterface $editorAccess = null
    ) {
    }

    public function prepare(string $kind, int $id, array $draft = [], ?string $flow = null): ?array
    {
        $namespace = 'cms_' . $kind . '_form';
        $idField = $kind . '_id';
        $buttons = $this->prepareButtons($namespace, $kind, $id);
        if ($buttons === null) {
            return null;
        }

        $context = $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create($namespace, null, [
            'context' => $context,
            'structure' => $this->structures->create(),
        ]);
        $this->prepareComponent($form);

        $provider = $context->getDataProvider();
        $saveUrl = $provider->getConfigData()['submit_url'] ?? '';
        $expectedUrl = $this->url->getUrl('cms/' . $kind . '/save');
        if ($provider->getPrimaryFieldName() !== $idField || $provider->getRequestFieldName() !== $idField
            || $saveUrl !== $expectedUrl
        ) {
            $this->diagnostics->record('form-data-provider-unsupported', [
                'component' => $namespace, 'class' => $provider::class,
            ]);
            return null;
        }

        $record = $form->getDataSourceData()['data'] ?? [];
        if (!is_array($record) || (int) ($record[$idField] ?? 0) !== $id
            || ($id && !is_string($record['title'] ?? null))
        ) {
            return null;
        }

        $editorType = 'cms_' . $kind;
        $translate = fn (array $values): ?array => $this->fields->prepare(
            $form,
            $record,
            $idField,
            $id,
            $values,
            $this->editorAccess?->canCreate($editorType) ?? true
        );
        $translated = $translate($draft);
        if ($translated === null) {
            return null;
        }
        if ($kind === 'page' && $id && $flow !== null) {
            $saved = $draft ? $translate([]) : $translated;
            if ($saved === null) {
                return null;
            }
            $translated['hidden'][PageRevision::FIELD] = $this->revisions->issue($flow, $saved['groups']);
        }

        return [
            'id' => $id,
            'kind' => $kind,
            'title' => $record['title'] ?? ($kind === 'page' ? __('New Page') : __('New Block')),
            'draft' => (bool) $draft,
            'contentDraft' => array_key_exists('content', $draft),
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'saveUrl' => $saveUrl,
            'saveActions' => $buttons['save'],
            'originalActions' => $buttons['original'],
            'deleteAction' => $buttons['delete'],
            'backUrl' => $this->url->getUrl('cms/' . $kind . '/index'),
            'liveviewUrl' => $id && $translated['savedLiveview']
                && !empty($this->externalEditor['route'])
                && $this->modules->isEnabled($this->externalEditor['module'])
                && $this->authorization->isAllowed($this->externalEditor['resource'])
                && ($this->editorAccess?->canOpen($editorType) ?? true)
                    ? $this->url->getUrl($this->externalEditor['route'], ['type' => $editorType, 'id' => $id])
                    : '',
            'editorLabel' => $this->externalEditor['label'] ?? '',
        ] + $translated;
    }

    private function prepareButtons(string $namespace, string $kind, int $id): ?array
    {
        $type = ucfirst($kind);
        $declaration = $this->uiConfig->create(['componentName' => $namespace])->get($namespace);
        $buttons = $declaration['arguments']['data']['buttons'] ?? [];
        $prefix = 'Magento\\Cms\\Block\\Adminhtml\\' . $type . '\\Edit\\';
        $allowed = [
            'save' => $prefix . 'SaveButton',
            'delete' => $prefix . 'DeleteButton',
            'back' => $prefix . 'BackButton',
        ];

        $original = $this->originalToolbar->prepare($buttons, $allowed, $namespace);
        if ($original === null || !isset($buttons['save'])) {
            return null;
        }
        $save = $this->saveActions->prepare($buttons['save'], $namespace, $kind);
        $delete = $this->deleteAction->prepare($buttons['delete'] ?? null, $kind, $id);

        return $save === null || $delete === null ? null : ['save' => $save, 'delete' => $delete, 'original' => $original];
    }

    private function prepareComponent(UiComponentInterface $component): void
    {
        foreach ($component->getChildComponents() as $child) {
            $this->prepareComponent($child);
        }
        $component->prepare();
    }
}
