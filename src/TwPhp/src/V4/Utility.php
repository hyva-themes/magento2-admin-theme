<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * A registered utility (`Utility` in utilities.ts): `kind` is 'static' or 'functional'.
 * `compileFn(Candidate): list<Node>|null|false`: a node list, `null` = JavaScript `undefined` ("this utility does not
 * match, try the next one"), `false` = JavaScript `null` ("stop, nothing more to generate").
 */
final class Utility
{
    /** @var string */
    public $kind;
    /** @var callable */
    public $compileFn;
    /** @var array{types:list<string>}|null */
    public $options;

    /** @param array{types:list<string>}|null $options */
    public function __construct(string $kind, callable $compileFn, ?array $options = null)
    {
        $this->kind = $kind;
        $this->compileFn = $compileFn;
        $this->options = $options;
    }
}
