<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\DesignSystem;

/** Port of `compat/apply-keyframes-to-theme.ts`. */
final class ApplyKeyframesToTheme
{
    /** @param array{theme:array<string,mixed>} $resolvedConfig */
    public static function applyKeyframesToTheme(DesignSystem $designSystem, array $resolvedConfig): void
    {
        foreach (self::keyframesToRules($resolvedConfig) as $rule) {
            $designSystem->theme->addKeyframes($rule);
        }
    }

    /**
     * @param array{theme:array<string,mixed>} $resolvedConfig
     * @return list<AtRule>
     */
    public static function keyframesToRules(array $resolvedConfig): array
    {
        $rules = [];
        if (array_key_exists('keyframes', $resolvedConfig['theme'])) {
            foreach ($resolvedConfig['theme']['keyframes'] ?? [] as $name => $keyframe) {
                $rules[] = AstUtil::atRule('@keyframes', (string) $name, PluginApi::objectToAst($keyframe));
            }
        }
        return $rules;
    }
}
