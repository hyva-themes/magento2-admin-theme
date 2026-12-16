# Start here: maintainers

This page is for people who change this repository. It says where things live, which rules every change follows, and what to run before a release. Third-party developers start at [Start here: third-party developers](start-third-party.md).

## Repository layout

| Path | What lives there |
| --- | --- |
| `src/AdminFoundation` | Theme selection per request, layout resets, the route registry, the stylesheet build, fallback diagnostics, the `Icons` view model. |
| `src/AdminShell` | The `Hyva/admin` theme (`view/adminhtml/theme`) and the `Hyva/admin-reset` theme (`theme/reset`), the admin tokens (`view/adminhtml/tailwind/theme.css`), navigation, sign-in, Appearance, Needs attention, `Ui/ControlClasses`, `Ui/AppearanceClasses` and `Ui/Styles`. |
| `src/AdminCompatibility` | The translation of grids, forms and Configuration. |
| `src/AdminImprovements` | Quick Search, Configuration search, the Media Gallery. |
| `src/AdminHyvaGrid` | Styling and native page discovery for grids of the upstream Hyvä Admin grid module. |
| `src/TwPhp` | The bundled PHP Tailwind compiler. Refreshed from upstream, not edited by hand. [Bundled tw-php](../src/TwPhp/README.md) |
| `docs/` | Developer guides. |
| `tests/playwright` | The browser suite (not in package archives). [Tests](#tests) |
| `dev/` | `styles-codemod.php` (ships), the manual third-party smoke fixture `fixtures/third-party-extension` and the historical `architecture-prototype` (neither ships). |

Inside `src/AdminCompatibility`:

- `Ui/` holds the style holder classes (`SectionFrame`, `ChoiceCards`, `SortableList`…). Their string constants are the default classes of the named styles. Some also have static template helpers (`FileField::attribute()`, `StatusPill::render()`), and `Ui/Partial.php` renders shared partials.
- `ViewModel/` holds template view models, such as `GridPresentation`, `GridRowExtras` and `CategorySelector`.
- `Model/Grid` holds listing discovery, columns, row actions and the row menu. `Model/Form`, `Model/Product` and `Model/Config` hold form and Configuration translation.
- `view/adminhtml/templates/ui/` holds the shared partials, such as `status-pill.phtml` and `choice-cards.phtml`.
- `view/adminhtml/web/js/ui-*.js` holds the scripts of shared components, such as `ui-tree.js` and `ui-date-picker.js`.

[How Hyvä Admin renders a request](architecture.md) explains how the modules work together.

## The rules

- **Named styles only in templates.** Print classes with `$styles->get('<name>')` or `$styles->button(...)`, never as class constants. Pass `$styles` to every static helper that accepts it. [Change the admin's look with layout XML](theme-styles.md)
- **No inline styles or scripts.** Pages must work under a strict Content Security Policy. Put behaviour in a script file under `view/adminhtml/web/js` and pass data in `data-*` attributes.
- **Licence header and strict types.** Every PHP file starts with the Hyvä licence docblock, and every PHP class declares `declare(strict_types=1);`. Templates carry the same docblock.
- **Supported versions.** Those in the [README requirements](../README.md#requirements). Do not use language features or Magento APIs that 2.4.6 on PHP 8.1 lacks.
- **Tailwind semantic tokens.** Use `bg-surface`, `text-ink`, `border-line`, `text-accent` and the other tokens from `src/AdminShell/view/adminhtml/tailwind/theme.css`, not raw palette colours. Dark mode and themes follow the tokens.
- **Nothing new in the old admin.** New features render only on Hyvä Admin pages. Magento's original admin theme stays as Magento ships it.
- **Fail closed.** Anything the translation layer does not understand keeps the original page. [The rules of the compatibility playbook](compatibility-playbook.md#the-rules)

## Add a component

1. **Holder class.** Add a class under `src/AdminCompatibility/Ui` with one public string constant per part. Register it once under the `holders` argument of `Hyva\AdminShell\Model\Styles\Catalog` in `src/AdminCompatibility/etc/di.xml`; the item name is its prefix. Every constant is then a named style, `<prefix>.<constant in kebab case>`. A constant added to a registered class needs no registration. Mark a string constant that is not classes with `@not-a-style`. [Naming](theme-styles.md#naming)
2. **Partial.** Put the markup in `view/adminhtml/templates/ui/<name>.phtml`. Give the holder a static `render()` that calls `Hyva\AdminCompatibility\Ui\Partial::render($block, 'Hyva_AdminCompatibility::ui/<name>.phtml', '<variable>', $data)`, as `StatusPill::render()` does. The partial prints its classes through `$styles`.
3. **Script.** If it has behaviour, add `view/adminhtml/web/js/ui-<name>.js`. A script that builds markup reads classes from `window.hyvaAdminStyles`. [In scripts](theme-styles.md#in-scripts)
   Use `window.hyvaAdminUtils` rather than a local copy, and add a public event to [Scripts: shared helpers and events](scripts.md).
4. **Document it.** Add a section to [ui-components.md](ui-components.md) and its index, with the standard parts in order: What and when, Print it, Options, Named styles, Script and events, Extend.

Check the names with `bin/magento hyva:admin:styles:list "<prefix>.*"`.

## Add a grid option

1. Add the option to `GridPresentation::OPTIONS` in `src/AdminCompatibility/ViewModel/GridPresentation.php`, with a short description of what it holds. The developer-mode error lists it from there.
2. If the value has a shape, validate it in `checkShapes()` so a wrong value throws in developer mode and is logged in production.
3. Read it where the grid is prepared, and add a case to `src/AdminCompatibility/Test/Unit/ViewModel/GridPresentationTest.php`.
4. Document it in the options table of [Grid presentation options](grid-extensions.md#grid-presentation-options).

### Report declaration mistakes

Any argument a module declares (di.xml, layout or a template option array) should report its mistakes instead of
being ignored. Inject `Hyva\AdminCompatibility\Model\DeclarationCheck` as an optional last constructor argument
(fall back to the ObjectManager when it is null, and only when there is something to report, so unit tests without an
ObjectManager still pass). Call `names()` for unknown keys (it suggests the nearest one) or `report()` for a wrong
value. It throws an `InvalidArgumentException` in developer mode and logs a warning once per request otherwise.

These declarations are checked:

| Declaration | Checked by | Reported |
| --- | --- | --- |
| Grid options (listing `presentation`, grid block arguments) | `ViewModel\GridPresentation` | Unknown option, a block argument one typo away from an option, wrong `row_menu` or `icon_columns` shape |
| Category placement map | `Model\Category\Placement` | A card, field or group placed in a section that does not exist |
| Order action icons | `Model\Sales\ActionIcons` | An icon that is not an icon name |
| Product placement map (`sections`, `fields`, `groups`) | `ViewModel\ProductSections` | A placement naming no section or card, an unknown entry key, a `menuLink` without a label or route |
| Product collection kinds (`templates`) | `ViewModel\ProductCollectionKinds` | A template that is not a `Module_Name::path.phtml` file, a section asking for a kind nothing registered |
| Field presentations and renderers | `Model\Form\FieldExtensions` | An object that does not implement `FieldPresentationInterface` or `FieldRendererInterface` |
| Category selector options | `ViewModel\CategorySelector::fieldAttribute()` | Unknown option, an `appearance` or `presentation` the selector does not have |
| Card summary | `Ui\CardSummary::render()` | Unknown key, or a missing `id`, `text`, `action` or `body` (nothing is rendered) |
| Style holders | `AdminShell\Model\Styles\Catalog` | A bad prefix, an unknown class, a class registered under two prefixes (always throws) |

Add a case to `src/AdminCompatibility/Test/Unit/Model/DeclarationChecksTest.php` for each new check.

## Add a native page

1. Write the page class: a [route capability](architecture.md#own-a-route) that also implements `Hyva\AdminFoundation\Model\Routing\PageHooksInterface`. Give it the plugin methods it needs, with Magento's plugin signatures: `beforeCreate`/`afterCreate` (`PageFactory` or `ResultFactory`), `beforeLoadLayout`/`afterLoadLayout`/`beforeRenderLayout`/`aroundRenderLayout` (`App\View`) or `aroundRenderResult` (`Result\Page`).
2. Register the action on `RouteRegistry` with the class as its `capability`.

No plugin declaration is needed. One dispatcher plugin per framework class (`AdminFoundation/Plugin/RoutePage`) asks the registry for the current action and builds only that page, so the page costs nothing on other requests. A page that also handles an action registered to another class (an editor that changes its listing) lists that action under `pages` on `Hyva\AdminFoundation\Model\Routing\RoutePages`. The page keeps its own action and record checks. Shared helpers for page code: `Hyva\AdminCompatibility\Model\Grid\LayoutProbe` builds a probe layout for a set of handles, `Hyva\AdminFoundation\Model\StockClass` tests for a stock class or its interceptor, `Hyva\AdminFoundation\Model\Value` checks ids and text.

With compiled interceptors (`creatuity/magento2-interceptors`), plugin lists are written into `generated/code/Magento/.../Interceptor.php`. After adding, removing or renaming a plugin on a Magento class, delete the interceptors that name the old plugin as well as `generated/code/Hyva/Admin*` and `generated/metadata/*`, then clean the `config` cache.

## Tests

There are two suites. Keep them small: add a test only when it guards a core workflow or a regression that has happened, not to cover every class.

**Unit tests** live in `src/<Module>/Test/Unit` and cover the core decisions: grid, form and configuration translation, the native-or-fallback route decision, the style build, the shell's menu and user settings. They use Magento's unit test framework and must run on the PHPUnit versions Magento 2.4.6 to 2.4.8 ship (9.6 to 12) on PHP 8.1 and later: declare data providers with both the `@dataProvider` annotation and the `#[DataProvider]` attribute, and avoid PHPUnit 10+ only helpers such as `createConfiguredStub()`. From the Magento root (inside the PHP container in a Docker setup; use the checkout's path when the package is installed from one):

```sh
php vendor/bin/phpunit --no-configuration \
    --bootstrap dev/tests/unit/framework/bootstrap.php \
    vendor/hyva-themes/magento2-admin-theme/src/*/Test/Unit
```

`GridPresentationTest` also loads the shipped `src/AdminCompatibility/etc/adminhtml/di.xml` and checks every grid presentation entry in it, so a typo in a shipped option fails the suite. Compatibility modules in `hyva-themes/commerce-admin-theme-compat` keep their unit tests in `src/module-*/Test/Unit` and run the same way.

**Browser tests** live in `tests/playwright`, which is left out of package archives, so they run from a checkout against a developer-mode installation with sample data. [tests/playwright/README.md](../tests/playwright/README.md) has the prerequisites, the commands and variables, what each spec checks, and which throwaway records they create.

## Before a release

CI runs the static checks and an admin static-content build, not the suites. Run these locally, from the Magento root:

1. PHPCS with the Magento2 standard, with 0 errors:

   ```sh
   vendor/bin/phpcs --standard=Magento2 --extensions=php,phtml --ignore='*/src/TwPhp/*' -n \
       vendor/hyva-themes/magento2-admin-theme/src
   ```

2. The styles codemod, with "Would change 0 files" and "Manual: 0". Without `--write` it only reports:

   ```sh
   php vendor/hyva-themes/magento2-admin-theme/dev/styles-codemod.php vendor/hyva-themes/magento2-admin-theme/src
   ```

3. The stylesheet build, with no compile error: `bin/magento hyva:admin:build`.
4. The unit suite and the Playwright suite, both passing.
