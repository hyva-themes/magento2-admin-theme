<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

/**
 * Theme styles codemod: rewrites class-string constants to the Styles resolver (docs/theme-styles.md).
 *
 *   SectionFrame::CARD                      ->  $styles->get('section-frame.card')
 *   ControlClasses::button('small', 'quiet') ->  $styles->button('small', 'quiet')
 *
 * Templates get `$styles = $viewModels->require(Styles::class);` after their imports, and lose imports nothing uses
 * any more. A PHP class gets `$this->styles->get(…)` and the Styles constructor argument. It runs from the Magento root
 * (it reads the style names from the live catalog, so a module's own registered holders are included):
 *
 *   php vendor/hyva-themes/magento2-admin-theme/dev/styles-codemod.php [--write] [--verbose] [--exclude=glob …] [path …]
 *
 * Without --write it changes nothing and reports what it would do. It is idempotent: converted code has no
 * constants left to convert, and the require line and constructor argument are added once. What it cannot convert
 * safely (a constant in a static method, a class constant or property default, a closure in a template, a static
 * helper of a holder class) is listed under "manual". --exclude skips files whose path matches the glob (repeatable,
 * matched with fnmatch against the full path, e.g. --exclude='*product/widgets/configurations.phtml').
 */

use Hyva\AdminShell\Model\Styles\Catalog;
use Magento\Framework\App\Bootstrap;

// phpcs:disable Magento2.Security.IncludeFile,Magento2.Security.LanguageConstruct,Magento2.Functions.DiscouragedFunction,Magento2.Files.LineLength

$arguments = array_slice($argv, 1);
$write = in_array('--write', $arguments, true);
$verbose = in_array('--verbose', $arguments, true);
$excludes = array_values(array_map(
    static fn ($argument) => substr($argument, 10),
    array_filter($arguments, static fn ($argument) => str_starts_with($argument, '--exclude='))
));
$paths = array_values(array_filter($arguments, static fn ($argument) => !str_starts_with($argument, '--')));
if (!$paths) {
    $paths = ['vendor/hyva-themes/magento2-admin-theme/src', 'vendor/hyva-themes/commerce-admin-theme-compat/src'];
}

require getcwd() . '/app/bootstrap.php';
$objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objectManager->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$catalog = $objectManager->get(Catalog::class);

/** @var array<string, string> $names "Class::CONST" => style name */
$names = [];
$holders = [];
foreach ($catalog->entries() as $name => $entry) {
    if (preg_match('/^([\w\\\\]+)::([A-Z][A-Z0-9_]*)$/D', $entry['source'], $match) && $match[2] !== 'SIZES') {
        $names[$match[1] . '::' . $match[2]] = $name;
        $holders[$match[1]] = true;
    }
}

const STYLES_CLASS = 'Hyva\\AdminShell\\Ui\\Styles';
const CONTROL_CLASSES = 'Hyva\\AdminShell\\Ui\\ControlClasses';

$report = ['files' => 0, 'templates' => 0, 'classes' => 0, 'get' => 0, 'button' => 0, 'require' => 0, 'imports' => 0, 'constructors' => 0];
$manual = [];

foreach ($paths as $path) {
    $files = is_file($path) ? [$path] : iterator_to_array(new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)
    ));
    foreach ($files as $file) {
        $file = (string) $file;
        if (!preg_match('/\.(phtml|php)$/', $file) || preg_match('~/(Test|tests|dev)/|/Model/Styles/|/Ui/Styles\.php$~', $file)) {
            continue;
        }
        foreach ($excludes as $exclude) {
            if (fnmatch($exclude, $file)) {
                continue 2;
            }
        }
        $source = file_get_contents($file);
        if ($source === false || !preg_match('/::/', $source)) {
            continue;
        }
        $result = convert($source, str_ends_with($file, '.phtml'), $names, $holders, $file);
        foreach ($result['manual'] as $line => $reason) {
            $manual[] = sprintf('%s:%d %s', $file, $line, $reason);
        }
        if ($result['source'] === $source) {
            continue;
        }
        $report['files']++;
        $report[str_ends_with($file, '.phtml') ? 'templates' : 'classes']++;
        foreach (['get', 'button', 'require', 'imports', 'constructors'] as $key) {
            $report[$key] += $result[$key];
        }
        if ($verbose) {
            printf("%s: %d get, %d button\n", $file, $result['get'], $result['button']);
        }
        if ($write) {
            file_put_contents($file, $result['source']);
        }
    }
}

printf(
    "%s %d files (%d templates, %d PHP classes): %d constants -> get(), %d button() calls, %d require lines, %d imports removed, %d constructors\n",
    $write ? 'Changed' : 'Would change',
    $report['files'],
    $report['templates'],
    $report['classes'],
    $report['get'],
    $report['button'],
    $report['require'],
    $report['imports'],
    $report['constructors']
);
printf("Manual: %d\n", count($manual));
foreach ($manual as $line) {
    echo '  ', $line, "\n";
}

/**
 * @param array<string, string> $names
 * @param array<string, true> $holders
 * @return array{source: string, get: int, button: int, require: int, imports: int, constructors: int, manual: array<int, string>}
 */
function convert(string $source, bool $template, array $names, array $holders, string $file): array
{
    $tokens = token_get_all($source);
    [$namespace, $uses, $useTokens] = imports($tokens);
    $result = ['get' => 0, 'button' => 0, 'require' => 0, 'imports' => 0, 'constructors' => 0, 'manual' => []];
    $className = null;
    $classIsHolder = false;
    $variable = '$styles';
    if ($template && preg_match('/\$styles\b/', $source)
        && !preg_match('/\$styles\s*=\s*\$viewModels->require\(\\\\?(Hyva\\\\AdminShell\\\\Ui\\\\)?Styles::class\)/', $source)
    ) {
        $variable = '$uiStyles';
    }

    // Contexts: a stack of [kind, braceDepth] for class, method (static or not), closure and constant/property.
    $stack = [];
    $depth = 0;
    $pending = null;
    $pendingAt = null;
    $seenMethods = [];
    $closures = []; // template closures that need the styles variable: T_FUNCTION token index => true
    $statement = null; // 'const' or 'property' while inside such a declaration
    $edits = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        $id = is_array($token) ? $token[0] : null;
        $text = is_array($token) ? $token[1] : $token;
        if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
            $depth++;
            $statement = null;
            if ($pending !== null) {
                $stack[] = [$pending, $depth, $pendingAt];
                $pending = null;
            }
            continue;
        }
        if ($text === '}') {
            if ($stack && end($stack)[1] === $depth) {
                array_pop($stack);
            }
            $depth--;
            continue;
        }
        if ($text === ';') {
            $statement = null;
            if ($pending !== null && str_starts_with($pending, 'method')) {
                $pending = null; // abstract or interface method
            }
            continue;
        }
        if (in_array($id, [T_CLASS, T_TRAIT, T_ENUM, T_INTERFACE], true) && !isDoubleColon($tokens, $i - 1)) {
            $name = nextToken($tokens, $i);
            if (is_array($name) && $name[0] === T_STRING) {
                $className = ltrim($namespace . '\\' . $name[1], '\\');
                $classIsHolder = isset($holders[$className]);
                $pending = 'class';
            }
            continue;
        }
        if ($id === T_FUNCTION) {
            $inClassBody = $stack && end($stack)[0] === 'class';
            $static = previousIs($tokens, $i, T_STATIC);
            $pending = $inClassBody ? ($static ? 'method-static' : 'method') : ($static ? 'closure-static' : 'closure');
            $pendingAt = $i;
            continue;
        }
        if ($id === T_CONST && $stack && end($stack)[0] === 'class') {
            $statement = 'const';
            continue;
        }
        if ($id === T_VARIABLE && $stack && end($stack)[0] === 'class' && $statement === null) {
            $statement = 'property';
            continue;
        }
        if (!in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC], true)
            || !isDoubleColon($tokens, $i + 1)
        ) {
            continue;
        }
        $member = $tokens[$i + 2] ?? null;
        if (!is_array($member) || $member[0] !== T_STRING) {
            continue;
        }
        $owner = resolveClass($text, $namespace, $uses, $className);
        if ($owner === null || !isset($holders[$owner])) {
            continue;
        }
        $line = $token[2];
        $isCall = nextText($tokens, $i + 2) === '(';
        $key = $owner . '::' . $member[1];
        if (!$isCall && !isset($names[$key])) {
            continue; // not a style (an array, an id)
        }
        if ($isCall && !($owner === CONTROL_CLASSES && $member[1] === 'button')) {
            $passesStyles = helperTakesStyles($owner, $member[1]) && callPassesStyles($tokens, $i + 3);
            if (!$classIsHolder && !$passesStyles && helperUsesStyles($owner, $member[1], $names)) {
                $result['manual'][$line] = 'static helper ' . shortName($owner) . '::' . $member[1]
                    . '() builds class strings: give it the Styles instance';
            }
            continue;
        }
        $context = currentContext($stack);
        if ($statement !== null) {
            if (!$classIsHolder) {
                $result['manual'][$line] = 'in a class ' . $statement . ' declaration: ' . $key;
            }
            continue;
        }
        if (!$template && ($context !== 'method' || $classIsHolder)) {
            // Once per method: a holder's static helper, or a static method elsewhere.
            $method = shortName((string) $className) . '::' . currentMethod($stack, $tokens) . '()';
            $takesStyles = $className !== null && helperTakesStyles($className, currentMethod($stack, $tokens));
            if ($method !== 'ControlClasses::button()' && !$takesStyles && !isset($seenMethods[$method])) {
                $seenMethods[$method] = true;
                $result['manual'][$line] = $method . ' (' . $context . ') builds class strings from styles';
            }
            continue;
        }
        if ($template && $context === 'closure') {
            // Every closure around this one gets the variable in its use list.
            foreach ($stack as $frame) {
                if (str_starts_with($frame[0], 'closure')) {
                    $closures[$frame[2]] = true;
                }
            }
        }
        $target = $template ? $variable : '$this->styles';
        if ($isCall) {
            $edits[] = [$i, $i + 2, $target . '->button'];
            $result['button']++;
        } else {
            $edits[] = [$i, $i + 2, $target . "->get('" . $names[$key] . "')"];
            $result['get']++;
        }
    }

    if (!$edits) {
        return ['source' => $source] + $result;
    }

    foreach (array_keys($closures) as $function) {
        $edits[] = closureUse($tokens, $function, $variable);
    }
    $edits = array_filter($edits);
    usort($edits, static fn ($a, $b) => $a[0] <=> $b[0]);
    foreach (array_reverse($edits) as [$from, $to, $replacement]) {
        array_splice($tokens, $from, $to - $from + 1, [$replacement]);
    }
    $output = implode('', array_map(static fn ($token) => is_array($token) ? $token[1] : $token, $tokens));

    // Drop imports of holder classes nothing refers to any more.
    foreach ($useTokens as $alias => $statementText) {
        $imported = $uses[strtolower($alias)] ?? '';
        if (isset($holders[$imported]) && !preg_match('/(?<![\w\\\\$])' . preg_quote($alias, '/') . '\b/', str_replace($statementText, '', $output))) {
            $output = preg_replace('/^[ \t]*' . preg_quote($statementText, '/') . '[ \t]*\R/m', '', $output, 1);
            $result['imports']++;
        }
    }

    if ($template) {
        $output = addRequire($output, $variable, $result);
    } else {
        $output = addConstructorArgument($output, $result, $file);
    }

    return ['source' => $output] + $result;
}

function addRequire(string $source, string $variable, array &$result): string
{
    if (preg_match('/' . preg_quote($variable, '/') . '\s*=\s*\$viewModels->require\(/', $source)) {
        return $source;
    }
    $importStyles = !preg_match('/^use\s+[\w\\\\]+\\\\Styles\s*;|^use\s+[\w\\\\]+\s+as\s+Styles\s*;/m', $source)
        || preg_match('/^use\s+Hyva\\\\AdminShell\\\\Ui\\\\Styles\s*;/m', $source);
    $class = $importStyles ? 'Styles' : '\\' . STYLES_CLASS;
    $line = $variable . ' = $viewModels->require(' . $class . '::class);';
    $result['require']++;

    // After the imports and the docblocks that follow them, or after the header of the first PHP block.
    if (preg_match_all('/^use\s+[^;]+;\R/m', $source, $matches, PREG_OFFSET_CAPTURE)) {
        $last = end($matches[0]);
        $offset = $last[1] + strlen($last[0]);
        if ($importStyles && !preg_match('/^use\s+Hyva\\\\AdminShell\\\\Ui\\\\Styles\s*;/m', $source)) {
            $source = insertImport($source, STYLES_CLASS);
            $offset += strlen('use ' . STYLES_CLASS . ";\n");
        }
        if (preg_match('/\G(\s*\/\*\*.*?\*\/\R)+/s', $source, $docs, 0, $offset)) {
            $offset += strlen($docs[0]);
        }
        return substr_replace($source, $line . "\n", $offset, 0);
    }
    if (preg_match('/^<\?php\R(\/\*\*.*?\*\/\R)?(\s*\/\*\*.*?\*\/\R)*/s', $source, $header)) {
        $imports = $importStyles ? "\nuse " . STYLES_CLASS . ";\n\n" : '';
        return substr_replace($source, $header[0] . $imports . $line . "\n", 0, strlen($header[0]));
    }

    return "<?php\n" . $line . "\n?>\n" . $source;
}

/** Add `private readonly Styles $styles` to the constructor (before its first optional argument). */
function addConstructorArgument(string $source, array &$result, string $file): string
{
    if (preg_match('/\bStyles\s+\$styles\b/', $source)) {
        return $source;
    }
    if (!preg_match('/function\s+__construct\s*\(/', $source, $match, PREG_OFFSET_CAPTURE)) {
        $result['manual'][0] = 'no constructor to add Styles to (add one, or inject it in the parent): ' . basename($file);
        return $source;
    }
    $open = $match[0][1] + strlen($match[0][0]);
    $level = 1;
    for ($close = $open; $close < strlen($source) && $level > 0; $close++) {
        $level += $source[$close] === '(' ? 1 : ($source[$close] === ')' ? -1 : 0);
    }
    $close--;
    $parameters = substr($source, $open, $close - $open);
    $promoted = (bool) preg_match('/\b(private|protected|public)\b/', $parameters);
    $argument = $promoted ? 'private readonly Styles $styles' : 'Styles $styles';
    $indent = preg_match('/\R([ \t]+)\S[^\r\n]*$/', rtrim($parameters), $m) ? $m[1] : '        ';
    // Before the first optional parameter, so no required parameter follows an optional one.
    if (preg_match('/,\s*\R?[ \t]*(?=[^,]*=)/', $parameters, $optional, PREG_OFFSET_CAPTURE)
        || preg_match('/^\s*(?=[^,]*=)/', $parameters, $optional, PREG_OFFSET_CAPTURE)
    ) {
        $position = $open + $optional[0][1] + strlen($optional[0][0]);
        $source = substr_replace($source, $argument . ",\n" . $indent, $position, 0);
        $result['manual'][1] = 'Styles inserted before an optional constructor argument; check positional callers: ' . basename($file);
    } elseif (trim($parameters) === '') {
        $source = substr_replace($source, $argument, $open, 0);
    } else {
        $trimmed = rtrim($parameters);
        $comma = str_ends_with($trimmed, ',') ? '' : ',';
        $source = substr_replace($source, $trimmed . $comma . "\n" . $indent . $argument . ($comma === '' ? ',' : '') . substr($parameters, strlen($trimmed)), $open, strlen($parameters));
    }
    if (!$promoted) {
        $result['manual'][2] = 'assign $this->styles = $styles in the constructor and declare the property: ' . basename($file);
    }
    if (!preg_match('/^use\s+Hyva\\\\AdminShell\\\\Ui\\\\Styles\s*;/m', $source)) {
        $source = preg_match('/^use\s/m', $source)
            ? insertImport($source, STYLES_CLASS)
            : preg_replace('/^(namespace\s+[^;]+;\R\R?)/m', "$1use " . STYLES_CLASS . ";\n\n", $source, 1);
    }
    $result['constructors']++;

    return $source;
}

/** The name of the method the innermost method frame belongs to. */
function currentMethod(array $stack, array $tokens): string
{
    for ($k = count($stack) - 1; $k >= 0; $k--) {
        if (str_starts_with($stack[$k][0], 'method')) {
            $name = nextToken($tokens, $stack[$k][2]);
            return is_array($name) ? $name[1] : '?';
        }
    }

    return '?';
}

/** Whether a static helper already takes the Styles instance (its constants are then only the fallback). */
function helperTakesStyles(string $class, string $method): bool
{
    try {
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && ltrim($type->getName(), '\\') === STYLES_CLASS) {
                return true;
            }
        }
    } catch (ReflectionException) {
        return false;
    }

    return false;
}

/** Whether the call whose "(" is at $open passes a variable named like the Styles instance. */
function callPassesStyles(array $tokens, int $open): bool
{
    $depth = 0;
    for ($i = $open, $count = count($tokens); $i < $count; $i++) {
        $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        $depth += match ($text) { '(' => 1, ')' => -1, default => 0 };
        if (is_array($tokens[$i]) && $tokens[$i][0] === T_VARIABLE && stripos($text, 'styles') !== false) {
            return true;
        }
        if ($depth === 0) {
            return false;
        }
    }

    return false;
}

/** Whether a static helper of a holder class reads class strings (its own or another holder's constants). */
function helperUsesStyles(string $class, string $method, array $names): bool
{
    static $cache = [];
    $key = $class . '::' . $method;
    if (!isset($cache[$key])) {
        $cache[$key] = false;
        try {
            $reflection = new ReflectionMethod($class, $method);
            $lines = array_slice(
                file((string) $reflection->getFileName()),
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1
            );
            $body = implode('', $lines);
            foreach ($names as $source => $name) {
                [$owner, $constant] = explode('::', $source);
                if (preg_match('/\\b(self|static|' . preg_quote(shortName($owner), '/') . ')::' . $constant . '\\b/', $body)
                    && ($owner === $class || str_contains($body, shortName($owner)))
                ) {
                    return $cache[$key] = true;
                }
            }
            // Partial::render() prints a template, which gets the Styles instance itself.
            $cache[$key] = (bool) preg_match('/(?<!Partial)::(button|render|config|classes|\\w+Button)\\(/', $body);
        } catch (ReflectionException) {
            $cache[$key] = false;
        }
    }

    return $cache[$key];
}

/** Add an import among the top-level ones, in alphabetical order. */
function insertImport(string $source, string $class): string
{
    preg_match_all('/^use\s+\\\\?([\w\\\\]+)[^;]*;\R/m', $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    $line = 'use ' . $class . ";\n";
    foreach ($matches as $match) {
        if (strcasecmp($match[1][0], $class) > 0) {
            return substr_replace($source, $line, $match[0][1], 0);
        }
    }
    $last = end($matches);

    return substr_replace($source, $line, $last[0][1] + strlen($last[0][0]), 0);
}

/**
 * The edit that adds the variable to a template closure's use list: after "use (", or " use ($styles)" after the
 * parameters. Null when it is already there.
 */
function closureUse(array $tokens, int $function, string $variable): ?array
{
    $level = 0;
    for ($i = $function + 1; isset($tokens[$i]); $i++) {
        if ($tokens[$i] === '(') {
            $level++;
        } elseif ($tokens[$i] === ')' && --$level === 0) {
            break;
        }
    }
    $next = $i + 1;
    while (is_array($tokens[$next] ?? null) && $tokens[$next][0] === T_WHITESPACE) {
        $next++;
    }
    if (is_array($tokens[$next] ?? null) && $tokens[$next][0] === T_USE) {
        for ($open = $next; isset($tokens[$open]) && $tokens[$open] !== '('; $open++);
        for ($j = $open; isset($tokens[$j]) && $tokens[$j] !== ')'; $j++) {
            if (is_array($tokens[$j]) && $tokens[$j][0] === T_VARIABLE && $tokens[$j][1] === $variable) {
                return null;
            }
        }
        return [$open + 1, $open, $variable . ', '];
    }

    return [$i + 1, $i, ' use (' . $variable . ')'];
}

/** @return array{0: string, 1: array<string, string>, 2: array<string, string>} */
function imports(array $tokens): array
{
    $namespace = '';
    $uses = [];
    $statements = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            continue;
        }
        if ($token[0] === T_NAMESPACE) {
            $next = nextToken($tokens, $i);
            $namespace = is_array($next) ? trim($next[1], '\\') : '';
        } elseif ($token[0] === T_USE) {
            $text = '';
            for ($j = $i; $j < $count && $tokens[$j] !== ';'; $j++) {
                $text .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            }
            if (preg_match('/^use\s+\\\\?([\w\\\\]+)(?:\s+as\s+(\w+))?$/', trim($text), $match)) {
                $alias = $match[2] ?? substr($match[1], (int) strrpos('\\' . $match[1], '\\'));
                $uses[strtolower($alias)] = $match[1];
                $statements[$alias] = trim($text) . ';';
            }
        } elseif (in_array($token[0], [T_CLASS, T_TRAIT, T_INTERFACE], true)) {
            break;
        }
    }

    return [$namespace, $uses, $statements];
}

function resolveClass(string $name, string $namespace, array $uses, ?string $current): ?string
{
    $lower = strtolower($name);
    if ($lower === 'self' || $lower === 'static') {
        return $current;
    }
    if ($name[0] === '\\') {
        return ltrim($name, '\\');
    }
    $first = strtolower(strtok($name, '\\'));
    if (isset($uses[$first])) {
        return $uses[$first] . substr($name, strlen($first));
    }

    return ltrim($namespace . '\\' . $name, '\\');
}

function currentContext(array $stack): string
{
    $kinds = array_column($stack, 0);
    $last = $kinds ? end($kinds) : 'top level';
    if ($last === 'closure') {
        // A closure in an instance method has $this.
        return in_array('method', $kinds, true) ? 'method' : 'closure';
    }

    return match ($last) {
        'closure-static' => 'closure',
        'class' => 'class body',
        default => $last,
    };
}

function isDoubleColon(array $tokens, int $i): bool
{
    return is_array($tokens[$i] ?? null) && $tokens[$i][0] === T_DOUBLE_COLON;
}

function nextToken(array $tokens, int $i): mixed
{
    for ($j = $i + 1; isset($tokens[$j]); $j++) {
        if (!is_array($tokens[$j]) || !in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return $tokens[$j];
        }
    }

    return null;
}

function nextText(array $tokens, int $i): ?string
{
    $next = nextToken($tokens, $i);

    return is_array($next) ? $next[1] : $next;
}

function previousIs(array $tokens, int $i, int $id): bool
{
    for ($j = $i - 1; $j >= 0; $j--) {
        if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL, T_ABSTRACT], true)) {
            continue;
        }
        return is_array($tokens[$j]) && $tokens[$j][0] === $id;
    }

    return false;
}

function shortName(string $class): string
{
    return substr($class, (int) strrpos('\\' . $class, '\\'));
}
