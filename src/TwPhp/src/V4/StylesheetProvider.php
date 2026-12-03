<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * Supplies stylesheets to `@import` / `@reference` before the filesystem loader ({@see StylesheetLoader}) is asked, so a
 * caller's cache can skip reading and parsing them (option `stylesheetProvider` of {@see Engine::parseCss()} and
 * {@see Compiler}).
 *
 * `provide()` gets the import id exactly as written (`./a.css`, `tailwindcss/theme`, `@vendor/pkg`) and the directory
 * of the importing file, and returns either null (not mine: the filesystem loader answers) or an array:
 *
 *  - `base`    string, required: directory that the stylesheet's own relative imports resolve against
 *  - `content` string: the CSS text (required unless `nodes` is given)
 *  - `path`    string: absolute path of the file it came from (reported as a dependency; required when the compiler
 *              confines imports, and then it must lie inside the allowed roots)
 *  - `nodes`   list<{@see \Hyva\TwPhp\V4\Ast\Node}>: the stylesheet already parsed and with its own imports resolved
 *              (see {@see ParsedStylesheets::resolve()}); the engine then neither parses `content` nor looks at the
 *              nested `@import`s. Ignored when source maps are requested (they need the positions of the parse)
 *  - `fresh`   bool, default false: `nodes` is a tree nobody else holds (a result of {@see ParsedStylesheets::decode()}).
 *              Without it the engine deep-copies the tree, because compiling modifies nodes in place
 *
 * Results are untrusted-but-parsed: the engine checks the shapes, the size (`content` up to 5 MiB), that every node is a
 * real AST node and the nesting depth. A provider never widens `confineImports`: with confinement on, a result whose
 * `path` is missing or outside the allowed roots is refused, exactly like a file the loader would not read. The
 * provider is trusted code (it decides what an import id means), not a place for user input.
 *
 * Invalidation is the caller's duty: the engine cannot know that a file changed. Key whatever you cache on the content
 * identity of the file and of every file it imports ({@see ParsedStylesheets::key()} over
 * `Compiler::$dependencies`).
 */
interface StylesheetProvider
{
    /**
     * @return array{base:string,content?:string,path?:string,nodes?:list<\Hyva\TwPhp\V4\Ast\Node>,fresh?:bool}|null
     */
    public function provide(string $id, string $base): ?array;
}
