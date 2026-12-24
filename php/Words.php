<?php

declare(strict_types=1);

namespace Pages;

use Illuminate\Http\Request;

final class Words
{
    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** Our name for a language. "zh", "zh-CN" and "zh-Hans" are the same to us. */
    public static function known(?string $language): string
    {
        return self::match($language) ?? self::match(config()->string('app.locale', 'en')) ?? 'en';
    }

    /** What a visitor asked for, else what the account says, else the browser's, else the panel's. */
    public static function from(Request $request): string
    {
        $asked = $request->query('lang');
        foreach ([is_string($asked) ? $asked : null, $request->user()?->language, ...$request->getLanguages()] as $one) {
            if (($known = self::match($one)) !== null) {
                return $known;
            }
        }

        return self::known(null);
    }

    /** @param array<string, string|int> $names */
    public static function say(string $key, string $language, array $names = []): string
    {
        return (string) trans("ext-pages::ui.$key", $names, self::known($language));
    }

    public static function rtl(string $language): bool
    {
        return $language === 'ar';
    }

    private static function match(?string $language): ?string
    {
        return array_find(self::LANGUAGES, fn (string $one): bool => substr($one, 0, 2) === strtolower(substr((string) $language, 0, 2)));
    }
}
