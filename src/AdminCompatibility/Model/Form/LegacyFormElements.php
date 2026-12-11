<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset as StoreSwitcherFieldset;
use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset\Element as StoreSwitcherElement;
use Magento\Backend\Block\Widget\Form\Renderer;
use Magento\Framework\Data\Form;
use Magento\Framework\Data\Form\Element;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\PageBuilder\Block\Element\Editor as PageBuilderEditor;

/**
 * Reads the elements of a Magento PHP form (Magento\Framework\Data\Form) into the native form's sections and fields.
 *
 * Only Magento's own element classes, renderers and validation classes are read. Anything else either has a
 * declaration in LegacyFormExtensions or rejects the whole form with a `form.legacy.*` reason.
 */
class LegacyFormElements
{
    private const STOCK_TYPES = [
        Element\Text::class => 'text',
        Element\Textarea::class => 'textarea',
        Element\Select::class => 'select',
        Element\Multiselect::class => 'multiselect',
        Element\Hidden::class => 'hidden',
        Element\Checkbox::class => 'checkbox',
        Element\Checkboxes::class => 'checkboxes',
        Element\Radios::class => 'radios',
        Element\Date::class => 'date',
        Element\Label::class => 'label',
        Element\Note::class => 'note',
        Element\Password::class => 'password',
        Element\Editor::class => 'editor',
        PageBuilderEditor::class => 'editor',
        Element\Image::class => 'image',
        Element\Time::class => 'time',
        Element\Imagefile::class => 'upload',
        Element\File::class => 'upload',
    ];
    private const DISPLAY_TYPES = ['label', 'note'];
    private const NOTE_TEMPLATE = 'Hyva_AdminCompatibility::form/field/legacy-note.phtml';
    private const IMAGE_TEMPLATE = 'Hyva_AdminCompatibility::form/field/legacy-image.phtml';
    private const TIME_TEMPLATE = 'Hyva_AdminCompatibility::form/field/legacy-time.phtml';
    private const DATE_TOKENS = 'y{1,4}|M{1,2}|d{1,2}';
    private const TIME_TOKENS = 'H{1,2}|h{1,2}|m{1,2}|s{1,2}|a';
    private const RENDERERS = [Renderer\Element::class, Renderer\Fieldset::class, Renderer\Fieldset\Element::class];
    private const SCRIPT_ATTRIBUTES = [
        'onclick', 'onchange', 'onblur', 'onfocus', 'onkeydown', 'onkeyup', 'onkeypress', 'oninput', 'onselect',
        'data-mage-init', 'data-validate', 'data-role', 'data-action', 'data-form-part',
    ];
    // Classes Magento's admin form styles; every other class is checked against the validation rules below.
    private const STYLE_CLASSES = [
        'input-text', 'input-select', 'select', 'multiselect', 'textarea', 'checkbox', 'radio', 'input-file',
        'admin__control-text', 'admin__control-select', 'admin__control-multiselect', 'admin__control-textarea',
        'admin__control-checkbox', 'admin__control-radio', 'qty', 'fieldset-wide', 'input-short', 'input-long',
        'disabled', 'required', 'small', 'width-auto',
    ];
    // Rules of mage/validation.js and mage/backend/validation.js that a class name activates.
    private const RULES = [
        'alphanumeric', 'credit-card-types', 'dateITA', 'dateNL', 'datetime-validation', 'email2', 'greater-than-equals-to',
        'integer', 'ipv4', 'ipv6', 'less-than-equals-to', 'letters-only', 'letters-with-basic-punc', 'max-words',
        'min-words', 'mobileUK', 'no-marginal-whitespace', 'no-whitespace', 'not-negative-amount',
        'password-not-equal-to-user-name', 'pattern', 'phoneUK', 'phoneUS', 'range-words', 'stripped-min-length', 'time',
        'time12h', 'url2', 'vinUS', 'zip-range', 'required-number', 'validate-rating',
    ];
    private const NATIVE_RULES = [
        'validate-number', 'validate-digits', 'validate-zero-or-greater', 'validate-url', 'validate-code',
        'no-marginal-whitespace',
    ];

    public function __construct(
        private readonly LegacyFormExtensions $extensions,
        private readonly FieldExtensions $fieldExtensions,
        private readonly LegacyFields $legacyFields,
        private readonly TimezoneInterface $timezone,
        private readonly ResolverInterface $locale,
        private readonly ?LegacyElementRecognisers $recognisers = null
    ) {
    }

    /** @var array<string, array<string, string>> */
    private array $allowedScripts = [];

    /**
     * Runs a translation in which the given inline scripts are accepted: [element ID => [attribute => exact script]],
     * declared by a companion whose behaviour the native form carries.
     */
    public function withScripts(array $scripts, callable $translate): mixed
    {
        $before = $this->allowedScripts;
        $this->allowedScripts = $scripts;
        try {
            return $translate();
        } finally {
            $this->allowedScripts = $before;
        }
    }

    /**
     * @return array{groups: array<int, array{label: string, fields: array}>, hidden: array<int, array>}
     * @throws LegacyFormRejected
     */
    public function translate(Form $form, string $section = ''): array
    {
        $groups = [];
        $hidden = [];
        $loose = [];
        foreach ($form->getElements() as $element) {
            if ($element instanceof Element\Fieldset) {
                array_push($groups, ...$this->fieldset($element));
                continue;
            }
            foreach ($this->element($element) as $field) {
                if ($field['type'] === 'hidden') {
                    $hidden[] = $field;
                } else {
                    $loose[] = $field;
                }
            }
        }
        if ($loose) {
            array_unshift($groups, ['label' => '', 'fields' => $loose]);
        }
        foreach ($groups as $index => $group) {
            $visible = array_filter($group['fields'], static fn (array $field): bool => $field['type'] !== 'hidden');
            if (!$visible) {
                // A fieldset of hidden inputs posts them; it shows nothing.
                array_push($hidden, ...$group['fields']);
                unset($groups[$index]);
            }
        }
        $groups = array_values($groups);
        if ($section !== '') {
            foreach ($groups as $index => $group) {
                if (count($groups) === 1 || $group['label'] === '') {
                    $groups[$index]['label'] = $section;
                }
            }
        }

        return ['groups' => $groups, 'hidden' => $hidden];
    }

    /**
     * Read one element as Magento renders it. Adapters call stock() for the stock part of their own element.
     *
     * @return array<int, array>
     * @throws LegacyFormRejected
     */
    public function element(AbstractElement $element): array
    {
        $class = $this->className($element);
        $renderer = $element->getRenderer();
        $rendererClass = $renderer ? $this->className($renderer) : '';
        $declaration = $this->extensions->element($class);
        $rendererDeclaration = $rendererClass !== '' ? $this->extensions->element($rendererClass) : null;
        // An element adapter reads the element whatever its renderer; a renderer adapter reads the elements it renders.
        $adapter = $declaration instanceof LegacyElementAdapterInterface ? $declaration
            : ($rendererDeclaration instanceof LegacyElementAdapterInterface ? $rendererDeclaration : null);
        if ($adapter !== null) {
            $fields = $adapter->translate($element, $this);
            if (!is_array($fields) || array_filter($fields, static fn ($field): bool => !is_array($field)
                || !isset($field['type'], $field['name'], $field['id']) || !is_string($field['name']))
            ) {
                throw new LegacyFormRejected('form.legacy.element_adapter', ['element' => (string) $element->getId(), 'class' => $class]);
            }
            return array_values($fields);
        }
        // Stock elements a module dresses with its own markup, recognised by that markup (LegacyElementRecognisers).
        $recognised = $this->recognisers?->translate($element, $this);
        if ($recognised !== null) {
            return $recognised;
        }
        if (!empty($declaration['ignore'])) {
            if ((string) $element->getData('name') !== '') {
                throw new LegacyFormRejected('form.legacy.element_ignored', ['element' => (string) $element->getId()]);
            }
            return [];
        }
        $type = $this->stockType($element);
        if ($renderer && !$this->isStockRenderer($element, $rendererClass, $type)
            && !(is_array($rendererDeclaration) && ($rendererDeclaration['as'] ?? null) === 'default')
        ) {
            throw new LegacyFormRejected('form.legacy.element_renderer', [
                'element' => (string) $element->getId(), 'class' => $rendererClass,
            ]);
        }

        return $this->stock($element, $type);
    }

    /**
     * The stock type an element is read as: its own Magento class, or a custom class declared `as` a stock type.
     *
     * @throws LegacyFormRejected
     */
    public function stockType(AbstractElement $element): string
    {
        $class = $this->className($element);
        $type = self::STOCK_TYPES[$class] ?? null;
        $declaration = $this->extensions->element($class);
        $as = is_array($declaration) ? ($declaration['as'] ?? null) : null;
        if ($type === null && is_string($as) && !in_array($as, ['editor', 'upload'], true)
            && in_array($as, self::STOCK_TYPES, true)
        ) {
            $type = $as;
        }
        if ($type === null) {
            throw new LegacyFormRejected('form.legacy.element_type', [
                'element' => (string) $element->getId(), 'class' => $class, 'type' => (string) $element->getType(),
            ]);
        }
        return $type;
    }

    /**
     * Read an element of a stock type, with the hidden marker Magento posts for a disabled checkbox when it has one.
     * A renderer adapter calls this for the control its renderer prints.
     *
     * @return array<int, array>
     * @throws LegacyFormRejected
     */
    public function stock(AbstractElement $element, ?string $type = null): array
    {
        $field = $this->field($element, $type ?? $this->stockType($element));
        $marker = $field['disabledMarker'] ?? null;
        unset($field['disabledMarker']);
        return $marker === null ? [$field] : [$field, [
            'type' => 'hidden', 'id' => $field['id'] . '-disabled', 'name' => $marker, 'scope' => $marker, 'value' => '',
            'notice' => '', 'validation' => [], 'disabled' => false, 'required' => false, 'omitUntouched' => false,
        ]];
    }

    /**
     * @throws LegacyFormRejected
     */
    public function field(AbstractElement $element, string $type): array
    {
        $id = (string) $element->getId();
        $reject = static fn (string $code, array $context = []) => new LegacyFormRejected($code, ['element' => $id] + $context);
        if ($type === 'upload') {
            throw $reject('form.legacy.element_upload', ['class' => $this->className($element)]);
        }
        if ($type === 'editor') {
            if ($element->isEnabled() || $element->getType() !== 'textarea') {
                throw $reject('form.legacy.element_editor');
            }
            $type = 'textarea';
        }
        if ($element->getBeforeElementHtml()) {
            throw $reject('form.legacy.element_html');
        }
        foreach (self::SCRIPT_ATTRIBUTES as $attribute) {
            $script = $element->getData($attribute);
            if (is_string($script) && isset($this->allowedScripts[$id][$attribute])
                && trim($script) === trim($this->allowedScripts[$id][$attribute])
            ) {
                continue;
            }
            if ($script !== null && $script !== '' && $script !== false) {
                throw $reject('form.legacy.element_script', ['attribute' => $attribute]);
            }
        }
        $style = strtolower((string) $element->getStyle());
        if (str_contains($style, 'display') || str_contains($style, 'visibility')) {
            throw $reject('form.legacy.element_style');
        }
        // getAfterElementHtml() adds the scripts Magento prints for the style and event attributes checked above.
        $after = $this->plainText($element->getData('after_element_html'));
        $note = $this->plainText($element->getNote());
        if ($after === null || $note === null) {
            throw $reject('form.legacy.element_html');
        }
        $notice = trim($note . ($note !== '' && $after !== '' ? ' ' : '') . $after);

        $rawName = (string) $element->getData('name');
        $name = in_array($type, self::DISPLAY_TYPES, true) ? '' : (string) $element->getName();
        if (in_array($type, ['multiselect', 'checkboxes', 'time'], true)) {
            if (!str_ends_with($name, '[]')) {
                throw $reject('form.legacy.element_name', ['name' => $rawName]);
            }
            $name = substr($name, 0, -2);
        }
        // A hidden input named like a list (Magento's single website, `website_ids[]`) posts its one value as the list.
        $list = $type === 'hidden' && str_ends_with($name, '[]') && is_scalar($element->getValue()) ? '[]' : '';
        $name = $list === '' ? $name : substr($name, 0, -2);
        if ($name !== '' && !preg_match('/\A[a-zA-Z0-9_]+(?:\[[a-zA-Z0-9_]+\])*\z/', $name)) {
            throw $reject('form.legacy.element_name', ['name' => $rawName]);
        }
        if ($name === '' && !in_array($type, self::DISPLAY_TYPES, true)) {
            throw $reject('form.legacy.element_name');
        }

        $value = $this->value($element, $type);
        [$fieldType, $validation, $required, $presentation] = $this->validation($element, $type);
        $field = [
            'id' => 'legacy-form-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) $element->getHtmlId()),
            'name' => $name . $list,
            'scope' => $name !== '' ? $name : $id,
            'scopeLabel' => '',
            'label' => $this->text($element->getLabel()),
            'notice' => $notice,
            'type' => $fieldType,
            'value' => $value,
            'options' => [],
            'required' => $required,
            // Checkboxes::getDisabled() asks about one option; choices() reads its options' flags.
            'disabled' => $element instanceof Element\Checkboxes ? false : (bool) $element->getDisabled(),
            'validation' => $validation,
            'omitUntouched' => false,
            'omitEmptySentinel' => true,
        ] + $presentation;
        if ($element->getReadonly()) {
            $field['readOnly'] = true;
        }

        return match ($type) {
            'select', 'radios' => $this->choice($element, $field, $type),
            'multiselect', 'checkboxes' => $this->choices($element, $field, $type),
            'checkbox' => $this->checkbox($element, $field),
            'date' => $this->date($element, $field),
            'label', 'note' => $this->display($element, $field, $type),
            'image' => $this->image($element, $field),
            'time' => $this->time($element, $field),
            'password' => $field + ['autocomplete' => 'new-password', 'value' => ''],
            'text', 'textarea', 'hidden', 'default' => $this->plain($element, $field),
            default => throw $reject('form.legacy.element_type', ['type' => $type]),
        };
    }

    public function className(object $object): string
    {
        return $object instanceof InterceptorInterface ? (string) get_parent_class($object) : $object::class;
    }

    /**
     * @return array<int, array{label: string, fields: array}>
     * @throws LegacyFormRejected
     */
    private function fieldset(Element\Fieldset $fieldset): array
    {
        $id = (string) $fieldset->getId();
        $storeScope = $this->isStoreScope($fieldset);
        $renderer = $fieldset->getRenderer();
        if (($renderer && !$storeScope && !in_array($this->className($renderer), self::RENDERERS, true))
            || !in_array($this->className($fieldset), [Element\Fieldset::class], true)
        ) {
            throw new LegacyFormRejected('form.legacy.fieldset', ['element' => $id, 'class' => $renderer ? $this->className($renderer) : $this->className($fieldset)]);
        }
        if ($fieldset->getBeforeElementHtml() || $fieldset->getAfterElementHtml() || $fieldset->getHeaderBar()
            || $fieldset->getFieldsetContainerId() || $fieldset->hasHtmlContent() || ($comment = $this->plainText($fieldset->getComment())) === null
        ) {
            throw new LegacyFormRejected('form.legacy.fieldset', ['element' => $id]);
        }
        $groups = [];
        // Magento shows a fieldset's comment as a notice above its fields.
        $fields = $comment === '' ? [] : [[
            'type' => 'text', 'id' => 'legacy-form-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id) . '-comment', 'name' => '',
            'scope' => $id . '-comment', 'scopeLabel' => '', 'label' => '', 'labelHidden' => true, 'notice' => '',
            'value' => $comment, 'options' => [], 'required' => false, 'disabled' => false, 'validation' => [],
            'omitUntouched' => false, 'displayText' => true, 'displayClass' => 'block py-2 text-sm text-muted',
        ]];
        foreach ($fieldset->getElements() as $child) {
            if ($child instanceof Element\Fieldset) {
                array_push($groups, ...$this->fieldset($child));
                continue;
            }
            if ($storeScope && $child instanceof Element\Note) {
                $heading = $child->getFieldsetHtmlClass();
                if (!in_array($heading, ['website', 'store-group'], true) || $child->getText()
                    || $child->getBeforeElementHtml() || $child->getAfterElementHtml()
                ) {
                    throw new LegacyFormRejected('form.legacy.fieldset', ['element' => (string) $child->getId()]);
                }
                $fields[] = ['type' => 'scope_heading', 'label' => $this->text($child->getLabel()), 'scope' => $heading];
                continue;
            }
            array_push($fields, ...$this->element($child));
        }
        $label = $this->text($fieldset->getLegend());
        if ($fields) {
            array_unshift($groups, ['label' => $label, 'fields' => $fields]);
        }

        return $groups;
    }

    private function plain(AbstractElement $element, array $field): array
    {
        if ($field['type'] === 'default') {
            $field['type'] = 'text';
        }
        if (!is_scalar($field['value']) && $field['value'] !== null) {
            throw new LegacyFormRejected('form.legacy.element_value', ['element' => (string) $element->getId()]);
        }
        $field['value'] = (string) $field['value'];
        return $field;
    }

    private function choice(AbstractElement $element, array $field, string $type): array
    {
        $options = $this->legacyFields->options($element->getValues() ?: ($element->getOptions() ?: []));
        $value = $field['value'];
        if ($options === null || (!is_scalar($value) && $value !== null)) {
            throw new LegacyFormRejected('form.legacy.element_options', ['element' => (string) $element->getId()]);
        }
        $flat = [];
        foreach ($options as $option) {
            foreach (is_array($option['value']) ? $option['value'] : [$option] as $choice) {
                $flat[] = (string) $choice['value'];
            }
        }
        if ($type === 'radios') {
            // A radio group with no checked option posts nothing, which a native choice cannot reproduce.
            if (array_filter($options, static fn (array $option): bool => is_array($option['value']))
                || !in_array((string) $value, $flat, true)
            ) {
                throw new LegacyFormRejected('form.legacy.element_value', ['element' => (string) $element->getId()]);
            }
        }
        $field['type'] = 'select';
        $field['options'] = $options;
        $field['value'] = (string) $value;
        if ($type === 'select') {
            // Magento's select marks every option equal to the value in PHP's loose comparison (option 0 for no
            // value), and the browser selects the last one marked.
            foreach ($this->rawOptionValues($element->getValues() ?: ($element->getOptions() ?: [])) as $raw) {
                if (in_array($raw, [$value])) {
                    $field['value'] = (string) $raw;
                }
            }
        }
        return $field;
    }

    /** @return array<int, mixed> the option values as Magento's select compares them */
    private function rawOptionValues(mixed $values): array
    {
        $raw = [];
        foreach (is_array($values) ? $values : [] as $key => $option) {
            if (!is_array($option)) {
                $raw[] = $key;
            } elseif (is_array($option['value'] ?? null)) {
                array_push($raw, ...$this->rawOptionValues(array_values($option['value'])));
            } elseif (array_key_exists('value', $option)) {
                $raw[] = $option['value'];
            }
        }
        return $raw;
    }

    private function choices(AbstractElement $element, array $field, string $type): array
    {
        if ($type === 'checkboxes') {
            $values = $element->getValues() ?: $element->getOptions() ?: [];
            $options = [];
            $disabled = (array) ($element->getData('disabled') ?: []);
            foreach (is_array($values) ? $values : [$values] as $key => $label) {
                $option = is_array($label) ? $label : ['value' => $key, 'label' => $label];
                if (!isset($option['value']) || !is_scalar($option['value'])) {
                    throw new LegacyFormRejected('form.legacy.element_options', ['element' => (string) $element->getId()]);
                }
                $options[] = [
                    'value' => $option['value'],
                    'label' => $this->text($option['label'] ?? $option['value']),
                    'disabled' => in_array((string) $option['value'], array_map('strval', $disabled), true),
                ];
            }
            $checked = $element->getValue() ?? $element->getData('checked');
            $field['disabled'] = false;
            $field['value'] = $checked === null || $checked === '' ? [] : array_map('strval', (array) $checked);
            $field['omitEmptySentinel'] = true;
        } else {
            $options = $this->legacyFields->options($element->getValues() ?? []);
            $value = $field['value'];
            $value = is_array($value) ? $value : ($value === null || $value === '' ? [] : explode(',', (string) $value));
            $field['value'] = array_map('strval', array_filter($value, 'is_scalar'));
            $field['omitEmptySentinel'] = !$element->getCanBeEmpty();
            if ($field['disabled']) {
                // Magento posts this marker beside a disabled list.
                $field['disabledMarker'] = $field['name'] . '_disabled';
            }
        }
        if ($options === null) {
            throw new LegacyFormRejected('form.legacy.element_options', ['element' => (string) $element->getId()]);
        }
        $field['type'] = 'multiselect';
        $field['options'] = $options;
        return $field;
    }

    private function checkbox(AbstractElement $element, array $field): array
    {
        $value = $field['value'];
        if (!is_scalar($value) && $value !== null) {
            throw new LegacyFormRejected('form.legacy.element_value', ['element' => (string) $element->getId()]);
        }
        $value = (string) $value;
        $field['valueMap'] = ['true' => $value, 'false' => ''];
        $field['value'] = $element->getData('checked') ? $value : '';
        $field['omitUnchecked'] = true;
        return $field;
    }

    private function date(AbstractElement $element, array $field): array
    {
        $pattern = (string) $element->getDateFormat();
        $time = $element instanceof Element\Date ? (string) $element->getTimeFormat() : '';
        $locale = (string) $this->locale->getLocale();
        $separators = '[\s.,:\/\-\p{Cf}\p{Zs}]';
        if (!$element instanceof Element\Date || $element->getData('min_date') || $element->getData('max_date')
            || !in_array($pattern, [$this->timezone->getDateFormatWithLongYear(), $this->timezone->getDateFormat()], true)
            || !preg_match('/\A(?:' . self::DATE_TOKENS . '|' . $separators . ')+\z/u', $pattern)
            || ($time !== '' && (!in_array($time, [$this->timezone->getTimeFormat(), $this->timezone->getTimeFormat(\IntlDateFormatter::SHORT)], true)
                || !preg_match('/\A(?:' . self::TIME_TOKENS . '|' . $separators . ')+\z/u', $time)
                || !preg_match('/[Hh]/', $time) || !str_contains($time, 'm')))
            || !preg_match('/\A[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})*\z/', $locale)
        ) {
            throw new LegacyFormRejected('form.legacy.element_date', ['element' => (string) $element->getId()]);
        }
        // Magento posts the shown text: the date and time in the element's own pattern and time zone.
        $field['type'] = $time === '' ? 'date' : 'datetime-local';
        $format = $time === '' ? 'Y-m-d' : (str_contains($time, 's') ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i');
        $field['value'] = $element->getValueInstance()?->format($format) ?? '';
        $field['localizedDate'] = [
            'locale' => str_replace('_', '-', $locale),
            'pattern' => $time === '' ? $pattern : $pattern . ' ' . $time,
            'saved' => (string) $element->getValue(),
        ];
        return $field;
    }

    /**
     * Magento's image input: the file input, and once an image is stored, its preview, a delete checkbox and the
     * stored name, each with the name Magento's element prints.
     */
    private function image(AbstractElement $element, array $field): array
    {
        if (!$element instanceof Element\Image || $element->getReadonly()) {
            throw new LegacyFormRejected('form.legacy.element_upload', ['element' => (string) $element->getId()]);
        }
        $stored = \Closure::bind(function (): array {
            $value = (string) $this->getEscapedValue();
            if ($value === '') {
                return ['', ''];
            }
            $url = (string) $this->_getUrl();
            if (!preg_match('/^http\:\/\/|https\:\/\//', $url)) {
                $url = $this->_urlBuilder->getBaseUrl(['_type' => \Magento\Framework\UrlInterface::URL_TYPE_MEDIA]) . $url;
            }
            return [$value, $url];
        }, $element, Element\Image::class)();
        [$value, $url] = $stored;
        // Magento's hidden and delete inputs use the base element name, including the form's suffix.
        $base = $value === '' ? '' : (string) (new \ReflectionMethod(AbstractElement::class, 'getName'))->invoke($element);
        if ($value !== '' && !preg_match('/\A[a-zA-Z0-9_]+(?:\[[a-zA-Z0-9_]+\])*\z/', $base)) {
            throw new LegacyFormRejected('form.legacy.element_name', ['element' => (string) $element->getId(), 'name' => $base]);
        }
        $field['value'] = '';
        $field['upload'] = true;
        $field['nativeTemplate'] = self::IMAGE_TEMPLATE;
        $field['parameters'] = [
            'accept' => 'image/*',
            // The browser posts the attribute value Magento escaped, decoded once.
            'stored' => $value === '' ? null : [
                'url' => $url,
                'value' => $this->decodeHtml($value),
                'valueName' => $base . '[value]',
                'deleteName' => $base . '[delete]',
            ],
        ];
        return $field;
    }

    /**
     * Magento's time element: three lists (hours, minutes, seconds) posted under one name.
     */
    private function time(AbstractElement $element, array $field): array
    {
        $parts = explode(',', (string) $element->getValue());
        $parts = count($parts) === 3 ? array_map('intval', $parts) : [0, 0, 0];
        $field['name'] .= '[]';
        $field['value'] = implode(',', $parts);
        $field['nativeTemplate'] = self::TIME_TEMPLATE;
        $field['parameters'] = ['parts' => $parts];
        return $field;
    }

    private function display(AbstractElement $element, array $field, string $type): array
    {
        // A note prints its text as markup; a label escapes its value.
        $value = $element->getValue();
        $segments = $type === 'note' ? $this->linkedText($element->getText()) : null;
        if ($segments !== null) {
            $field['type'] = 'text';
            $field['name'] = '';
            $field['value'] = implode('', array_column($segments, 'text'));
            $field['nativeTemplate'] = self::NOTE_TEMPLATE;
            $field['parameters'] = ['segments' => $segments];
            $field['required'] = false;
            return $field;
        }
        $text = $type === 'note' ? $this->plainText($element->getText())
            : (is_string($value) || $value instanceof Phrase || $value === null ? trim((string) $value) : null);
        if ($text === null) {
            throw new LegacyFormRejected('form.legacy.element_html', ['element' => (string) $element->getId()]);
        }
        $field['type'] = 'text';
        $field['name'] = '';
        $field['value'] = $text;
        $field['displayText'] = true;
        $field['displayClass'] = 'block min-h-9 py-2 text-sm text-ink';
        $field['required'] = false;
        return $field;
    }

    private function value(AbstractElement $element, string $type): mixed
    {
        if ($type === 'password' || in_array($type, self::DISPLAY_TYPES, true) || $type === 'date') {
            return '';
        }
        $method = new \ReflectionMethod($this->className($element), 'getEscapedValue');
        if (in_array($type, ['text', 'textarea', 'hidden'], true)
            && $method->getDeclaringClass()->getName() !== AbstractElement::class
        ) {
            // A custom element formats the value it prints (a price with two decimals): post what it prints.
            $printed = $element->getEscapedValue();
            return is_scalar($printed) || $printed === null
                ? $this->decodeHtml((string) $printed) : $element->getValue();
        }
        $value = $element->getValue();
        $filter = $element->getValueFilter();
        if ($filter && is_object($filter) && method_exists($filter, 'filter')) {
            $value = $filter->filter($value);
        }
        return $value instanceof Phrase ? (string) $value : $value;
    }

    /**
     * @return array{0: string, 1: array, 2: bool, 3: array}
     */
    private function validation(AbstractElement $element, string $type): array
    {
        $classes = preg_split('/\s+/', trim((string) $element->getClass()), -1, PREG_SPLIT_NO_EMPTY);
        $required = (bool) $element->getRequired();
        $validation = [];
        $presentation = [];
        $text = in_array($type, ['text', 'textarea', 'default'], true);
        $fieldType = $type;
        if (ctype_digit((string) $element->getMaxlength()) && $text) {
            $validation['max_text_length'] = (int) $element->getMaxlength();
        }
        $other = [];
        foreach ($classes as $class) {
            if ($class === 'required-entry' || ($class === 'validate-select' && in_array($type, ['select', 'multiselect', 'radios'], true))) {
                $required = true;
            } elseif ($text && preg_match('/\Amaximum-length-(\d+)\z/', $class, $matches)) {
                $validation['max_text_length'] = min($validation['max_text_length'] ?? PHP_INT_MAX, (int) $matches[1]);
            } elseif ($text && preg_match('/\Aminimum-length-(\d+)\z/', $class, $matches)) {
                $validation['min_text_length'] = max($validation['min_text_length'] ?? 0, (int) $matches[1]);
            } elseif ($text && $class === 'validate-length') {
                $validation['validate-length'] = true;
            } elseif ($type === 'text' && $class === 'validate-email') {
                $fieldType = 'email';
            } elseif ($text && $class === 'validate-not-negative-number') {
                $validation['validate-zero-or-greater'] = true;
            } elseif ($text && $class === 'integer') {
                $validation['validate-integer'] = true;
            } elseif ($text && in_array($class, self::NATIVE_RULES, true)) {
                $validation[$class] = true;
            } elseif ($text && $class === 'validate-digits-range' && ($range = $this->digitsRange($classes)) !== null) {
                $presentation = $range;
            } elseif ($type === 'text' && $class === 'validate-forbidden-extensions'
                && ($forbidden = $this->forbiddenExtensions($element)) !== null
            ) {
                $presentation = $forbidden;
            } elseif (in_array($class, self::STYLE_CLASSES, true) || $this->extensions->isStyleClass($class)
                || !$this->isRule($class)
            ) {
                continue;
            } else {
                $other[$class] = true;
            }
        }
        if (isset($validation['validate-length'])) {
            unset($validation['validate-length']);
            if (!isset($validation['max_text_length']) && !isset($validation['min_text_length'])) {
                throw new LegacyFormRejected('form.legacy.validator', ['element' => (string) $element->getId(), 'rule' => 'validate-length']);
            }
        }
        if ($other) {
            $mapped = $type === 'text' && !$validation && !$presentation ? $this->fieldExtensions->validation('input', $other, []) : null;
            if ($mapped === null || $mapped === []) {
                throw new LegacyFormRejected('form.legacy.validator', [
                    'element' => (string) $element->getId(), 'rule' => (string) array_key_first($other),
                ]);
            }
            $presentation = $mapped;
        }

        return [$fieldType, $validation, $required, $presentation];
    }

    /**
     * Magento's validate-digits-range with its `digits-range-<min>-<max>` class, for a short range of whole numbers:
     * a pattern that accepts those numbers (Magento also reads a fraction inside the range, which no such field holds).
     */
    private function digitsRange(array $classes): ?array
    {
        $ranges = preg_grep('/\Adigits-range-/', $classes);
        if (count($ranges) !== 1 || !preg_match('/\Adigits-range-(\d+)-(\d+)\z/', (string) reset($ranges), $match)
            || (int) $match[2] < (int) $match[1] || (int) $match[2] - (int) $match[1] > 200
        ) {
            return null;
        }
        return [
            'nativePattern' => '\s*0*(?:' . implode('|', range((int) $match[2], (int) $match[1])) . ')(?:\.0*)?\s*',
            'nativePatternMessage' => 'The value is not within the specified range.',
        ];
    }

    /**
     * Magento's validate-forbidden-extensions: the comma-separated value must not list an extension from the
     * element's `data-validation-params`, compared exactly as Magento does (no trimming, case kept).
     */
    private function forbiddenExtensions(AbstractElement $element): ?array
    {
        $params = (string) $element->getData('data-validation-params');
        $forbidden = explode(',', $params);
        if ($params === '' || preg_grep('/\A\w+\z/', $forbidden, PREG_GREP_INVERT)) {
            return null;
        }
        return [
            'nativePattern' => '(?![\s\S]*(?:^|,)(?:' . implode('|', $forbidden) . ')(?:,|$))[\s\S]*',
            'nativePatternMessage' => 'Forbidden extensions has been used. Avoid usage of ' . $params,
        ];
    }

    private function isRule(string $class): bool
    {
        return in_array($class, self::RULES, true)
            || preg_match('/\A(?:validate-|required-|maximum-length-|minimum-length-|less-than|greater-than)/', $class) === 1;
    }

    private function isStockRenderer(AbstractElement $element, string $class, string $type): bool
    {
        if (in_array($class, self::RENDERERS, true)) {
            return true;
        }
        $renderer = $element->getRenderer();
        return $class === StoreSwitcherElement::class && in_array($type, ['select', 'multiselect'], true)
            && $renderer->getTemplate() === 'Magento_Backend::store/switcher/form/renderer/fieldset/element.phtml';
    }

    private function isStoreScope(Element\Fieldset $fieldset): bool
    {
        $renderer = $fieldset->getRenderer();
        return $renderer instanceof StoreSwitcherFieldset && $this->className($renderer) === StoreSwitcherFieldset::class
            && $renderer->getTemplate() === 'Magento_Backend::store/switcher/form/renderer/fieldset.phtml';
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof Phrase ? (string) $value : '';
    }

    /**
     * Note text with links (`<a href="…">text</a>`, nothing else on the tag) as text and link segments. Null when the
     * text has no link or any other markup than plainText() reads; a link to anything but http(s) or a path rejects.
     *
     * @return array<int, array{text: string, url: string}>|null
     */
    private function linkedText(mixed $value): ?array
    {
        if ((!is_string($value) && !$value instanceof Phrase) || !preg_match('~<a\s~i', (string) $value)) {
            return null;
        }
        $parts = preg_split('~<a\s+href="([^"<>]*)"\s*>(.*?)</a\s*>~is', (string) $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $segments = [];
        foreach ($parts as $index => $part) {
            $kind = $index % 3;
            if ($kind === 1) {
                $url = $this->decodeHtml($part);
                if (!preg_match('~\A(?:https?://|/(?!/))~i', $url)) {
                    return null;
                }
                continue;
            }
            $text = $this->plainText($part);
            if ($text === null) {
                return null;
            }
            if ($text !== '') {
                // Keep the spaces around a link that plainText() trims.
                $text = (preg_match('/\A\s/', $part) ? ' ' : '') . $text . (preg_match('/\s\z/', $part) ? ' ' : '');
                $segments[] = ['text' => $text, 'url' => $kind === 2 ? $url : ''];
            }
        }
        return $segments;
    }

    /**
     * Text with no markup, or with only line breaks and emphasis, as plain text. Null for anything else, such as a link.
     */
    private function plainText(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return '';
        }
        if (!is_scalar($value) && !$value instanceof Phrase) {
            return null;
        }
        $value = (string) $value;
        if (preg_match_all('~<\s*(/?)\s*([a-zA-Z0-9]+)([^>]*)>~', $value, $tags, PREG_SET_ORDER)) {
            foreach ($tags as [, , $tag, $attributes]) {
                if (!in_array(strtolower($tag), ['br', 'b', 'strong', 'em', 'i', 'span', 'p'], true)
                    || trim(rtrim($attributes, '/')) !== ''
                ) {
                    return null;
                }
            }
            $value = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $value);
            $value = strip_tags((string) $value);
        }
        if (str_contains($value, '<') || str_contains($value, '>')) {
            return null;
        }
        return trim($this->decodeHtml($value));
    }

    private function decodeHtml(string $value): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's escaped HTML once, as the browser does.
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
