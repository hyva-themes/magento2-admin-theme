<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\ImportFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\ImportExport\Block\Adminhtml\Import\Edit;
use Magento\ImportExport\Block\Adminhtml\Import\Edit\Form as StockForm;
use Magento\ImportExport\Controller\Adminhtml\Import as ImportController;
use Magento\ImportExport\Model\Import;
use Psr\Log\LoggerInterface;

class ImportPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ImportFields $fields,
        private readonly Import $import,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->authorization->isAllowed(ImportController::ADMIN_RESOURCE)) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_import']);
            $update->load(['admin-1column', 'default', 'adminhtml_import_index']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $editor = $layout->getBlock('import.form.container');
            if (!$editor instanceof Edit || !in_array($editor::class, [Edit::class, Edit::class . '\\Interceptor'], true)
                || $editor->getTemplate() !== 'Magento_Backend::widget/form/container.phtml'
            ) {
                return false;
            }
            $source = $editor->getChildBlock('form');
            if (!$source instanceof StockForm || !in_array($source::class, [StockForm::class, StockForm::class . '\\Interceptor'], true)
                || $layout->getChildNames($editor->getNameInLayout()) !== [$source->getNameInLayout()]
            ) {
                return false;
            }
            $source->setTemplate('')->toHtml();
            $form = $source->getForm();
            if (!$form instanceof Form || $form->getMethod() !== 'post' || $form->getEnctype() !== 'multipart/form-data'
                || $form->getAction() !== $source->getUrl('adminhtml/import/validate')
                || ($data = $this->fields->translate($form, $this->import->getEntityBehaviors())) === null
            ) {
                return false;
            }

            foreach ($data['entities'] as $entity => &$settings) {
                $settings['sample'] = $source->getUrl('adminhtml/import/download', ['filename' => $entity]);
            }
            unset($settings);
            $this->prepared = $data + ['validate' => $form->getAction(), 'start' => $source->getUrl('adminhtml/import/start')];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the import form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
