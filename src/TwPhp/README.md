# Bundled tw-php

This directory is a verbatim copy of [tw-php](https://github.com/twphp/twphp) (`src`, `resources`, `autoload.php`, `LICENSE`, `THIRD_PARTY_NOTICES.md`), taken from the 0.2.1 line with the unreleased changes as of December 2026. It compiles Tailwind CSS 4.3.3 in PHP.

It is not a Magento module. `Hyva_AdminFoundation`'s `registration.php` loads it only when Composer has not installed `hyva-themes/tw-php`, so the directory can be deleted once the package is required instead.

Only `Hyva\AdminFoundation\Model\Style\Engine` uses it. Do not edit these files: copy a newer release over them instead.
