<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Widget\Form\Renderer\Fieldset\Element as FieldRenderer;
use Magento\Backend\Block\Widget\Form\Renderer\Fieldset as FieldsetRenderer;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Form\Element\Image;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Form\Element\Links;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tab;
use Magento\Theme\Helper\Theme as ThemeAssets;
use Magento\Theme\Helper\Storage as ThemeStorage;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\Wysiwyg\Storage;

class VirtualTheme
{
    public function __construct(private readonly ThemeAssets $assets)
    {
    }

    public function prepare(Edit $editor, Tab\General $general, Tab\Css $css, Tab\Js $js, Theme $theme, array $buttons): array
    {
        $form = $editor->getChildBlock('form');
        if (!$form instanceof Edit\Form || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || $css->getTemplate() !== 'Magento_Theme::tabs/css.phtml'
            || !isset($buttons['save_button'], $buttons['save_and_continue_button'], $buttons['reset_button'])
        ) {
            return [];
        }

        $post = $this->prepareForm($form);
        $action = $editor->getUrl('adminhtml/system_design_theme/save');
        if (!$post || $post->getMethod() !== 'post' || $post->getEnctype() !== 'multipart/form-data'
            || $post->getAction() !== $action || $post->getElements()->count() !== 0
        ) {
            return [];
        }

        $details = $this->prepareForm($general);
        $css->setFiles($this->assets->getCssAssets($theme));
        $styles = $this->prepareForm($css);
        $scripts = $this->prepareScripts($js, $theme);
        $readOnly = array_keys(array_filter(['parent_title' => $theme->getParentId(), 'theme_path' => $theme->getThemePath()]));
        if (!$details || !$styles || !$scripts || $details->getElements()->count() !== 1 || $styles->getElements()->count() !== 2
            || !$this->matchesFields($details, 'theme', ['theme_id', ...$readOnly, 'theme_title', 'preview_image'])
            || !$this->matchesFields($styles, 'theme_css', ['theme_css_view_assets'])
            || !$this->matchesFields($styles, 'custom_css', [
                'css_file_uploader', 'css_uploader_button', 'css_download_button',
                'css_browse_image_button', 'css_browse_font_button', 'custom_css_content',
            ])
        ) {
            return [];
        }

        $id = $details->getElement('theme_id');
        $title = $details->getElement('theme_title');
        $preview = $details->getElement('preview_image');
        $source = $styles->getElement('custom_css_content');
        $assets = $styles->getElement('theme_css_view_assets');
        $upload = $styles->getElement('css_file_uploader');
        if ($id->getType() !== 'hidden' || $id->getName() !== 'theme[theme_id]' || (int) $id->getValue() !== (int) $theme->getId()
            || $title->getType() !== 'text' || $title->getName() !== 'theme[theme_title]'
            || !$preview instanceof Image || $preview->getName() !== 'preview'
            || $source->getType() !== 'textarea' || $source->getName() !== 'custom_css_content'
            || !$assets instanceof Links || $upload->getName() !== 'css_file_uploader'
            || !$this->supportedControl($title) || !$this->supportedControl($preview) || !$this->supportedControl($source)
        ) {
            return [];
        }

        $themeId = ['id' => $theme->getId()];
        $assetId = ['theme_id' => $theme->getId()];
        $fields = [];
        foreach ($readOnly as $fieldId) {
            $field = $details->getElement($fieldId);
            $fields[] = [
                'label' => (string) $field->getLabel(),
                'value' => (string) ($field->getType() === 'note' ? $field->getText() : $field->getValue()),
            ];
        }

        return [
            'action' => $action,
            'continue' => $editor->getUrl('adminhtml/system_design_theme/save', ['back' => 'edit']),
            'reset' => $editor->getUrl('adminhtml/system_design_theme/edit', $themeId),
            'delete' => isset($buttons['delete_button']) ? $editor->getUrl('adminhtml/system_design_theme/delete', $themeId) : '',
            'deleteMessage' => $theme->hasChildThemes() ? __('Are you sure you want to delete this theme?') : __('Are you sure you want to do this?'),
            'labels' => $buttons,
            'id' => (int) $id->getValue(),
            'scripts' => $scripts,
            'general' => [
                'heading' => (string) $details->getElement('theme')->getLegend(),
                'fields' => $fields,
                'title' => ['label' => (string) $title->getLabel(), 'value' => (string) $title->getValue(), 'required' => (bool) $title->getRequired()],
                'preview' => [
                    'label' => (string) $preview->getLabel(),
                    'value' => (string) $preview->getValue(),
                    'url' => $theme->hasPreviewImage() ? $theme->getThemeImage()->getPreviewImageUrl() : '',
                    'hint' => (string) $preview->getNote(),
                ],
            ],
            'css' => [
                'heading' => (string) $styles->getElement('custom_css')->getLegend(),
                'assetLabel' => (string) $assets->getLabel(),
                'assets' => (array) $assets->getValues(),
                'label' => (string) $source->getLabel(),
                'content' => (string) $source->getValue(),
                'upload' => $css->getUrl('adminhtml/system_design_theme/uploadcss'),
                'uploadLabel' => (string) $upload->getLabel(),
                'uploadHint' => (string) $upload->getNote(),
                'browsers' => $this->assetBrowsers($css, (int) $theme->getId()),
                'download' => $styles->getElement('css_download_button')->getDisabled() || !(string) $source->getValue()
                    ? '' : $css->getUrl('adminhtml/system_design_theme/downloadCustomCss', $assetId),
            ],
        ];
    }

    private function assetBrowsers(Tab\Css $css, int $themeId): array
    {
        $browsers = [];
        foreach ([Storage::TYPE_IMAGE => __('Images Assets'), Storage::TYPE_FONT => __('Fonts Assets')] as $type => $label) {
            $params = [ThemeStorage::PARAM_THEME_ID => $themeId, ThemeStorage::PARAM_CONTENT_TYPE => $type,
                ThemeAssetDirectory::PARAM => '1'];
            $routes = [];
            foreach (['contents', 'upload', 'newFolder', 'deleteFiles', 'deleteFolder', 'onInsert'] as $action) {
                $routes[$action] = $css->getUrl('adminhtml/system_design_wysiwyg_files/' . $action, $params);
            }
            $browsers[$type] = ['label' => (string) $label, 'routes' => $routes];
        }
        return $browsers;
    }

    private function prepareScripts(Tab\Js $block, Theme $theme): array
    {
        $renderer = $block->getChildBlock('theme_edit_tabs_tab_js_tab_content');
        if ($block->getTemplate() !== 'Magento_Theme::tabs/js.phtml' || !$renderer instanceof FieldsetRenderer
            || $renderer->getTemplate() !== 'Magento_Theme::tabs/fieldset/js.phtml'
        ) {
            return [];
        }
        $form = $this->prepareForm($block);
        $endpoint = $block->getJsUploadUrl();
        if (!$form || $form->getElements()->count() !== 1
            || !$this->matchesFields($form, 'theme_js', ['js_fieldset_javascript_content', 'js_files_uploader', 'js_uploader_button'])
            || $form->getElement('js_fieldset_javascript_content')->getRenderer() !== $renderer
            || $endpoint !== $block->getUrl('adminhtml/system_design_theme/uploadjs', ['id' => $theme->getId()])
        ) {
            return [];
        }

        $files = [];
        foreach ((array) $renderer->getJsFiles() as $file) {
            if (!is_array($file) || array_diff_key($file, ['id' => true, 'name' => true, 'temporary' => true])
                || !ctype_digit((string) ($file['id'] ?? '')) || (int) $file['id'] < 1 || isset($files[(int) $file['id']])
                || !is_string($file['name'] ?? null) || $file['name'] === '' || !ctype_digit((string) ($file['temporary'] ?? ''))
            ) {
                return [];
            }
            $files[(int) $file['id']] = $file;
        }
        $upload = $form->getElement('js_files_uploader');

        return [
            'heading' => (string) $form->getElement('theme_js')->getLegend(),
            'files' => array_values($files),
            'upload' => $endpoint,
            'uploadLabel' => (string) $upload->getLabel(),
            'uploadHint' => (string) $upload->getNote(),
        ];
    }

    private function prepareForm(Edit\Form|Tab\General|Tab\Css|Tab\Js $block): ?Form
    {
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        return $form instanceof Form ? $form : null;
    }

    private function matchesFields(Form $form, string $fieldset, array $expected): bool
    {
        $group = $form->getElement($fieldset);
        if (!$group instanceof Form\Element\Fieldset) {
            return false;
        }
        $actual = [];
        foreach ($group->getElements() as $element) {
            $actual[] = $element->getId();
        }
        return $actual === $expected;
    }

    private function supportedControl(AbstractElement $element): bool
    {
        return $element->getRenderer() instanceof FieldRenderer && !$element->getBeforeElementHtml()
            && !$element->getAfterElementHtml() && !$element->getDisabled() && !$element->getReadonly()
            && !$element->getOnchange() && !$element->getOnclick();
    }
}
