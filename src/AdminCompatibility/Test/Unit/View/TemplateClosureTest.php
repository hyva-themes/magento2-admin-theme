<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\View;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A closure in a template does not see the template's variables unless it captures them, and the
 * failure only shows when the closure runs, often on a rarely rendered branch.
 */
class TemplateClosureTest extends TestCase
{
    private const TEMPLATE_VARIABLES = ['$block', '$escaper', '$icons', '$viewModels'];

    #[DataProvider('templates')]
    public function testClosuresCaptureTheTemplateVariablesTheyUse(string $template): void
    {
        $missing = [];
        foreach ($this->closures((string) file_get_contents($template)) as [$line, $bound, $body]) {
            foreach (array_diff(array_intersect(self::TEMPLATE_VARIABLES, $body), $bound) as $variable) {
                $missing[] = "line $line: $variable";
            }
        }

        $this->assertSame([], $missing);
    }

    public static function templates(): iterable
    {
        $root = dirname(__DIR__, 3) . '/view';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'phtml') {
                yield substr($file->getPathname(), strlen($root) + 1) => [$file->getPathname()];
            }
        }
    }

    /**
     * @return list<array{int, list<string>, list<string>}> line, parameters plus captured variables, variables in the body
     */
    private function closures(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ));
        $closures = [];
        $tokenCount = count($tokens);
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION || ($tokens[$index + 1] ?? null) !== '(') {
                continue;
            }
            $bound = [];
            $position = $index + 1;
            $depth = 0;
            // Parameters, then an optional use list, up to the opening brace of the body.
            for (; $position < $tokenCount && $tokens[$position] !== '{'; $position++) {
                if (is_array($tokens[$position]) && $tokens[$position][0] === T_VARIABLE) {
                    $bound[] = $tokens[$position][1];
                }
            }
            $body = [];
            for (; $position < $tokenCount; $position++) {
                $current = $tokens[$position];
                if ($current === '{' || (is_array($current) && in_array($current[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($current === '}' && --$depth === 0) {
                    break;
                } elseif (is_array($current) && $current[0] === T_VARIABLE) {
                    $body[] = $current[1];
                }
            }
            $closures[] = [$token[2], $bound, array_values(array_unique($body))];
        }

        return $closures;
    }
}
