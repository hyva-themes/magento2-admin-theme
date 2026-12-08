# Bundled tw-php (Tailwind CSS 4 only)

This directory is the Tailwind CSS 4 subset of [tw-php](https://github.com/twphp/twphp) (`src`, `resources`, `autoload.php`, `LICENSE`, `THIRD_PARTY_NOTICES.md`), taken from the 0.2.1 line with the unreleased changes as of December 2026. It compiles Tailwind CSS 4.3.3 in PHP without Node.

It is not a Magento module. `Hyva_AdminFoundation`'s `registration.php` loads it only when `Hyva\TwPhp\V4\Compiler` is not already autoloaded, for example from `hyva-themes/tw-php` installed with Composer, so the directory can be deleted once the package is required instead.

Only `Hyva\AdminFoundation\Model\Style\Engine` uses it, through `Hyva\TwPhp\V4\Compiler` with Node and PHP/JavaScript modules disabled.

## What was left out

Upstream tw-php also contains a Tailwind CSS 3 engine and the Node.js bridges. They are not bundled:

- `src/Compiler.php` (the Tailwind 3 compiler) and `src/Tailwind.php` (the 3/4 version switch)
- `src/V3/`, except the four classes the PHP ports of the official plugins still use under Tailwind 4: `V3/Css/Selector.php`, `V3/Css/SelNode.php`, `V3/Css/SelSelector.php` (typography) and `V3/Theme/DefaultTheme.php` (forms)
- `src/Limits.php` and the Tailwind 3 helpers in `src/Util/`: `AnimationValue`, `Color`, `ColorNames`, `Glob`, `Path`, `Prof`, `Screens`, `SelectorPrefix`, `Types`
- `resources/preflight.css` and `resources/prefixer.json` (Tailwind 3; Tailwind 4 uses `resources/v4/`)
- `src/node-bridges/` (the Node.js processes for JavaScript plugins and configs). Without them tw-php treats Node as unavailable: `@plugin "@tailwindcss/forms"` and the other official plugins use their PHP ports, and JavaScript modules are refused, which the Engine does anyway

One file differs from upstream: `src/Plugin/PluginApi.php` is reduced to the abstract plugin API, because the Tailwind 3 implementation it contained needs the removed engine. `Hyva\TwPhp\V4\Plugins\LegacyPluginApi` implements it.

## Refreshing from upstream

1. Copy `src`, `resources`, `autoload.php`, `LICENSE` and `THIRD_PARTY_NOTICES.md` of the new tw-php release over this directory.
2. Delete the paths listed above and restore `src/Plugin/PluginApi.php` from this copy (re-apply its abstract form if upstream changed the API).
3. Check that nothing else now needs a removed class: run `bin/magento hyva:admin:build` and compare the stylesheet with the one built before the refresh, and lint the directory with the oldest supported PHP version (8.1).
4. Update the version line above and `THIRD_PARTY_NOTICES.md` if upstream changed it.
