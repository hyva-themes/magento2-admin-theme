<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;

/**
 * The colour field (Record inputs I-22, design system Colour field): ui-colour-field.js turns every native
 * <input type="color">, and any input marked data-colour-field, into one field with the swatch inside it, the hex
 * value (typable, checked and written out as #RRGGBB) and a chevron. The swatch or the chevron opens a compact picker:
 * a saturation and brightness square, a hue slider, the hex code, a pipette where the browser has one, and swatches
 * (a datalist, or the other fields of the same data-colour-field-group). On phones the picker is a sheet at the
 * bottom of the screen. The native input stays in the form, visually hidden, with its name and value, and is what
 * posts; without the script it is the field.
 *
 * Marks on the input:
 * - data-colour-field: "" (the field), "inline" (the picker drawn in place, no field), "off" (left alone);
 * - data-colour-field-format: "hash" (#RRGGBB, the default) or "bare" (RRGGBB, as Google Ads' conversion colour);
 * - data-colour-field-group: fields with the same group offer each other's colours as swatches;
 * - data-colour-field-swatches: the label over those swatches ("Other swatches");
 * - data-colour-field-name: the colour's name, shown quietly after the hex code;
 * - data-colour-field-hex="off": no hex input in an inline picker (the page has its own);
 * - data-colour-field-image: JSON {upload, media, template}: the value may also be an image path (a visual swatch);
 *   the picker then has Colour and Image, and Image uploads through Magento's endpoint with the shared upload zone
 *   (FileField, cloned from the <template> with that id) and shows the image as an Image row.
 *
 * templates/ui/colour-field.phtml prints the words and classes once per page. See docs/ui-components.md.
 */
class ColourField
{
    /** Config fields whose backend model stores a colour without the hash (RRGGBB). */
    private const BARE_BACKEND_MODELS = [
        \Magento\GoogleAdwords\Model\Config\Backend\Color::class,
    ];

    /** Validators of a config text field that holds one colour, #RGB or #RRGGBB. */
    private const HASH_VALIDATORS = ['single-hex-color-validator'];

    private const FOCUS_RING = 'focus-within:border-focus'
        . ' focus-within:shadow-[0_0_0_1px_var(--color-focus),0_0_0_4px_var(--focus-halo)]';

    private const SWATCH_RING = 'shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--color-ink)_14%,transparent)]';

    /**
     * The field: looks like a text input; the swatch sits 6px in from its edge with the field's radius minus that
     * inset. Read-only keeps the swatch and loses the chevron; disabled greys it.
     */
    public const FIELD = '@container relative flex h-(--size-field) w-full max-w-80 min-w-0 items-center gap-2'
        . ' rounded-control border'
        . ' border-line-strong bg-surface ps-[5px] pe-1 text-body text-ink shadow-(--shadow-control)'
        . ' hover:border-line-hover ' . self::FOCUS_RING
        . ' data-[open]:border-focus data-[open]:shadow-[0_0_0_1px_var(--color-focus),0_0_0_4px_var(--focus-halo)]'
        . ' data-[invalid]:border-danger'
        . ' data-[ro]:border-line data-[ro]:bg-subtle data-[ro]:shadow-none data-[ro]:hover:border-line'
        . ' data-[disabled]:border-line data-[disabled]:bg-muted-surface data-[disabled]:text-disabled'
        . ' data-[disabled]:shadow-none data-[disabled]:hover:border-line'
        . ' motion-safe:transition-[border-color,box-shadow] motion-safe:duration-(--duration-fast)';

    /** The swatch: a button that opens the picker; the colour comes from --c, an image covers it. */
    public const SWATCH = 'relative grid size-[calc(var(--size-field)-12px)] flex-none cursor-pointer'
        . ' place-items-center'
        . ' overflow-hidden rounded-[max(2px,calc(var(--radius-control)-6px))] border-0 bg-(--c) p-0 '
        . self::SWATCH_RING
        . ' after:pointer-events-none after:absolute after:inset-0 after:rounded-[inherit]'
        . ' after:shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--color-ink)_14%,transparent)]'
        . ' focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus'
        . ' disabled:cursor-default data-[empty]:bg-subtle'
        . ' data-[empty]:bg-[image:linear-gradient(to_top_right,transparent_calc(50%-0.75px),var(--color-line-strong)_50%,transparent_calc(50%+0.75px))]';

    public const SWATCH_IMAGE = 'absolute inset-0 size-full object-cover';

    /** The hex code: tabular figures and capitals; an image's file name keeps its case. */
    public const TEXT = 'h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-body text-ink tabular-nums uppercase'
        . ' outline-none placeholder:normal-case placeholder:text-hint read-only:cursor-default disabled:text-disabled'
        . ' data-[image]:truncate data-[image]:normal-case';

    /** The colour's name follows quietly, where the field has room for it next to the hex code. */
    public const NAME = 'hidden max-w-[45%] flex-none truncate text-small text-muted @min-[13rem]:block';

    public const TOGGLE = 'size-7! min-h-7! text-muted [&>svg]:motion-safe:transition-transform'
        . ' [&>svg]:motion-safe:duration-(--duration-base) aria-expanded:[&>svg]:rotate-180 pointer-coarse:size-9!'
        . ' pointer-coarse:min-h-9!';

    public const ERROR = ControlClasses::HELP_ERROR . ' mt-1';

    /**
     * The picker: a non-modal dialog in the top layer, 6px under the field, 264px wide or as wide as the field up to
     * 320px; on phones a sheet at the bottom of the screen, the width of the screen.
     */
    public const PANEL = 'ha-pop fixed inset-auto m-0 hidden open:grid w-66 max-w-[calc(100vw-1rem)] gap-3'
        . ' overflow-hidden rounded-panel border border-line bg-surface p-3 text-ink shadow-(--shadow-overlay)'
        . ' max-sm:inset-x-0! max-sm:top-auto! max-sm:bottom-0! max-sm:w-full! max-sm:max-w-none max-sm:gap-4'
        . ' max-sm:rounded-b-none max-sm:border-x-0 max-sm:border-b-0 max-sm:p-4'
        . ' max-sm:pb-[max(1rem,env(safe-area-inset-bottom))]';

    /** The picker drawn in place (data-colour-field="inline"). */
    public const INLINE = 'grid w-full min-w-0 gap-3';

    /** Colour or Image, where the field may hold an image. */
    public const MODES = 'ha-segmented w-full [&>button]:flex-1 [&>button]:justify-center';

    public const PANE = 'grid min-w-0 gap-3';

    /** The saturation (left to right) and brightness (bottom to top) square for the hue in --h. */
    public const AREA = 'relative h-40 cursor-crosshair touch-none rounded-control'
        . ' bg-[image:linear-gradient(to_top,#000,transparent),linear-gradient(to_right,#fff,hsl(var(--h)_100%_50%))]'
        . ' shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--color-ink)_10%,transparent)]'
        . ' focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus max-sm:h-48'
        . ' aria-disabled:cursor-default';

    public const KNOB = 'pointer-events-none absolute top-(--y) left-(--x) size-4 -translate-1/2 rounded-full bg-(--c)'
        . ' shadow-[0_0_0_2px_#fff,var(--shadow-knob)]';

    /** The hue slider: a native range on a rainbow track, its thumb in the hue. */
    public const HUE = 'h-5 w-full min-w-0 cursor-pointer appearance-none bg-transparent focus-visible:outline-none'
        . ' [&::-webkit-slider-runnable-track]:h-2 [&::-webkit-slider-runnable-track]:rounded-full'
        . ' [&::-webkit-slider-runnable-track]:bg-[image:linear-gradient(90deg,hsl(0_90%_50%),hsl(60_90%_50%),hsl(120_90%_45%),hsl(180_90%_45%),hsl(240_90%_55%),hsl(300_90%_50%),hsl(359_90%_50%))]'
        . ' [&::-webkit-slider-thumb]:-mt-1.5 [&::-webkit-slider-thumb]:size-5'
        . ' [&::-webkit-slider-thumb]:appearance-none'
        . ' [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:bg-[hsl(var(--h)_100%_50%)]'
        . ' [&::-webkit-slider-thumb]:shadow-[0_0_0_2px_#fff,var(--shadow-knob)]'
        . ' focus-visible:[&::-webkit-slider-thumb]:outline-2 focus-visible:[&::-webkit-slider-thumb]:outline-offset-2'
        . ' focus-visible:[&::-webkit-slider-thumb]:outline-focus'
        . ' [&::-moz-range-track]:h-2 [&::-moz-range-track]:rounded-full'
        . ' [&::-moz-range-track]:bg-[image:linear-gradient(90deg,hsl(0_90%_50%),hsl(60_90%_50%),hsl(120_90%_45%),hsl(180_90%_45%),hsl(240_90%_55%),hsl(300_90%_50%),hsl(359_90%_50%))]'
        . ' [&::-moz-range-thumb]:size-5 [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-0'
        . ' [&::-moz-range-thumb]:bg-[hsl(var(--h)_100%_50%)]'
        . ' [&::-moz-range-thumb]:shadow-[0_0_0_2px_#fff,var(--shadow-knob)]'
        . ' focus-visible:[&::-moz-range-thumb]:outline-2 focus-visible:[&::-moz-range-thumb]:outline-offset-2'
        . ' focus-visible:[&::-moz-range-thumb]:outline-focus';

    public const ROW = 'flex min-w-0 items-center gap-2';

    /** The hex code in the picker: a dot in the colour, "#", then the six digits. */
    public const HEX = 'flex h-(--size-field) min-w-0 flex-1 cursor-text items-center gap-1.5 rounded-control border'
        . ' border-line-strong bg-surface px-2.5 font-mono text-body text-muted shadow-(--shadow-control)'
        . ' hover:border-line-hover ' . self::FOCUS_RING
        . ' has-aria-invalid:border-danger';

    public const HEX_DOT = 'size-4 flex-none rounded-full bg-(--c) ' . self::SWATCH_RING;

    public const HEX_INPUT = 'h-full min-w-0 flex-1 border-0 bg-transparent p-0 font-mono text-body text-ink uppercase'
        . ' outline-none';

    /** The other swatches (the attribute's other options, or the input's datalist) under a rule. */
    public const SWATCHES = 'grid gap-1.5 border-t border-line pt-2.5';

    public const SWATCHES_LABEL = 'm-0 text-caption font-medium text-muted';

    public const DOTS = 'flex flex-wrap gap-2';

    public const DOT = 'size-6 flex-none cursor-pointer rounded-full border-0 bg-(--c) p-0 ' . self::SWATCH_RING
        . ' aria-pressed:shadow-[0_0_0_2px_var(--color-surface),0_0_0_4px_var(--color-accent)]'
        . ' focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus pointer-coarse:size-8';

    /** A chosen image: the Image row (ImageRow) on one line, with a 48px thumbnail, for the 264px picker. */
    public const IMAGE_ROW = 'flex min-w-0 items-center gap-3 rounded-control bg-surface p-2'
        . ' shadow-[inset_0_0_0_1px_var(--color-line)]';

    public const IMAGE_TEXT = 'grid min-w-0 flex-1';

    public const IMAGE_THUMB = 'relative grid size-12 flex-none place-items-center overflow-hidden rounded-tile'
        . ' bg-muted-surface text-muted [&>svg]:size-5';

    public const STATUS = 'm-0 text-small text-muted data-[error]:text-danger';

    /**
     * The format a config field's colour is written in, or null when the field is not one colour: "hash" for
     * #RGB/#RRGGBB fields (single-hex-color-validator), "bare" for RRGGBB (Google Ads' conversion colour).
     *
     * @param array{validation?:string[],backendModel?:string} $field The field as Model\Config\SectionForm prepares it.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function configFormat(array $field): ?string
    {
        if (in_array(ltrim((string) ($field['backendModel'] ?? ''), '\\'), self::BARE_BACKEND_MODELS, true)) {
            return 'bare';
        }

        return array_intersect(self::HASH_VALIDATORS, (array) ($field['validation'] ?? [])) ? 'hash' : null;
    }

    /**
     * The words and classes ui-colour-field.js uses, for templates/ui/colour-field.phtml.
     *
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return array<string, array<string, string>>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function config(?Styles $styles = null): array
    {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        $button = static fn (string $size = 'default', string $variant = 'secondary', bool $icon = false): string
            => $styles?->button($size, $variant, $icon) ?? ControlClasses::button($size, $variant, $icon);

        return [
            'classes' => [
                'field' => $get('colour-field.field', self::FIELD),
                'swatch' => $get('colour-field.swatch', self::SWATCH),
                'swatchImage' => $get('colour-field.swatch-image', self::SWATCH_IMAGE),
                'text' => $get('colour-field.text', self::TEXT),
                'name' => $get('colour-field.name', self::NAME),
                'toggle' => $button('small', 'quiet', true) . ' ' . $get('colour-field.toggle', self::TOGGLE),
                'error' => $get('colour-field.error', self::ERROR),
                'panel' => $get('colour-field.panel', self::PANEL),
                'inline' => $get('colour-field.inline', self::INLINE),
                'modes' => $get('colour-field.modes', self::MODES),
                'pane' => $get('colour-field.pane', self::PANE),
                'area' => $get('colour-field.area', self::AREA),
                'knob' => $get('colour-field.knob', self::KNOB),
                'hue' => $get('colour-field.hue', self::HUE),
                'row' => $get('colour-field.row', self::ROW),
                'hex' => $get('colour-field.hex', self::HEX),
                'hexDot' => $get('colour-field.hex-dot', self::HEX_DOT),
                'hexInput' => $get('colour-field.hex-input', self::HEX_INPUT),
                'pipette' => $button('default', 'secondary', true) . ' size-(--size-field)! min-h-(--size-field)!',
                'swatches' => $get('colour-field.swatches', self::SWATCHES),
                'swatchesLabel' => $get('colour-field.swatches-label', self::SWATCHES_LABEL),
                'dots' => $get('colour-field.dots', self::DOTS),
                'dot' => $get('colour-field.dot', self::DOT),
                'imageRow' => $get('colour-field.image-row', self::IMAGE_ROW),
                'imageThumb' => $get('colour-field.image-thumb', self::IMAGE_THUMB),
                'imageText' => $get('colour-field.image-text', self::IMAGE_TEXT),
                'imageName' => $get('image-row.name', ImageRow::NAME),
                'imageMeta' => $get('image-row.meta', ImageRow::META),
                'imageActions' => $get('image-row.actions', ImageRow::ACTIONS),
                'replace' => ImageRow::replaceButton($styles),
                'remove' => ImageRow::removeButton($styles),
                'status' => $get('colour-field.status', self::STATUS),
            ],
            'texts' => [
                'choose' => (string) __('Choose a colour'),
                'open' => (string) __('Open the colour picker'),
                'colour' => (string) __('Colour'),
                'image' => (string) __('Image'),
                'kind' => (string) __('Swatch kind'),
                'area' => (string) __('Saturation and brightness'),
                'areaValue' => (string) __('Saturation %1%, brightness %2%'),
                'hue' => (string) __('Hue'),
                'hex' => (string) __('Hex code'),
                'pipette' => (string) __('Pick a colour from the screen'),
                'swatches' => (string) __('Swatches'),
                'none' => (string) __('No colour'),
                'invalid' => (string) __('Type a hex code like %1.'),
                'required' => (string) __('Choose a colour.'),
                'imageName' => (string) __('Swatch image'),
                'imageMeta' => (string) __('Image swatch'),
                'replace' => (string) __('Replace'),
                'removeImage' => (string) __('Remove image'),
                'uploading' => (string) __('Uploading %1…'),
                'uploadError' => (string) __('The image could not be uploaded. Try again.'),
                'chosen' => (string) __('%1 chosen.'),
            ],
        ];
    }
}
