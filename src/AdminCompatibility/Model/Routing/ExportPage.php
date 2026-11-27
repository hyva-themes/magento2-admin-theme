<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Form\ExportFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminCompatibility\Model\Grid\UiListing;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\ImportExport\Block\Adminhtml\Export\Edit;
use Magento\ImportExport\Block\Adminhtml\Export\Edit\Form as StockForm;
use Magento\ImportExport\Controller\Adminhtml\Export;
use Psr\Log\LoggerInterface;

class ExportPage implements ThemeRouteCapabilityInterface, SourceInterface
{
    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ExportFields $fields,
        private readonly UiListing $files,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->authorization->isAllowed(Export::ADMIN_RESOURCE)) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_export']);
            $update->load(['admin-1column', 'default', 'adminhtml_export_index']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $editor = $layout->getBlock('export.form.container');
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
            if (!$form instanceof Form || $form->getMethod() !== 'post' || $form->getAction() !== $source->getUrl('adminhtml/export/getFilter')
                || ($data = $this->fields->settings($form)) === null || !$this->files->prepare($request)
            ) {
                return false;
            }
            $this->prepared = $data + ['filterAction' => $form->getAction(), 'action' => $source->getUrl('adminhtml/export/export')];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the export form.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->files->getGrid();
    }
}
