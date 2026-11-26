<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

interface FieldRendererInterface
{
    public function templateFor(array $configuration): ?string;
}
