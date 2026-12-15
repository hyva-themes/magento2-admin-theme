<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Backend\Block\Widget\Form\Renderer\Fieldset\Element as FieldRenderer;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Form\Element\Image;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit\Tab;
use Magento\Theme\Model\Theme;

/**
 * The General tab and toolbar of an editable theme. Editable means the toolbar has a save button, which Magento adds
 * for virtual themes and a module can add for a physical theme whose own tabs save through the same controller.
 */
class VirtualTheme
{
    private const SAVE = 'adminhtml/system_design_theme/save';
    private const DELETE = 'adminhtml/system_design_theme/delete';
    private const LITERAL = '\'((?:[^\'\x22\x5c\x00-\x1f]|\x5cu[0-9a-fA-F]{4})+)\'';

    public function __construct(
        private readonly ThemeEditorExtensions $extensions,
        private readonly PreparedAdminAction $actions,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @param array<string, Item> $buttons the toolbar buttons by button key
     * @throws LegacyFormRejected
     */
    public function prepare(Edit $editor, Tab\General $general, Theme $theme, array $buttons): array
    {
        $form = $editor->getChildBlock('form');
        if (!$form instanceof Edit\Form || $form->getTemplate() !== 'Magento_Backend::widget/form.phtml'
            || !isset($buttons['save_button'], $buttons['save_and_continue_button'])
        ) {
            throw new LegacyFormRejected('theme.editor.form');
        }

        $post = $this->prepareForm($form);
        $action = $editor->getUrl(self::SAVE);
        if (!$post || $post->getMethod() !== 'post' || $post->getEnctype() !== 'multipart/form-data'
            || $post->getAction() !== $action || $post->getElements()->count() !== 0
        ) {
            throw new LegacyFormRejected('theme.editor.form');
        }

        $details = $this->prepareForm($general);
        if (!$details || $details->getElements()->count() !== 1) {
            throw new LegacyFormRejected('theme.editor.field', ['tab' => 'general_section']);
        }

        $themeId = ['id' => $theme->getId()];
        $labels = [];
        foreach ($buttons as $key => $button) {
            $labels[$key] = (string) $button->getLabel();
        }

        return [
            'action' => $action,
            'continue' => $editor->getUrl(self::SAVE, ['back' => 'edit']),
            'reset' => isset($buttons['reset_button']) ? $editor->getUrl('adminhtml/system_design_theme/edit', $themeId) : '',
            'labels' => $labels,
            'id' => (int) $theme->getId(),
            'general' => $this->readGeneral($details, $theme),
        ] + $this->readDelete($editor, $buttons['delete_button'] ?? null, $theme);
    }

    /**
     * @throws LegacyFormRejected
     */
    private function readGeneral(Form $details, Theme $theme): array
    {
        $fieldset = $details->getElement('theme');
        if (!$fieldset instanceof Form\Element\Fieldset) {
            throw new LegacyFormRejected('theme.editor.field', ['tab' => 'general_section']);
        }

        $general = ['heading' => (string) $fieldset->getLegend(), 'fields' => [], 'title' => null, 'preview' => null];
        $found = [];
        foreach ($fieldset->getElements() as $element) {
            $id = (string) $element->getId();
            $found[$id] = true;
            switch ($id) {
                case 'theme_id':
                    if ($element->getType() !== 'hidden' || $element->getName() !== 'theme[theme_id]'
                        || (int) $element->getValue() !== (int) $theme->getId()
                    ) {
                        throw new LegacyFormRejected('theme.editor.field', ['field' => $id]);
                    }
                    break;
                case 'parent_title':
                case 'theme_path':
                    $general['fields'][] = $this->readOnly($element);
                    break;
                case 'theme_title':
                    if ($element->getType() === 'text' && $element->getName() === 'theme[theme_title]'
                        && $this->supportedControl($element)
                    ) {
                        $general['title'] = [
                            'label' => (string) $element->getLabel(),
                            'value' => (string) $element->getValue(),
                            'required' => (bool) $element->getRequired(),
                        ];
                    } else {
                        $general['fields'][] = $this->readOnly($element);
                    }
                    break;
                case 'preview_image':
                    $general['preview'] = $this->readPreview($element, $theme);
                    break;
                default:
                    if (!$this->extensions->ignoresField($id) || !in_array($element->getType(), ['note', 'label'], true)) {
                        throw new LegacyFormRejected('theme.editor.field', ['field' => $id]);
                    }
            }
        }
        if (!isset($found['theme_id'], $found['theme_title'])) {
            throw new LegacyFormRejected('theme.editor.field', ['tab' => 'general_section']);
        }

        return $general;
    }

    /**
     * @throws LegacyFormRejected
     */
    private function readOnly(AbstractElement $element): array
    {
        if (!in_array($element->getType(), ['note', 'label'], true) || $element->getBeforeElementHtml()
            || $element->getAfterElementHtml() || !$this->supportedRenderer($element)
        ) {
            throw new LegacyFormRejected('theme.editor.field', ['field' => (string) $element->getId()]);
        }
        $value = $element->getType() === 'note' ? $element->getText() : $element->getValue();

        return ['label' => (string) $element->getLabel(), 'value' => (string) $value];
    }

    /**
     * @throws LegacyFormRejected
     */
    private function readPreview(AbstractElement $element, Theme $theme): array
    {
        $reject = new LegacyFormRejected('theme.editor.field', ['field' => (string) $element->getId()]);
        $url = $theme->hasPreviewImage() ? (string) $theme->getThemeImage()->getPreviewImageUrl() : '';
        if ($element instanceof Image) {
            if ($element->getName() !== 'preview' || !$this->supportedControl($element)) {
                throw $reject;
            }
            return [
                'label' => (string) $element->getLabel(),
                'value' => (string) $element->getValue(),
                'url' => $url,
                'hint' => (string) $element->getNote(),
            ];
        }

        // A theme Magento does not let you edit shows its preview as a note with a thumbnail link.
        $stock = '<a href="' . $url . '" onclick="imagePreview(\'theme_preview_image\'); return false;">'
            . '<img width="50" src="' . $url . '" id="theme_preview_image" /></a>';

        if ($element->getType() !== 'note' || $url === '' || $element->getAfterElementHtml() !== $stock
            || $element->getBeforeElementHtml() || !$this->supportedRenderer($element)
        ) {
            throw $reject;
        }

        return ['label' => (string) $element->getLabel(), 'image' => $url];
    }

    /**
     * @throws LegacyFormRejected
     */
    private function readDelete(Edit $editor, ?Item $button, Theme $theme): array
    {
        $stock = $editor->getUrl(self::DELETE, ['id' => $theme->getId()]);
        $message = $theme->hasChildThemes() ? __('Are you sure you want to delete this theme?') : __('Are you sure you want to do this?');
        if ($button === null) {
            return ['delete' => '', 'deletePost' => false, 'deleteMessage' => (string) $message];
        }

        $match = [];
        if (!preg_match(
            '~\AdeleteConfirm\(\s*' . self::LITERAL . '\s*,\s*' . self::LITERAL . '(\s*,\s*\{(?:"data"|data):\s*\{\}\})?\s*\);?\z~D',
            (string) $button->getOnclick(),
            $match
        )) {
            throw new LegacyFormRejected('theme.editor.button', ['button' => 'delete_button']);
        }
        $text = json_decode('"' . $match[1] . '"', true);
        $url = json_decode('"' . $match[2] . '"', true);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Compares the URL of a button with Magento's own.
        if (is_string($url) && str_contains((string) parse_url($url, PHP_URL_PATH), '/system_design_theme/delete/')) {
            // Magento's delete action only accepts GET, whatever its default button sends.
            return ['delete' => $stock, 'deletePost' => false, 'deleteMessage' => (string) $message];
        }

        // A module's own delete action, which must be an admin action this user may call with that method.
        $post = !empty($match[3]);
        $resource = is_string($url) ? $this->actions->getResource($url, $post ? 'POST' : 'GET') : null;
        if (!is_string($text) || $resource === null || !$this->authorization->isAllowed($resource)) {
            throw new LegacyFormRejected('theme.editor.button', ['button' => 'delete_button']);
        }

        return [
            'delete' => $url,
            'deletePost' => $post,
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            'deleteMessage' => html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ];
    }

    private function prepareForm(Edit\Form|Tab\General $block): ?Form
    {
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        return $form instanceof Form ? $form : null;
    }

    private function supportedControl(AbstractElement $element): bool
    {
        return $element->getRenderer() instanceof FieldRenderer && !$element->getBeforeElementHtml()
            && !$element->getAfterElementHtml() && !$element->getDisabled() && !$element->getReadonly()
            && !$element->getOnchange() && !$element->getOnclick();
    }

    private function supportedRenderer(AbstractElement $element): bool
    {
        $renderer = $element->getRenderer();
        return !$renderer || $renderer instanceof FieldRenderer;
    }
}
