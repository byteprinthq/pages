<?php

declare(strict_types=1);

namespace Pages;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** The pages at their own addresses, made on the server: they work without sign-in and without a single script. */
final class PublicController
{
    /** What the panel draws: the links the reader may see and, when signed in, what still waits for agreement. */
    public function links(Request $request): JsonResponse
    {
        $user = $request->user();
        $language = Words::from($request);
        $links = [];
        foreach (Pages::live() as $page) {
            if (($page['footer'] || $page['menu'] || $page['signin']) && Pages::may($page, $user)) {
                $links[] = ['title' => Pages::pick($page['titles'], $language, $page['main']), 'url' => Pages::address($page['slug'], $language),
                    'footer' => $page['footer'], 'menu' => $page['menu'], 'signin' => $page['signin']];
            }
        }
        $agree = $user === null ? [] : array_map(fn (array $page): array => Pages::card($page, $language), Gate::secondFactorFirst($user) ? [] : Pages::waiting($user));

        return new JsonResponse(['links' => $links, 'agree' => $agree], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(Request $request, string $slug): Response
    {
        $user = $request->user();
        $language = Words::from($request);
        $page = array_find(Pages::live(), fn (array $page): bool => $page['slug'] === $slug);
        // A page for administrators does not say to others that it exists.
        abort_if($page === null || ($page['audience'] === 'admins' && ! $user?->root_admin), 404);

        $may = Pages::may($page, $user);
        $texts = $may ? (array) json_decode((string) DB::table('pagesx_versions')->where('page_id', $page['id'])->where('number', $page['version'])->value('texts'), true) : [];
        $text = $may ? (array) Pages::pick($texts, $language, $page['main']) : [];
        // The language the words really are in: the direction of the article follows it.
        $written = $may ? (isset($texts[$language]) ? $language : (isset($texts[$page['main']]) ? $page['main'] : (string) array_key_first($texts))) : $language;
        $footer = array_values(array_filter(Pages::live(), fn (array $one): bool => $one['footer'] && Pages::may($one, $user)));

        $answer = response()->view('ext-pages::page', [
            'language' => $language,
            'written' => $written,
            'title' => $may ? (string) ($text['title'] ?? '') : Words::say('page.closed_title', $language),
            'html' => $may ? Clean::html((string) ($text['body'] ?? ''), [url('/'), config()->string('app.url', '')]) : null,
            'about' => $may ? Clean::words((string) ($text['body'] ?? '')) : '',
            'date' => $may && $page['dated'] ? CarbonImmutable::parse($page['at'], config()->string('app.timezone', 'UTC'))->setTimezone(config()->string('app.timezone', 'UTC'))->locale($written === 'zh-Hans' ? 'zh_CN' : $written)->isoFormat('LL') : null,
            'noindex' => ! $may || $page['noindex'] || $page['audience'] !== 'all',
            'languages' => $may ? array_intersect(Words::LANGUAGES, array_keys($texts)) : [],
            'slug' => $slug,
            'signed' => $user !== null,
            'footer' => array_map(fn (array $one): array => Pages::card($one, $language) + ['here' => $one['slug'] === $slug], $footer),
            'style' => (string) file_get_contents(dirname(__DIR__).'/resources/page.css'),
        ], $may ? 200 : 403);

        // No script at all, no frame, no form, nothing from another house. The stylesheets are the panel's own, so the page looks like the rest.
        return $answer->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Cache-Control' => 'private, no-cache',
        ] + ($may && ! $page['noindex'] && $page['audience'] === 'all' ? [] : ['X-Robots-Tag' => 'noindex']));
    }
}
