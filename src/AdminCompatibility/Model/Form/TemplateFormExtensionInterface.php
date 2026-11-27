<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Template;
use Magento\Framework\Data\Form;
use Magento\Framework\View\LayoutInterface;

interface TemplateFormExtensionInterface
{
    public function layoutBlockNames(): array;

    /**
     * Return alternate editor metadata, an empty array when absent, or null for an unsupported form.
     */
    public function prepare(LayoutInterface $layout, Form $form, Template $editor, int $id): ?array;

    public function draftFlags(): array;

    public function restore(Form $form, array $draft): bool;
}
