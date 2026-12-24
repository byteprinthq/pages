<?php

declare(strict_types=1);

namespace Pages;

/**
 * From what is written to what is shown. Nothing that is written ever becomes part of the page as it stands: every letter is escaped, and the only
 * tags are the ones this class writes itself: h2 h3 h4 p br strong em a ul ol li blockquote hr table thead tbody tr th td img. There is no way to
 * write a script, a style, a frame, a form or an attribute of one's own.
 *
 * Understood: "## Heading" (two to four #), "- item", "1. item", "> quote", "---", "| cell | cell |" with a "|---|---|" line below the first row,
 * **bold**, *italic*, [words](address), ![words](picture). A line that begins with "%" is a note for the writer and is never shown.
 */
final class Clean
{
    private const string INLINE = '~!\[(?<alt>[^\[\]\n]{0,200})\]\((?<src>[^()\s]{1,500})\)'
        .'|\[(?<words>[^\[\]\n]{1,300})\]\((?<href>[^()\s]{1,500})\)'
        .'|\*\*(?=[^\s*])(?<bold>(?:[^*\n]|\*(?!\*)){1,1000}?)(?<=[^\s*])\*\*'
        .'|\*(?=[^\s*])(?<italic>[^*\n]{1,1000}?)(?<=[^\s*])\*~u';

    /** @param list<string> $own the addresses of this panel, such as https://panel.example.com */
    public static function html(string $text, array $own = []): string
    {
        $out = '';
        foreach (self::blocks($text) as [$kind, $lines]) {
            $out .= match ($kind) {
                'h2', 'h3', 'h4' => "<$kind>".self::inline($lines[0], $own)."</$kind>",
                'ul', 'ol' => "<$kind>".implode('', array_map(fn (string $line): string => '<li>'.self::inline($line, $own).'</li>', $lines))."</$kind>",
                'quote' => '<blockquote><p>'.self::lines($lines, $own).'</p></blockquote>',
                'table' => self::table($lines, $own),
                'hr' => '<hr>',
                default => '<p>'.self::lines($lines, $own).'</p>',
            };
        }

        return $out;
    }

    /** The words without any sign of how they are written: for the description of a page. */
    public static function words(string $text, int $length = 160): string
    {
        $said = [];
        foreach (self::blocks($text) as [$kind, $lines]) {
            if (in_array($kind, ['p', 'ul', 'ol', 'quote'], true)) {
                $said[] = implode(' ', $lines);
            }
        }
        $plain = (string) preg_replace(['~!\[[^\]]*\]\([^)]*\)~u', '~\[([^\]]*)\]\([^)]*\)~u', '~\*+~u'], ['', '$1', ''], implode(' ', $said));

        return mb_strimwidth(trim($plain), 0, $length, '…', 'UTF-8');
    }

    /** True when there is more than headings, lines and notes: an outline nobody filled in is not a page. */
    public static function says(string $text): bool
    {
        return array_any(self::blocks($text), fn (array $block): bool => ! in_array($block[0], ['h2', 'h3', 'h4', 'hr'], true));
    }

    /** An address a link may lead to: the web, an e-mail address, a place on this panel or on this page. */
    public static function link(string $url): ?string
    {
        if (preg_match('~[\s\p{C}\\\\<>"\'`]~u', $url) !== 0) {
            return null;
        }

        return preg_match('~^(?:https?://[^/?#]+(?:[/?#].*)?|mailto:[^@?#]+@[^@]+|/(?!/).*|#[\p{L}\p{N}_-]*)$~iu', $url) === 1 ? $url : null;
    }

    /**
     * A picture that lies on this panel, as a path. Never one from elsewhere: it would tell a stranger who reads the page.
     *
     * @param  list<string>  $own
     */
    public static function picture(string $url, array $own = []): ?string
    {
        foreach ($own as $origin) {
            $origin = rtrim($origin, '/');
            if ($origin !== '' && str_starts_with(strtolower($url), strtolower($origin).'/')) {
                $url = substr($url, strlen($origin));
                break;
            }
        }
        if (preg_match('~^/(?!/)[A-Za-z0-9/_.\-]+\.(?:png|jpe?g|gif|webp|svg|avif)(?:\?[A-Za-z0-9=&_.\-]*)?$~iD', $url) !== 1 || str_contains($url, '..')) {
            return null;
        }

        return $url;
    }

    /** @return list<array{string, list<string>}> */
    private static function blocks(string $text): array
    {
        $blocks = [];
        $open = false;
        foreach (explode("\n", str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text)) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '%')) {
                continue;
            }
            if ($line === '') {
                $open = false;

                continue;
            }
            [$kind, $rest] = match (true) {
                preg_match('~^(#{2,4})\s+(.+)$~u', $line, $m) === 1 => ['h'.strlen($m[1]), $m[2]],
                preg_match('~^-{3,}$~', $line) === 1 => ['hr', ''],
                preg_match('~^-\s+(.+)$~u', $line, $m) === 1 => ['ul', $m[1]],
                preg_match('~^\d{1,4}[.)]\s+(.+)$~u', $line, $m) === 1 => ['ol', $m[1]],
                preg_match('~^>\s?(.*)$~u', $line, $m) === 1 => ['quote', $m[1]],
                str_starts_with($line, '|') => ['table', $line],
                default => ['p', $line],
            };
            $last = array_key_last($blocks);
            if ($open && in_array($kind, ['ul', 'ol', 'quote', 'table', 'p'], true) && $blocks[$last][0] === $kind) {
                $blocks[$last][1][] = $rest;
            } else {
                $blocks[] = [$kind, [$rest]];
            }
            $open = true;
        }

        return $blocks;
    }

    /** @param list<string> $lines */
    private static function table(array $lines, array $own): string
    {
        $rows = array_map(fn (string $line): array => array_map(trim(...), explode('|', trim($line, " \t|"))), $lines);
        $head = isset($lines[1]) && preg_match('~^\|[\s:|-]+$~', $lines[1]) === 1 ? array_shift($rows) : null;
        if ($head !== null) {
            array_shift($rows);
        }
        $row = fn (array $cells, string $tag): string => '<tr>'.implode('', array_map(fn (string $cell): string => "<$tag>".self::inline($cell, $own)."</$tag>", array_slice($cells, 0, 12))).'</tr>';

        return '<div class="pagesx-table"><table>'.($head !== null ? '<thead>'.$row($head, 'th').'</thead>' : '')
            .'<tbody>'.implode('', array_map(fn (array $cells): string => $row($cells, 'td'), $rows)).'</tbody></table></div>';
    }

    /** @param list<string> $lines */
    private static function lines(array $lines, array $own): string
    {
        return implode('<br>', array_map(fn (string $line): string => self::inline($line, $own), $lines));
    }

    private static function inline(string $line, array $own, int $depth = 0): string
    {
        // Not readable as UTF-8, or too much for one pattern: then it is shown as letters and nothing else.
        if ($depth > 3 || preg_match_all(self::INLINE, $line, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false) {
            return self::escape($line);
        }
        $html = '';
        $at = 0;
        foreach ($all as $one) {
            [$whole, $from] = $one[0];
            $html .= self::escape(substr($line, $at, $from - $at));
            $at = $from + strlen($whole);
            if (($src = $one['src'][0] ?? null) !== null) {
                $picture = self::picture($src, $own);
                $html .= $picture === null ? self::escape($whole) : '<img src="'.self::escape($picture).'" alt="'.self::escape((string) $one['alt'][0]).'" loading="lazy">';
            } elseif (($href = $one['href'][0] ?? null) !== null) {
                $link = self::link($href);
                $html .= $link === null ? self::escape($whole) : '<a href="'.self::escape($link).'"'.(preg_match('~^https?:~i', $link) === 1 ? ' rel="noopener noreferrer nofollow"' : '').'>'
                    .self::escape((string) $one['words'][0]).'</a>';
            } elseif (($bold = $one['bold'][0] ?? null) !== null) {
                $html .= '<strong>'.self::inline($bold, $own, $depth + 1).'</strong>';
            } else {
                $html .= '<em>'.self::inline((string) $one['italic'][0], $own, $depth + 1).'</em>';
            }
        }

        return $html.self::escape(substr($line, $at));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
