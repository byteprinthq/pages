<?php

declare(strict_types=1);

namespace Pages;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Facades\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminController
{
    private const int KEPT = 50;

    public function index(): JsonResponse
    {
        $counts = DB::table('pagesx_agreements')->whereNotNull('page_id')->groupBy('page_id')->selectRaw('page_id, count(distinct user_id) as people')->pluck('people', 'page_id');
        $versions = DB::table('pagesx_versions as v')->join('pagesx_pages as p', fn ($join) => $join->on('v.page_id', '=', 'p.id')->on('v.number', '=', 'p.version'))->pluck('v.texts', 'p.id');
        $pages = DB::table('pagesx_pages')->orderBy('position')->orderBy('id')->get()->map(function (object $page) use ($counts, $versions): array {
            $texts = (array) json_decode($page->texts, true);

            return $this->row($page) + [
                'titles' => array_map(fn (array $text): string => (string) ($text['title'] ?? ''), $texts),
                'ahead' => isset($versions[$page->id]) && json_decode($versions[$page->id], true) != $texts,
                'agreed' => (int) ($counts[$page->id] ?? 0),
            ];
        });

        return new JsonResponse(['pages' => $pages, 'base' => url('/pages'), 'language' => Words::known(null), 'agreements' => DB::table('pagesx_agreements')->exists(), 'links' => LinksController::all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $given = $request->validate(['kind' => ['required', Rule::in(Pages::KINDS)], 'title' => 'required|string|max:120', 'slug' => $this->address(), 'language' => ['required', Rule::in(Words::LANGUAGES)]]);
        abort_if(DB::table('pagesx_pages')->count() >= 100, 422, Words::say('error.many', Words::from($request)));
        $kind = $given['kind'];
        $id = DB::table('pagesx_pages')->insertGetId([
            'kind' => $kind, 'slug' => $given['slug'], 'main' => $given['language'],
            'texts' => $this->json([$given['language'] => ['title' => $given['title'], 'body' => $this->draft($kind, $given['language'])]]),
            'signin' => in_array($kind, ['imprint', 'privacy', 'terms'], true),
            'position' => min(65000, (int) DB::table('pagesx_pages')->max('position') + 1),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->log('create', $given['slug']);

        return new JsonResponse(['id' => $id], 201);
    }

    public function show(int $entry): JsonResponse
    {
        $page = $this->page($entry);
        $versions = DB::table('pagesx_versions')->where('page_id', $entry)->orderByDesc('number')->get(['number', 'texts', 'asked', 'author', 'created_at']);
        $live = $versions->firstWhere('number', $page->version);
        $texts = (array) json_decode($page->texts, true);

        return new JsonResponse($this->row($page) + [
            'texts' => $texts,
            'ahead' => $live !== null && json_decode($live->texts, true) != $texts,
            'versions' => $versions->map(fn (object $one): array => ['number' => (int) $one->number, 'asked' => (bool) $one->asked, 'author' => $one->author, 'at' => $this->time($one->created_at)])->all(),
            'agreed' => DB::table('pagesx_agreements')->where('page_id', $entry)->distinct()->count('user_id'),
            'url' => Pages::address($page->slug),
            'revision' => $this->revision($page),
        ]);
    }

    public function update(Request $request, int $entry): JsonResponse
    {
        $page = $this->page($entry);
        $given = $request->validate([
            'kind' => ['required', Rule::in(Pages::KINDS)],
            'slug' => $this->address($entry),
            'main' => ['required', Rule::in(Words::LANGUAGES)],
            'texts' => 'required|array:'.implode(',', Words::LANGUAGES),
            'texts.*.title' => 'required|string|max:120',
            'texts.*.body' => 'present|nullable|string|max:60000',
            'audience' => 'required|in:all,users,admins',
            'footer' => 'required|boolean',
            'menu' => 'required|boolean',
            'signin' => 'required|boolean',
            'noindex' => 'required|boolean',
            'dated' => 'required|boolean',
            'must' => 'required|boolean',
        ]);
        $this->same($request, $page);
        if (! isset($given['texts'][$given['main']])) {
            throw ValidationException::withMessages(['main' => Words::say('error.main', Words::from($request))]);
        }
        $given['texts'] = array_map(fn (array $text): array => ['title' => $text['title'], 'body' => (string) $text['body']], $given['texts']);
        $given['must'] = $given['must'] && $given['audience'] !== 'admins';
        // Asking begins with the version that is there now. A page that is not out yet starts asking when it is published.
        $from = $given['must'] ? ($page->must ? $page->agree_from : $page->version) : $page->agree_from;
        DB::table('pagesx_pages')->where('id', $entry)->update(['texts' => $this->json($given['texts']), 'agree_from' => $from, 'updated_at' => now()] + $given);
        Pages::changed();
        $this->log('change', $given['slug']);

        return $this->show($entry);
    }

    public function publish(Request $request, int $entry): JsonResponse
    {
        $asked = (bool) $request->validate(['ask' => 'required|boolean'])['ask'];
        $language = Words::from($request);
        DB::transaction(function () use ($request, $entry, $asked, $language): void {
            $page = DB::table('pagesx_pages')->where('id', $entry)->lockForUpdate()->first() ?? abort(404);
            $this->same($request, $page);
            $texts = (array) json_decode($page->texts, true);
            $empty = array_keys(array_filter($texts, fn (array $text): bool => ! Clean::says((string) ($text['body'] ?? ''))));
            if ($empty !== []) {
                throw ValidationException::withMessages(['texts' => Words::say('error.empty', $language, ['languages' => implode(', ', $empty)])]);
            }
            $last = DB::table('pagesx_versions')->where('page_id', $entry)->orderByDesc('number')->first();
            $number = $last?->number;
            // Nothing new and nobody to ask again: the version that is there goes out once more.
            if ($last === null || $asked || json_decode($last->texts, true) != $texts || $last->main !== $page->main) {
                $number = (int) $number + 1;
                DB::table('pagesx_versions')->insert(['page_id' => $entry, 'number' => $number, 'texts' => $page->texts, 'main' => $page->main,
                    'asked' => $asked && $page->must, 'author' => $request->user()->username, 'created_at' => now()]);
                DB::table('pagesx_versions')->where('page_id', $entry)->where('number', '<=', $number - self::KEPT)->delete();
            }
            $from = $page->must && ($asked || $page->agree_from === null) ? $number : $page->agree_from;
            DB::table('pagesx_pages')->where('id', $entry)->update(['published' => true, 'version' => $number, 'agree_from' => $from, 'updated_at' => now()]);
        });
        Pages::changed();
        $this->log('publish', $this->page($entry)->slug);

        return $this->show($entry);
    }

    public function withdraw(int $entry): JsonResponse
    {
        $page = $this->page($entry);
        DB::table('pagesx_pages')->where('id', $entry)->update(['published' => false, 'updated_at' => now()]);
        Pages::changed();
        $this->log('withdraw', $page->slug);

        return $this->show($entry);
    }

    public function version(int $entry, int $number): JsonResponse
    {
        $version = DB::table('pagesx_versions')->where('page_id', $entry)->where('number', $number)->first() ?? abort(404);

        return new JsonResponse(['texts' => array_map(fn (array $text): array => ['title' => (string) $text['title'], 'html' => $this->html((string) ($text['body'] ?? ''))], (array) json_decode($version->texts, true)), 'main' => $version->main]);
    }

    /** The way back: an earlier version becomes the draft again. Visitors see it once it is published. */
    public function restore(int $entry, int $number): JsonResponse
    {
        $page = $this->page($entry);
        $version = DB::table('pagesx_versions')->where('page_id', $entry)->where('number', $number)->first() ?? abort(404);
        DB::table('pagesx_pages')->where('id', $entry)->update(['texts' => $version->texts, 'main' => $version->main, 'updated_at' => now()]);
        $this->log('restore', $page->slug);

        return $this->show($entry);
    }

    public function destroy(int $entry): Response
    {
        $page = $this->page($entry);
        DB::table('pagesx_pages')->where('id', $entry)->delete();
        Pages::changed();
        $this->log('delete', $page->slug);

        return response()->noContent();
    }

    public function order(Request $request): Response
    {
        $ids = $request->validate(['ids' => 'required|array|max:100', 'ids.*' => 'required|integer|distinct'])['ids'];
        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                DB::table('pagesx_pages')->where('id', $id)->update(['position' => $position]);
            }
        });
        Pages::changed();

        return response()->noContent();
    }

    /** The preview is made by the same code as the page, so it cannot show something else. */
    public function preview(Request $request): JsonResponse
    {
        return new JsonResponse(['html' => $this->html((string) $request->validate(['body' => 'present|nullable|string|max:60000'])['body'])]);
    }

    public function outline(Request $request): JsonResponse
    {
        $given = $request->validate(['kind' => ['required', Rule::in(Pages::KINDS)], 'language' => ['required', Rule::in(Words::LANGUAGES)]]);

        return new JsonResponse(['body' => $this->draft($given['kind'], $given['language'])]);
    }

    public function agreements(int $entry): JsonResponse
    {
        $this->page($entry);
        $found = $this->given($entry)->orderByDesc('a.agreed_at')->orderByDesc('a.id')->paginate(25);

        return new JsonResponse(['rows' => array_map(fn (object $row): array => ['username' => $row->username, 'email' => $row->email, 'version' => (int) $row->version,
            'language' => $row->language, 'how' => $row->how, 'at' => $this->time($row->agreed_at)], $found->items()), 'total' => $found->total(), 'pages' => $found->lastPage()]);
    }

    /** Everything, or one page with ?entry=ID. */
    public function export(Request $request): StreamedResponse
    {
        $only = $request->integer('entry') ?: null;
        $this->log('export', $only === null ? '*' : $this->page($only)->slug);

        return response()->streamDownload(function () use ($only): void {
            $out = fopen('php://output', 'wb');
            // So that a table program reads the letters right.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['username', 'email', 'page', 'title', 'version', 'language', 'how', 'agreed_at'], escape: '');
            foreach ($this->given($only)->orderBy('a.id')->lazy(500) as $row) {
                fputcsv($out, array_map(self::cell(...), [$row->username, $row->email, $row->slug, $row->title, (string) $row->version, $row->language, $row->how, $this->time($row->agreed_at)]), escape: '');
            }
            fclose($out);
        }, 'agreements.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell that begins like a formula is text, also for a table program. */
    public static function cell(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'$value" : $value;
    }

    private function given(?int $entry): \Illuminate\Database\Query\Builder
    {
        return DB::table('pagesx_agreements as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->when($entry !== null, fn ($query) => $query->where('a.page_id', $entry))
            ->select(['a.id', 'a.slug', 'a.title', 'a.version', 'a.language', 'a.how', 'a.agreed_at', 'u.username', 'u.email']);
    }

    /** For the legal kinds an empty outline: headings and notes of what usually stands there. Never a sentence that would be shown as the owner's. */
    private function draft(string $kind, string $language): string
    {
        $parts = (array) trans("ext-pages::outline.$kind", [], $language);
        if (! is_array($parts) || ! isset($parts['note'])) {
            return '';
        }
        $out = '% '.$parts['note']."\n";
        for ($n = 1; isset($parts["h$n"]); $n++) {
            $out .= "\n## {$parts["h$n"]}\n% {$parts["t$n"]}\n";
        }

        return $out;
    }

    private function html(string $body): string
    {
        return Clean::html($body, [url('/'), config()->string('app.url', '')]);
    }

    /** @return list<mixed> */
    private function address(?int $except = null): array
    {
        return ['required', 'string', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D', Rule::unique('pagesx_pages', 'slug')->ignore($except)];
    }

    /** What an editor writes, as one short sign. Two people who opened the same page do not write over each other. */
    private function revision(object $page): string
    {
        $row = $this->row($page);
        unset($row['published'], $row['version'], $row['changed']);

        return md5($page->texts.json_encode($row));
    }

    private function same(Request $request, object $page): void
    {
        $seen = $request->input('revision');
        abort_if(is_string($seen) && $seen !== $this->revision($page), 409, Words::say('error.meanwhile', Words::from($request)));
    }

    private function page(int $entry): object
    {
        return DB::table('pagesx_pages')->where('id', $entry)->first() ?? abort(404);
    }

    private function row(object $page): array
    {
        return ['id' => (int) $page->id, 'kind' => $page->kind, 'slug' => $page->slug, 'main' => $page->main, 'published' => (bool) $page->published,
            'version' => $page->version === null ? null : (int) $page->version, 'audience' => $page->audience, 'footer' => (bool) $page->footer, 'menu' => (bool) $page->menu,
            'signin' => (bool) $page->signin, 'noindex' => (bool) $page->noindex, 'dated' => (bool) $page->dated, 'must' => (bool) $page->must, 'changed' => $this->time($page->updated_at)];
    }

    private function time(string $stored): string
    {
        return \Carbon\CarbonImmutable::parse($stored, config()->string('app.timezone', 'UTC'))->toAtomString();
    }

    private function json(array $texts): string
    {
        return (string) json_encode($texts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function log(string $what, string $slug): void
    {
        Activity::event("admin:pages.$what")->withRequestMetadata()->property('address', $slug)->log();
    }
}
