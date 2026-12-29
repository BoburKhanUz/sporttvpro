<?php

namespace App\Services\Translation;

/** Tanlangan driver ishlashga tayyormi — buyruq va admin panel bir xil javob bersin. */
final class TranslationSetup
{
    /** Qo'yilmagan `.env` kaliti yoki null (hammasi joyida). */
    public static function missing(): ?string
    {
        [$env, $value] = match (config('translation.driver')) {
            'local' => ['TRANSLATION_LOCAL_URL', config('translation.local.base_url')],
            'openrouter' => ['OPENROUTER_API_KEY', config('services.openrouter.key')],
            default => ['ANTHROPIC_API_KEY', config('services.anthropic.key')],
        };

        return blank($value) ? $env : null;
    }

    public static function label(): string
    {
        return match (config('translation.driver')) {
            'local' => 'Hy-MT3',
            'openrouter' => 'OpenRouter: '.implode(' → ', (array) config('translation.openrouter.models')),
            default => (string) config('translation.model'),
        };
    }
}
