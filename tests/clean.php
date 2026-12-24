<?php
// Attacks on what turns written text into a page. Needs nothing but PHP 8.4: php tests/clean.php
use Pages\Clean;

require __DIR__.'/../php/Clean.php';

$asked = $wrong = 0;
$see = function (string $name, bool $good, string $got = '') use (&$asked, &$wrong): void {
    $asked++;
    if (! $good) { $wrong++; echo "WRONG $name: $got\n"; }
};
// Whatever goes in, only our tags come out, with only our attributes, and no address that runs or calls elsewhere.
$safe = function (string $html): bool {
    preg_match_all('~<[^>]*>~', $html, $tags);
    foreach ($tags[0] as $tag) {
        if (preg_match('~^</?(?:h2|h3|h4|p|br|strong|em|ul|ol|li|blockquote|hr|thead|tbody|tr|th|td|table)>$|^<div class="pagesx-table">$|^</div>$|^</a>$~', $tag)) continue;
        if (preg_match('~^<a href="(?:https?://|mailto:|/(?!/)|#)[^"<>]*"(?: rel="noopener noreferrer nofollow")?>$~i', $tag)) continue;
        if (preg_match('~^<img src="/(?!/)[A-Za-z0-9/_.?=&;\-]+" alt="[^"<>]*" loading="lazy">$~', $tag)) continue;
        return false;
    }
    return preg_match('~<(?![a-z/])~i', $html) === 0;
};

$attacks = [
    '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<iframe src="https://evil.example"></iframe>', '<a href="javascript:alert(1)">x</a>', '<svg/onload=alert(1)>',
    '<style>body{display:none}</style>', '<form action=/auth/logout><button>', '<meta http-equiv=refresh content=0>', '<base href=//evil.example>', '<!--', ']]>', '&lt;script&gt;',
    '[x](javascript:alert(1))', '[x](JaVaScRiPt:alert`1`)', "[x](java\tscript:alert(1))", '[x](data:text/html;base64,PHNjcmlwdD4=)', '[x](vbscript:msgbox)', '[x](//evil.example/a)',
    '[x](/\\evil.example)', '[x](\\\\evil.example)', '[x](https://a.example/"onmouseover="alert(1))', "[x](https://a.example/'><script>)", '[x](&#106;avascript:alert(1))', '[x]( javascript:alert(1))',
    '![x](https://evil.example/pixel.png)', '![x](//evil.example/pixel.png)', '![x](javascript:alert(1))', '![x](data:image/svg+xml,<svg onload=alert(1)>)', '![x](/a.png" onerror="alert(1))',
    '![" onerror="alert(1)](/a.png)', '![x](/auth/logout)', '![x](/%2e%2e/secret.png)', '![x](/a/../../b.png)', '![x](/\\evil.example/a.png)', '![x](http://panel.example.com.evil.example/a.png)',
    '![x](http://panel.example.com@evil.example/a.png)', '**<b onclick=x>**', '*<i>*', '## <script>', '- <script>', '1. <script>', '> <script>', '| <script> |', "| a |\n|---|\n| <img onerror=1> |",
    '[<script>](https://a.example)', '[**x**](javascript:alert(1))', "a\0<script>", "\xff<script>", str_repeat('**a', 20000), str_repeat('[', 20000).'](', str_repeat('*[x](/a) ', 3000),
];
foreach ($attacks as $n => $attack) {
    $start = microtime(true);
    $html = Clean::html($attack, ['http://panel.example.com']);
    $see("attack $n is harmless", $safe($html), substr($html, 0, 200));
    $see("attack $n is quick", microtime(true) - $start < 2, (string) (microtime(true) - $start));
}
foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.example', '/\\evil.example', "https://a.example/\n", 'ftp://a.example', 'file:///etc/passwd', 'relative/path'] as $url) {
    $see('no link '.json_encode($url), Clean::link($url) === null);
}
foreach (['https://zrzur.com/a?b=1', 'http://example.com', 'mailto:a@example.com', '/account', '#top'] as $url) {
    $see("link $url", Clean::link($url) === $url);
}
$see('own picture as path', Clean::picture('http://panel.example.com/extension-files/a/b.png', ['http://panel.example.com']) === '/extension-files/a/b.png');
$see('foreign picture', Clean::picture('http://other.example.com/b.png', ['http://panel.example.com']) === null);

$html = Clean::html("## A\n\nOne **two** *three*\nfour\n\n- x\n- y\n\n1. z\n\n> q\n\n---\n\n| h | i |\n|---|---|\n| 1 | 2 |\n\n% secret\n[w](https://example.com) ![p](/a.png)");
foreach (['<h2>A</h2>', '<p>One <strong>two</strong> <em>three</em><br>four</p>', '<ul><li>x</li><li>y</li></ul>', '<ol><li>z</li></ol>', '<blockquote><p>q</p></blockquote>', '<hr>', '<thead><tr><th>h</th><th>i</th></tr></thead>', '<tbody><tr><td>1</td><td>2</td></tr></tbody>', '<a href="https://example.com" rel="noopener noreferrer nofollow">w</a>', '<img src="/a.png" alt="p" loading="lazy">'] as $part) {
    $see("writes $part", str_contains($html, $part), $html);
}
$see('notes are never shown', ! str_contains($html, 'secret'));
$see('an outline says nothing', ! Clean::says("% note\n## A\n% hint\n\n## B\n---"));
$see('a sentence says something', Clean::says("## A\nHello"));
$see('words for search engines', Clean::words("## T\nSee [the list](/a) **now**") === 'See the list now');
$see("a long table keeps every row", substr_count(Clean::html("| a |\n|---|\n".str_repeat("| r |\n", 300)), "<td>") === 300);

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
