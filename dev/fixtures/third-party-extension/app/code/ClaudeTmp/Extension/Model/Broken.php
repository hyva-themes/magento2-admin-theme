<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/** Reads the switches for the deliberately broken parts (Stores > Configuration > Claude Tmp Extension). */
class Broken
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function is(string $part): bool
    {
        return $this->config->isSetFlag('claude_tmp/broken/' . $part);
    }
}
