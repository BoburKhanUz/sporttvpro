<?php

namespace App\Services\Translation;

/** Tanlangan driver ishlashga tayyormi — buyruq va admin panel bir xil javob bersin. */
final class TranslationSetup
{
    /** Xizmat => `.env` kaliti */
    public const KEYS = ['openrouter' => 'OPENROUTER_API_KEY', 'gemini' => 'GEMINI_API_KEY', 'claude' => 'ANTHROPIC_API_KEY'];

    /** @return array{string, string} [xizmat, model]; OpenRouter nomida ham ":" bor (`:free`) */
    public static function split(string $model): array
    {
        return preg_match('/^(gemini|claude):(.+)$/', $model, $m) === 1 ? [$m[1], $m[2]] : ['openrouter', $model];
    }

    /**
     * Faqat kaliti qo'yilgan modellar.
     *
     * @param  array<int, string>  $models
     * @return list<string>
     */
    public static function usable(array $models): array
    {
        return array_values(array_filter(
            $models,
            fn (string $model): bool => filled(config('services.'.(self::split($model)[0] === 'claude' ? 'anthropic' : self::split($model)[0]).'.key')),
        ));
    }

    /** Qo'yilmagan `.env` kaliti yoki null (hammasi joyida). */
    public static function missing(): ?string
    {
        [$env, $value] = match (config('translation.driver')) {
            'local' => ['TRANSLATION_LOCAL_URL', config('translation.local.base_url')],
            'openrouter' => ['OPENROUTER_API_KEY', self::usable((array) config('translation.openrouter.models'))],
            default => ['ANTHROPIC_API_KEY', config('services.anthropic.key')],
        };

        return blank($value) ? $env : null;
    }

    public static function label(): string
    {
        return match (config('translation.driver')) {
            'local' => 'Hy-MT3',
            'openrouter' => implode(' → ', self::usable((array) config('translation.openrouter.models'))),
            default => (string) config('translation.model'),
        };
    }
}
