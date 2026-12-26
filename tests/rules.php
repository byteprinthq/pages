<?php
// Asks the routes as an administrator, a person and nobody, with right and wrong input, on a test panel. It makes two people and pages of its own
// and removes them; nobody else is ever asked to agree (the gate is only tried with a page that nobody is left to see at the end).
// As the web server's user, or compiled views end up owned by root and the panel cannot renew them:
// docker cp . <panel>:/tmp/pages-tests && docker exec -u nginx <panel> php /tmp/pages-tests/tests/rules.php
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pages\Pages;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$app->bind(\Illuminate\Routing\Middleware\ThrottleRequests::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$app->make(\Illuminate\Contracts\Console\Kernel::class)->all();

$tag = bin2hex(random_bytes(3));
$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want, 320).', got '.substr((string) json_encode($got, 320), 0, 300)."\n"; }
};
$ask = function (?User $user, string $method, string $path, array $body = [], array $headers = []) use ($app, $kernel): array {
    $r = Request::create($path, $method, server: $headers + ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en'], content: json_encode($body));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    if ($user) $app['auth']->guard('web')->setUser($user);
    $a = $kernel->handle($r);
    $content = $a instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? (function () use ($a) { ob_start(); $a->sendContent(); return ob_get_clean(); })() : (string) $a->getContent();

    return [$a->getStatusCode(), json_decode($content, true), $content, $a];
};
$make = fn (string $name, bool $admin): User => User::query()->forceCreate(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'username' => "$name-$tag", 'email' => "$name-$tag@example.com", 'name_first' => 'Test', 'name_last' => 'Pages', 'password' => bcrypt(bin2hex(random_bytes(12))), 'root_admin' => $admin, 'language' => 'en'])->refresh();
$a = '/api/admin/extensions/pages';
$agree = '/api/client/extensions/pages/agree';
$made = [];
$people = [];
try {
    [$admin, $person] = $people = [$make('pages-admin', true), $make('pages-person', false)];
    foreach ([['GET', "$a/pages"], ['POST', "$a/pages"], ['GET', "$a/agreements.csv"], ['POST', "$a/preview"]] as [$method, $path]) {
        $see("nobody $method $path", 401, $ask(null, $method, $path)[0]);
        $see("person $method $path", 403, $ask($person, $method, $path)[0]);
    }
    foreach (['A B', '../x', 'x_y', '-x', 'links.json', str_repeat('a', 65)] as $bad) {
        $see("address $bad", 422, $ask($admin, 'POST', "$a/pages", ['kind' => 'rules', 'title' => 'T', 'slug' => $bad, 'language' => 'en'])[0]);
    }
    $new = $ask($admin, 'POST', "$a/pages", ['kind' => 'terms', 'title' => 'Test terms', 'slug' => "test-$tag", 'language' => 'en']);
    $see('make', 201, $new[0]);
    $made[] = $id = $new[1]['id'];
    $see('address taken', 422, $ask($admin, 'POST', "$a/pages", ['kind' => 'terms', 'title' => 'T', 'slug' => "test-$tag", 'language' => 'en'])[0]);
    $page = $ask($admin, 'GET', "$a/pages/$id")[1];
    $see('outline there', true, str_contains($page['texts']['en']['body'], '## ') && str_contains($page['texts']['en']['body'], 'not legal advice'));
    $see('draft is not to be found', 404, $ask(null, 'GET', "/pages/test-$tag")[0]);
    $see('an outline cannot be published', 422, $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false])[0]);

    $body = fn (array $more = [], string $text = "## One\nHello <script>alert(1)</script>"): array => $more + ['kind' => 'terms', 'slug' => "test-$tag", 'main' => 'en', 'texts' => ['en' => ['title' => 'Test <b>terms', 'body' => $text], 'ar' => ['title' => 'شروط', 'body' => 'مرحبا']],
        'audience' => 'all', 'footer' => true, 'menu' => false, 'signin' => true, 'noindex' => false, 'dated' => true, 'must' => false];
    $see('save', 200, $ask($admin, 'PUT', "$a/pages/$id", $body())[0]);
    $see('a language that is none', 422, $ask($admin, 'PUT', "$a/pages/$id", ['texts' => ['xx' => ['title' => 'a', 'body' => 'b']]] + $body())[0]);
    $see('main language missing', 422, $ask($admin, 'PUT', "$a/pages/$id", $body(['main' => 'de']))[0]);
    $see('too long', 422, $ask($admin, 'PUT', "$a/pages/$id", $body([], str_repeat('a', 60001)))[0]);
    // Two people at the same page: the second is told, and nothing of the first is written over.
    $opened = $ask($admin, 'GET', "$a/pages/$id")[1]['revision'] ?? '';
    $see('the first of two saves', 200, $ask($admin, 'PUT', "$a/pages/$id", $body(['revision' => $opened], 'Written by the first'))[0]);
    $see('the second is told', 409, $ask($admin, 'PUT', "$a/pages/$id", $body(['revision' => $opened], 'Written by the second'))[0]);
    $see('and cannot publish blind', 409, $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false, 'revision' => $opened])[0]);
    $see('the first stays', 'Written by the first', $ask($admin, 'GET', "$a/pages/$id")[1]['texts']['en']['body']);
    $see('a number too large is no page', 404, $ask($admin, 'GET', "$a/pages/99999999999999999999")[0]);
    $see('nor a version', 404, $ask($admin, 'GET', "$a/pages/$id/versions/99999999999999999999")[0]);
    $ask($admin, 'PUT', "$a/pages/$id", $body());
    $see('publish', 200, $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false])[0]);

    $seen = $ask(null, 'GET', "/pages/test-$tag");
    $see('nobody reads it', 200, $seen[0]);
    $see('no script comes through', false, str_contains($seen[2], '<script'));
    $see('title escaped', true, str_contains($seen[2], 'Test &lt;b&gt;terms'));
    $see('no script allowed by the headers', true, str_contains((string) $seen[3]->headers->get('Content-Security-Policy'), "default-src 'none'"));
    $see('search engines welcome', false, str_contains($seen[2], 'content="noindex"'));
    $arabic = $ask(null, 'GET', "/pages/test-$tag?lang=ar")[2];
    $see('Arabic from right to left', true, str_contains($arabic, 'dir="rtl"') && str_contains($arabic, 'مرحبا'));
    $see('missing language falls back', true, str_contains($ask(null, 'GET', "/pages/test-$tag?lang=ru")[2], 'Hello'));
    $links = $ask(null, 'GET', '/pages/links.json')[1];
    $see('link for nobody', true, in_array("Test <b>terms", array_column($links['links'], 'title'), true));
    $see('nobody has nothing to agree to', [], $links['agree']);

    // The draft moves on, visitors see the version until it is published.
    $ask($admin, 'PUT', "$a/pages/$id", $body(['noindex' => true], 'Second text'));
    $see('draft not shown', true, str_contains($ask(null, 'GET', "/pages/test-$tag")[2], 'Hello'));
    $see('not for search engines', true, str_contains($ask(null, 'GET', "/pages/test-$tag")[2], 'content="noindex"'));
    $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false]);
    $see('second version shown', true, str_contains($ask(null, 'GET', "/pages/test-$tag")[2], 'Second text'));
    $see('bring back', true, str_contains($ask($admin, 'POST', "$a/pages/$id/versions/1/restore")[1]['texts']['en']['body'], 'Hello'));
    $see('look at a version', false, str_contains($ask($admin, 'GET', "$a/pages/$id/versions/1")[1]['texts']['en']['html'], '<script'));

    $ask($admin, 'PUT', "$a/pages/$id", $body(['audience' => 'users']));
    $see('signed in only: nobody', 403, $ask(null, 'GET', "/pages/test-$tag")[0]);
    $see('signed in only: no text to nobody', false, str_contains($ask(null, 'GET', "/pages/test-$tag")[2], 'Second text'));
    $see('signed in only: person', 200, $ask($person, 'GET', "/pages/test-$tag")[0]);
    $ask($admin, 'PUT', "$a/pages/$id", $body(['audience' => 'admins']));
    $see('administrators only: person', 404, $ask($person, 'GET', "/pages/test-$tag")[0]);
    $see('administrators only: administrator', 200, $ask($admin, 'GET', "/pages/test-$tag")[0]);

    // Agreement. Everybody who is there already is noted as agreed to this page first, so that nobody but our person is asked. The rows go with the page.
    DB::table('pagesx_agreements')->insert(User::query()->where('root_admin', false)->where('id', '!=', $person->id)->pluck('id')->map(fn ($other): array => ['user_id' => $other, 'page_id' => $id, 'slug' => "test-$tag", 'title' => 'test', 'version' => 4000000, 'language' => 'en', 'how' => 'signin', 'agreed_at' => now()])->all());
    $see('require', 200, $ask($admin, 'PUT', "$a/pages/$id", $body(['must' => true, 'audience' => 'all']))[0]);
    $waiting = $ask($person, 'GET', '/pages/links.json')[1]['agree'];
    $see('person is asked', [$id], array_values(array_intersect(array_column($waiting, 'id'), [$id])));
    $see('administrator is not asked', [], $ask($admin, 'GET', '/pages/links.json')[1]['agree']);
    $see('other extensions see it', false, Pages::hasAgreed($person, 'terms'));
    // A panel that asks for a second factor: that comes first, or nobody could do either.
    config(['pterodactyl.auth.2fa_required' => 2]);
    $see('second factor first: not asked yet', [], $ask($person, 'GET', '/pages/links.json')[1]['agree']);
    $see('second factor first: it can be set up', true, $ask($person, 'POST', '/api/client/account/two-factor', ['code' => '000000', 'password' => 'x'])[1]['errors'][0]['code'] !== 'PagesAgreementRequired');
    config(['pterodactyl.auth.2fa_required' => 0]);
    $see('closed: a change', 403, $ask($person, 'PUT', '/api/client/account/email', ['email' => "x-$tag@example.com", 'password' => 'x'])[0]);
    $see('open: the list', 200, $ask($person, 'GET', '/api/client')[0]);
    $see('open: the account', 200, $ask($person, 'GET', '/api/client/account')[0]);
    $see('administrator not held', 200, $ask($admin, 'GET', "$a/pages")[0]);
    $see('a version that is none', 204, $ask($person, 'POST', $agree, ['pages' => [['id' => $id, 'version' => 99]]])[0]);
    $see('still asked', false, Pages::hasAgreed($person, 'terms'));
    $ask($person, 'POST', $agree, ['pages' => $waiting = array_values(array_filter($waiting, fn ($one) => $one['id'] === $id))]);
    $see('agreed', true, Pages::hasAgreed($person, 'terms'));
    $see('kept once', 1, DB::table('pagesx_agreements')->where('user_id', $person->id)->count());
    // A key for programs is no session: it goes on.
    $key = $person->createToken('pages test', null);
    $see('a key is not held', true, $ask(null, 'GET', '/api/client', [], ['HTTP_AUTHORIZATION' => "Bearer {$key->accessToken->identifier}{$key->plainTextToken}"])[0] === 200 && $ask(null, 'PUT', '/api/client/account/email', ['email' => 'x', 'password' => 'x'], ['HTTP_AUTHORIZATION' => "Bearer {$key->accessToken->identifier}{$key->plainTextToken}"])[0] !== 403);
    $ask($admin, 'PUT', "$a/pages/$id", $body(['must' => true], 'Third text'));
    $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false]);
    $see('new version without asking', true, Pages::hasAgreed($person, 'terms'));
    $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => true]);
    $see('asked again', false, Pages::hasAgreed($person, 'terms'));
    $see('the old version no longer counts', 0, Pages::agree($person, $waiting));
    Pages::agree($person, [['id' => $id, 'version' => Pages::required('en')[array_search($id, array_column(Pages::required('en'), 'id'))]['version']]], 'signup');
    $see('agreed at sign-up', true, Pages::hasAgreed($person, 'terms'));
    $csv = $ask($admin, 'GET', "$a/agreements.csv?entry=$id");
    $see('export', 200, $csv[0]);
    $see('export names them', true, str_contains($csv[2], "pages-person-$tag") && str_contains($csv[2], 'signup'));
    $see('list of agreements', 2, DB::table('pagesx_agreements')->where('user_id', $person->id)->count());
    $see('a formula is only text', "'=1+1", \Pages\AdminController::cell('=1+1'));
    app(\Pterodactyl\Actions\Users\DeleteUser::class)->delete($person);
    $people = [$admin];
    $see('gone with the account', 0, DB::table('pagesx_agreements')->where('page_id', $id)->where('version', '<', 4000000)->count());

    $ask($admin, 'PUT', "$a/pages/$id", $body(['must' => false]));
    DB::table('pagesx_agreements')->where('page_id', $id)->delete();
    DB::table('pagesx_agreements')->insert(['user_id' => $admin->id, 'page_id' => null, 'slug' => "gone-$tag", 'title' => 'gone', 'version' => 1, 'language' => 'en', 'how' => 'signin', 'agreed_at' => now()]);
    $see('agreements of removed pages can still be had', true, $ask($admin, 'GET', "$a/pages")[1]['agreements'] ?? false);
    // Somebody reads the list, and it is changed between his question to the database and his writing it down: nobody may get the old one after that.
    $there = fn (): bool => in_array($id, array_column(Pages::live(), 'id'), true);
    Pages::changed();
    $between = 0;
    DB::listen(function ($query) use (&$between, $ask, $admin, $a, $id): void {
        if ($between === 0 && str_contains($query->sql, 'inner join `pagesx_versions`')) {
            $between = $ask($admin, 'POST', "$a/pages/$id/withdraw")[0];
        }
    });
    $see('the reader still has the old list', true, $there());
    $see('withdrawn meanwhile', 200, $between);
    $see('the next one has the new list', false, $there());
    $ask($admin, 'POST', "$a/pages/$id/publish", ['ask' => false]);
    $see('and it is back at once', true, $there());
    $see('withdraw', 200, $ask($admin, 'POST', "$a/pages/$id/withdraw")[0]);
    $see('withdrawn is gone', 404, $ask(null, 'GET', "/pages/test-$tag")[0]);
    // Short links.
    $go = fn (string $name, string $query = '', string $method = 'GET'): array => $ask(null, $method, "/go/$name$query", [], ['HTTP_ACCEPT' => 'text/html']);
    $link = ['name' => "t-$tag", 'target' => 'https://example.com/a?b=c#d', 'live' => true];
    foreach ([['target' => 'http://example.com'], ['target' => 'javascript:alert(1)'], ['target' => '//example.com'], ['target' => 'https://a:b@example.com'], ['target' => "https://example.com/\r\nX: y"], ['target' => 'https://'], ['name' => 'Bad Name'], ['name' => '../x'], ['name' => '-x']] as $n => $wrongly) {
        $see("a wrong link $n", 422, $ask($admin, 'POST', "$a/links", $wrongly + $link)[0]);
    }
    $see('nobody makes none', 401, $ask(null, 'POST', "$a/links", $link)[0]);
    $see('a person neither', 403, $ask($person, 'POST', "$a/links", $link)[0]);
    [$status, $made_link] = $ask($admin, 'POST', "$a/links", $link);
    $see('a link', 201, $status);
    $see('the name once', 422, $ask($admin, 'POST', "$a/links", $link)[0]);
    $see('it is in the list', true, in_array("t-$tag", array_column($ask($admin, 'GET', "$a/pages")[1]['links'], 'name'), true));
    [$status, , , $answer] = $go("t-$tag", '?to=https://evil.example&url=https://evil.example');
    $see('leads where it was saved, whatever is asked', [302, $link['target']], [$status, $answer->headers->get('Location')]);
    $see('no cookie, and nobody keeps the answer', [[], true], [$answer->headers->getCookies(), str_contains((string) $answer->headers->get('Cache-Control'), 'no-store')]);
    $go("t-$tag");
    $go("t-$tag", '', 'HEAD');
    $see('two presses, a look at the head is none', 2, (int) DB::table('pagesx_links')->where('id', $made_link['id'])->value('presses'));
    $see('switched off', 200, $ask($admin, 'PUT', "$a/links/{$made_link['id']}", ['live' => false] + $link)[0]);
    $see('leads nowhere then', 404, $go("t-$tag")[0]);
    $see('a name there is none', 404, $go("none-$tag")[0]);
    $see('pages are not under go', 404, $go("test-$tag")[0]);
    $see('delete it', 204, $ask($admin, 'DELETE', "$a/links/{$made_link['id']}")[0]);
    $see('gone', 404, $ask($admin, 'DELETE', "$a/links/{$made_link['id']}")[0]);
    $see('order', 204, $ask($admin, 'PUT', "$a/order", ['ids' => DB::table('pagesx_pages')->orderBy('position')->pluck('id')->all()])[0]);
    $see('delete', 204, $ask($admin, 'DELETE', "$a/pages/$id")[0]);
    $see('deleted', 404, $ask($admin, 'GET', "$a/pages/$id")[0]);
    $see('its versions too', 0, DB::table('pagesx_versions')->where('page_id', $id)->count());
} finally {
    DB::table('pagesx_links')->where('name', "t-$tag")->delete();
    DB::table('pagesx_agreements')->whereIn('page_id', $made)->orWhere('slug', "gone-$tag")->delete();
    DB::table('pagesx_pages')->whereIn('id', $made)->delete();
    Pages::changed();
    foreach ($people as $one) {
        rescue(fn () => app(\Pterodactyl\Actions\Users\DeleteUser::class)->delete($one->refresh()));
    }
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
