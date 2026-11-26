<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

interface LegacyGridContextInterface
{
    public function prepare(callable $read): ?array;
}
