<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Avatar;

use Hyva\AdminShell\Model\Avatar\Initials;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InitialsTest extends TestCase
{
    #[DataProvider('initials')]
    public function testInitials(?string $first, ?string $last, ?string $username, string $expected): void
    {
        self::assertSame($expected, Initials::of($first, $last, $username));
    }

    public static function initials(): array
    {
        return [
            'first and last' => ['John', 'Doe', 'jdoe', 'JD'],
            'lowercase names' => ['jane', 'smith', 'admin', 'JS'],
            'first only' => ['Cher', '', 'cher', 'C'],
            'last only' => [null, 'Prince', 'prince', 'P'],
            'no names' => ['', '  ', 'alexandra', 'A'],
            'nothing' => [null, null, null, ''],
            'multibyte' => ['émile', 'Øster', 'emile', 'ÉØ'],
            'multibyte username' => ['', '', 'łukasz', 'Ł'],
            'padded' => ['  ann ', ' lee', 'ann', 'AL'],
        ];
    }

    #[DataProvider('names')]
    public function testName(?string $first, ?string $last, ?string $username, string $expected): void
    {
        self::assertSame($expected, Initials::name($first, $last, $username));
    }

    public static function names(): array
    {
        return [
            'first and last' => ['John', 'Doe', 'jdoe', 'John Doe'],
            'first only' => ['Cher', null, 'cher', 'Cher'],
            'last only' => ['', 'Prince', 'prince', 'Prince'],
            'falls back to the username' => [' ', '', 'alexandra', 'alexandra'],
            'collapses whitespace' => ["Mary\tAnn", 'Lee ', 'mal', 'Mary Ann Lee'],
        ];
    }
}
