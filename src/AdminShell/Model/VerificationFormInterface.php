<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Backend\Block\Template;

interface VerificationFormInterface
{
    /** @return array{template: string, scripts: list<string>, content?: list<string>}|null */
    public function prepare(Template $block, string $action): ?array;
}
