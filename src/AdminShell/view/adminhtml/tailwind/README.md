# Admin styles

Hyvä Admin compiles one stylesheet per admin theme from the Shell host and every enabled module that takes part. The compiler is [tw-php](../../../../TwPhp/README.md), a PHP port of Tailwind CSS 4.3 bundled with the theme. Node is not needed on the server or by module authors.

## For module authors

A module takes part when it is enabled and has a manifest at `view/adminhtml/tailwind/hyva-admin.json`. The manifest names the folders and files the build reads for Tailwind classes, and the file types to read in each folder:

```json
{
    "source": "view/adminhtml/tailwind/module.css",
    "scan": {
        "view/adminhtml": ["phtml", "xml"],
        "view/adminhtml/web/js": ["js"],
        "ViewModel": ["php"],
        "view/adminhtml/web/js/editor.js": [],
        "Vendor_Other::view/adminhtml/templates/catalog": ["phtml"]
    },
    "exclude": ["view/adminhtml/web/js/vendor"],
    "safelist": ["bg-{red,amber,green}-600"]
}
```

- `scan` maps a path to its file extensions. Paths are relative to the module. A folder is read with all its subfolders. A path that does not exist is skipped.
- `["*"]`, or an empty list, reads every text file in a folder. Images, fonts, archives, stylesheets and lock files are skipped. An empty list on a file reads just that file.
- A path can be a glob with `*` (any part of a name), `**` (any number of folders) and `{a,b}`. With file extensions, the glob names folders: `"view/adminhtml/templates/*/form": ["phtml"]` reads the `.phtml` files in every `form` folder one level below `templates`, and `["*"]` reads every file in them. With an empty list, the glob names files: `"view/adminhtml/web/js/*.js": []`. The part before the first wildcard must be an existing folder. `..` is not allowed.
- A `Vendor_Module::path` entry reads a folder of another module, when that module is enabled, for templates this module renders from there.
- `exclude` is optional. It lists folders, files or globs under the scanned paths that are not read, for example a copied vendor library. The paths have the same form as in `scan`.
- `safelist` is optional. It lists class names that are always compiled, for classes that no scanned file contains in full. An entry can use brace expansion: `bg-{red,amber,green}-600` is three classes and `w-{1..4}` four. A manifest's safelist can expand to at most 1,000 classes. Entries cannot contain spaces, double quotes or backslashes, and they get the same safety checks as scanned classes. Prefer scanning the file that uses a class: the safelist is for the few classes that code composes at run time.
- `source` is optional. Use it for rules that utilities cannot express. It can use `@apply`, `@utility`, `@layer` and the admin tokens from `theme.css`, and can `@import` other files from the same folder. Put rules under `@layer components` with module-specific class names.

Tailwind's own `*` syntax works in scanned files and in the safelist: `*:rounded-md`, `**:data-[slot=x]:p-2`, `[&>*]:p-2`, `w-[calc(100%*2)]`. A layout XML `htmlClass` accepts only letters, digits, spaces and `-_/:.[]&@()`, so classes with `*`, `!`, `=`, `>` or `%` belong in a template.

Write complete class names: a class assembled from string fragments is not found. Magento core and modules without a manifest are not scanned, because their class names (`grid`, `hidden`, `container`) are also Tailwind utilities.

Nothing else is needed: no compiled file and no command. After the module is enabled, the next admin page builds a new stylesheet. In developer mode, an edited manifest, template or source is picked up on the next page load. An older manifest whose `scan` is a list of paths still works and reads every file in them; an `asset` entry is ignored.

## When the stylesheet is built

- **Static-content deployment** builds it for the enabled admin theme. A failed build is logged and does not fail the deployment. For a database-free deployment, list admin theme codes in `hyva_admin/styles/deploy_themes` in `app/etc/env.php`; an empty array turns the hook off.
- **`bin/magento hyva:admin:build [--theme Vendor/theme]`** builds it on demand and prints the compile error in full. `hyva:admin:styles:build` is an alias.
- **The first admin page without a stylesheet** shows a "Building the admin theme" screen and asks the server to build. When the stylesheet has loaded, the screen fades out. Only signed-in admin users can start a build (`hyva_admin_styles/build/index`, any admin role), and only for `Hyva/admin` or one of its child themes.
- **An outdated stylesheet** (developer mode: a scanned file or module changed; production: a new deployed version) is used straight away while the page asks for a rebuild in the background, then the new stylesheet replaces it.

No compiled stylesheet ships with the package. If a build fails, the error appears under **Needs attention** and pages keep the last stylesheet that built. With no earlier build, the build screen shows the error with **Try again** and a link to the original Magento page. A failed build is retried after a minute, or sooner when its inputs change.

The sign-in, password reset and two-step verification pages never build anything. They use plain CSS and JavaScript in `view/adminhtml/login`, written by hand with generic class names. Static-content deployment copies them, with the two fonts, to the root of `pub/static` without their header comments, so the pages link `/static/version…/styles.css` and `/static/version…/scripts.js`. A sign-in page copies any file that is missing, and outside production mode any that changed. A request from someone who is not signed in cannot start the compiler. The build screen uses `web/css/building.css`, which is written by hand for the same reason.

## What a build produces

One compile produces two files under `pub/static/_cache/admin/<fingerprint>/`, with names shortened to 16 hexadecimal characters:

- `native-<sha256>.css` for native pages;
- `compat-<sha256>.css` for pages in the compatibility shell, with `rem` lengths in declarations divided by 0.625 for Magento's 62.5% root size. Media and container queries keep their values.

Three small JSON files point to them: `<fingerprint>/manifest.json`, the production release pointer `releases/<key>.json` (keyed by theme, deployed static version and module list) and the theme's last good build `latest/<name>.json`, where the name is an HMAC of the theme code keyed with the deployment's crypt key, so the public address cannot be derived from the theme. None of these files names the theme. Builds that nothing points to are removed after a day. Publishing a build also removes the former `_cache/hyva-admin` folder and the former `last` pointers. Failures are recorded in `var/hyva-admin/styles`, next to tw-php's scan cache.

The fingerprint is a hash of every input path with its size and modification time. Production does not compute it on page requests.

## Deployment notes

- `pub/static/_cache/admin` must be writable for builds on first use. With several application nodes, share it between them (as `pub/static` usually is) or build during deployment.
- A read-only `pub/static` works when the deployment built the stylesheet and copied the sign-in files. Otherwise admin pages show the build error.

`web/js/alpine-csp.min.js` is a copy of `@alpinejs/csp` 3.17.5 (`dist/cdn.min.js`). Replace it by hand to update Alpine.

[Registry](../../../../AdminFoundation/Model/Style/Registry.php) · [Builder](../../../../AdminFoundation/Model/Style/Builder.php) · [Styles view model](../../../../AdminFoundation/ViewModel/Styles.php)
