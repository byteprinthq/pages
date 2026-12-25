<?php

declare(strict_types=1);

namespace Pages;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;

/**
 * What other extensions may use. Ask first whether Pages is there:
 *
 *     $there = class_exists(\Pages\Pages::class) && app(ExtensionRepository::class)->enabled()->has('pages');
 *
 * Kinds: imprint, privacy, terms, rules, help, empty.
 */
final class Pages
{
    public const array KINDS = ['imprint', 'privacy', 'terms', 'rules', 'help', 'empty'];

    private const string CACHE = 'pagesx:live';

    /** Changes with every change of a page and is part of the name above. */
    private const string STAMP = 'pagesx:stamp';

    /**
     * The published page of a kind that the reader may open, or null.
     *
     * @return array{title: string, url: string}|null
     */
    public static function of(string $kind, ?string $language = null, ?User $reader = null): ?array
    {
        $language = Words::known($language);
        $page = array_find(self::live(), fn (array $page): bool => $page['kind'] === $kind && self::may($page, $reader));

        return $page === null ? null : ['title' => self::pick($page['titles'], $language, $page['main']), 'url' => self::address($page['slug'], $language)];
    }

    /** False only when a page of this kind requires agreement and this person has not agreed to the version that counts. */
    public static function hasAgreed(User $user, string $kind): bool
    {
        return array_all(self::waiting($user, administrators: true), fn (array $page): bool => $page['kind'] !== $kind);
    }

    /**
     * What a new account must agree to, for a sign-up form to show.
     *
     * @return list<array{id: int, kind: string, title: string, url: string, version: int}>
     */
    public static function required(?string $language = null): array
    {
        $language = Words::known($language);

        return array_values(array_map(fn (array $page): array => self::card($page, $language), array_filter(self::live(), self::asks(...))));
    }

    /**
     * Keeps that somebody agreed, for the pages of this list that ask for it. Give the version that was shown.
     *
     * @param  list<array{id: int|string, version: int|string}>  $pages
     */
    public static function agree(User $user, array $pages, string $how = 'signup', ?string $language = null): int
    {
        $language = Words::known($language ?? $user->language);
        $live = array_column(array_filter(self::live(), self::asks(...)), null, 'id');
        $rows = [];
        foreach ($pages as $one) {
            $page = $live[(int) ($one['id'] ?? 0)] ?? null;
            $version = (int) ($one['version'] ?? 0);
            // Only a version that exists and still counts: what was shown before the owner asked again is not an agreement to what stands there now.
            if ($page === null || $version < $page['agree_from'] || $version > $page['version']) {
                continue;
            }
            $rows[] = ['user_id' => $user->id, 'page_id' => $page['id'], 'slug' => $page['slug'], 'title' => self::pick($page['titles'], $language, $page['main']),
                'version' => $version, 'language' => $language, 'how' => $how === 'signin' ? 'signin' : 'signup', 'agreed_at' => now()];
        }

        return $rows === [] ? 0 : DB::table('pagesx_agreements')->insertOrIgnore($rows);
    }

    /**
     * The pages this person still has to agree to. Administrators are never held up.
     *
     * @return list<array<string, mixed>>
     */
    public static function waiting(User $user, bool $administrators = false): array
    {
        if ($user->root_admin && ! $administrators) {
            return [];
        }
        $asking = array_values(array_filter(self::live(), self::asks(...)));
        if ($asking === []) {
            return [];
        }
        $given = DB::table('pagesx_agreements')->where('user_id', $user->id)->whereIn('page_id', array_column($asking, 'id'))
            ->groupBy('page_id')->selectRaw('page_id, max(version) as version')->pluck('version', 'page_id');

        return array_values(array_filter($asking, fn (array $page): bool => (int) ($given[$page['id']] ?? 0) < $page['agree_from']));
    }

    /** @return array{id: int, kind: string, title: string, url: string, version: int} */
    public static function card(array $page, string $language): array
    {
        return ['id' => $page['id'], 'kind' => $page['kind'], 'title' => self::pick($page['titles'], $language, $page['main']),
            'url' => self::address($page['slug'], $language), 'version' => $page['version']];
    }

    /** The published pages, in the owner's order, without their texts. */
    public static function live(): array
    {
        // The stamp is read before the database: who reads while somebody saves keeps the old list under the old name, where nobody looks any more.
        return Cache::remember(self::CACHE.':'.self::stamp(), 300, fn (): array => DB::table('pagesx_pages as p')
            ->join('pagesx_versions as v', fn ($join) => $join->on('v.page_id', '=', 'p.id')->on('v.number', '=', 'p.version'))
            ->where('p.published', true)->orderBy('p.position')->orderBy('p.id')
            ->get(['p.id', 'p.kind', 'p.slug', 'p.audience', 'p.footer', 'p.menu', 'p.signin', 'p.noindex', 'p.dated', 'p.must', 'p.agree_from', 'p.version', 'v.texts', 'v.main', 'v.created_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => $row->kind, 'slug' => $row->slug, 'audience' => $row->audience,
                'footer' => (bool) $row->footer, 'menu' => (bool) $row->menu, 'signin' => (bool) $row->signin, 'noindex' => (bool) $row->noindex, 'dated' => (bool) $row->dated,
                'must' => (bool) $row->must, 'agree_from' => (int) $row->agree_from, 'version' => (int) $row->version, 'main' => $row->main, 'at' => $row->created_at,
                'titles' => array_map(fn (array $text): string => (string) ($text['title'] ?? ''), (array) json_decode($row->texts, true)),
            ])->all());
    }

    /** Only after the change is written: whoever reads in between must not keep the old list under the new name. */
    public static function changed(): void
    {
        DB::afterCommit(static fn () => Cache::forever(self::STAMP, Str::random(12)));
    }

    /** By chance and not counted: a counter that the cache lost would begin again and find old lists. */
    private static function stamp(): string
    {
        $stamp = Cache::get(self::STAMP);
        if (! is_string($stamp)) {
            Cache::add(self::STAMP, Str::random(12));
            $stamp = (string) Cache::get(self::STAMP);
        }

        return $stamp;
    }

    public static function may(array $page, ?User $reader): bool
    {
        return match ($page['audience']) {
            'all' => true,
            'users' => $reader !== null,
            default => (bool) $reader?->root_admin,
        };
    }

    /**
     * The asked language, else the page's own, else English, else whatever there is.
     *
     * @template T
     *
     * @param  array<string, T>  $texts
     * @return T
     */
    public static function pick(array $texts, string $language, string $main): mixed
    {
        return $texts[$language] ?? $texts[$main] ?? $texts['en'] ?? array_values($texts)[0] ?? '';
    }

    public static function address(string $slug, ?string $language = null): string
    {
        return url("/pages/$slug").($language === null ? '' : "?lang=$language");
    }

    private static function asks(array $page): bool
    {
        return $page['must'] && $page['audience'] !== 'admins' && $page['agree_from'] > 0;
    }
}
