<?php

declare(strict_types=1);

namespace Pages;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;

/** Short links. The owner makes them; /go/name leads where the owner wrote, and never where the address that was asked says. */
final class LinksController
{
    private const int MOST = 100;

    public function store(Request $request): JsonResponse
    {
        $given = $this->given($request);
        abort_if(DB::table('pagesx_links')->count() >= self::MOST, 422, Words::say('link.full', $request->user()->language));
        $id = DB::table('pagesx_links')->insertGetId($given + ['created_at' => now(), 'updated_at' => now()]);
        $this->log('link-create', $given['name']);

        return new JsonResponse(self::one($id), 201);
    }

    public function update(Request $request, int $link): JsonResponse
    {
        abort_if(self::one($link) === null, 404);
        $given = $this->given($request, $link);
        DB::table('pagesx_links')->where('id', $link)->update($given + ['updated_at' => now()]);
        $this->log('link-change', $given['name']);

        return new JsonResponse(self::one($link));
    }

    public function destroy(int $link): Response
    {
        $row = self::one($link);
        abort_if($row === null, 404);
        DB::table('pagesx_links')->where('id', $link)->delete();
        $this->log('link-delete', $row['name']);

        return response()->noContent();
    }

    /** What the public address does. The name is all that is read from it. */
    public function go(Request $request, string $name): RedirectResponse
    {
        $link = DB::table('pagesx_links')->where('name', $name)->where('live', true)->first(['id', 'target']);
        abort_if($link === null || ! self::fits($link->target), 404);
        if ($request->isMethod('GET')) {
            DB::table('pagesx_links')->where('id', $link->id)->increment('presses');
        }

        return new RedirectResponse($link->target, 302, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'strict-origin-when-cross-origin']);
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return DB::table('pagesx_links')->orderBy('name')->get()->map(self::shown(...))->all();
    }

    /** A whole https address without a name or password in it, and without signs that could end a header. */
    public static function fits(string $target): bool
    {
        if (strlen($target) > 1000 || preg_match('/[\x00-\x20\x7f"<>\\\\]/', $target) === 1) {
            return false;
        }
        $parts = parse_url($target);

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    /** @return array{name: string, target: string, live: bool} */
    private function given(Request $request, ?int $except = null): array
    {
        $language = $request->user()->language;
        $given = $request->validate([
            'name' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D', Rule::unique('pagesx_links', 'name')->ignore($except)],
            'target' => ['required', 'string', 'max:1000', function (string $field, mixed $value, Closure $fail) use ($language): void {
                if (! is_string($value) || ! self::fits($value)) {
                    $fail(Words::say('link.target', $language));
                }
            }],
            'live' => ['required', 'boolean'],
        ]);

        return ['name' => $given['name'], 'target' => $given['target'], 'live' => (bool) $given['live']];
    }

    /** @return array<string, mixed>|null */
    private static function one(int $id): ?array
    {
        $row = DB::table('pagesx_links')->where('id', $id)->first();

        return $row === null ? null : self::shown($row);
    }

    /** @return array<string, mixed> */
    private static function shown(object $row): array
    {
        return ['id' => (int) $row->id, 'name' => $row->name, 'target' => $row->target, 'live' => (bool) $row->live, 'presses' => (int) $row->presses, 'url' => url("/go/$row->name")];
    }

    private function log(string $what, string $name): void
    {
        Activity::event("admin:pages.$what")->withRequestMetadata()->property('address', $name)->log();
    }
}
