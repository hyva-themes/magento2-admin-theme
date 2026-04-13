<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\Block\Adminhtml\Editor;

use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Form\Generic;
use Magento\Cms\Model\Wysiwyg\Config as WysiwygConfig;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Registry;

class Form extends Generic
{
    private WysiwygConfig $wysiwygConfig;

    public function __construct(
        Context $context,
        Registry $registry,
        FormFactory $formFactory,
        WysiwygConfig $wysiwygConfig,
        array $data = []
    ) {
        parent::__construct($context, $registry, $formFactory, $data);
        $this->wysiwygConfig = $wysiwygConfig;
    }

    protected function _prepareForm(): self
    {
        $form = $this->_formFactory->create(
            [
            'data' => [
                'id' => 'hyva-editor-form',
                'action' => '#',
                'method' => 'post',
            ],
            ]
        );

        $config = $this->wysiwygConfig->getConfig(
            [
            'add_variables' => false,
            'add_widgets' => false,
            'add_images' => true,
            'add_directives' => true,
            'height' => '500px',
            ]
        );

        $form->addField(
            'editor_content',
            'editor',
            [
                'name' => 'editor_content',
                'label' => __('Content'),
                'title' => __('Content'),
                'style' => 'height:500px;',
                'required' => false,
                'config' => $config,
                'wysiwyg' => true,
                'value' => (string) $this->getRequest()->getParam('value', ''),
            ]
        );

        $form->setUseContainer(false);
        $this->setForm($form);

        return parent::_prepareForm();
    }
}
