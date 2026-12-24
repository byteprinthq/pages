<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ \Pages\Words::rtl($language) ? 'rtl' : 'ltr' }}" @isset($theme) @foreach ($theme->htmlAttributes() as $attribute => $value){{ $attribute }}="{{ $value }}" @endforeach @endisset>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ config('app.name') }}</title>
    @if ($about !== '')<meta name="description" content="{{ $about }}">@endif
    @if ($noindex)<meta name="robots" content="noindex">@else<link rel="canonical" href="{{ \Pages\Pages::address($slug) }}">@endif
    <link rel="icon" href="{{ $siteConfiguration['logo'] ?? '/favicons/favicon.svg' }}">
    @isset($theme)
        <style>{!! $theme->style() !!}</style>
    @endisset
    @isset($asset)
        {!! $asset->css($asset::STYLESHEET_ENTRY) !!}
        {!! $asset->cssImports('resources/scripts/index.tsx') !!}
    @endisset
    @if (isset($theme) && $theme->stylesheet !== null)
        <link rel="stylesheet" href="{{ $theme->stylesheet }}">
    @endif
    <style>{!! $style !!}</style>
</head>
<body>
    <header class="pagesx-wrap pagesx-top">
        <a class="pagesx-name" href="/">{{ config('app.name') }}</a>
        <a href="{{ $signed ? '/' : '/auth/login' }}">{{ \Pages\Words::say($signed ? 'page.back' : 'page.sign_in', $language) }}</a>
    </header>
    <main class="pagesx-wrap">
        <article lang="{{ $written }}" dir="{{ \Pages\Words::rtl($written) ? 'rtl' : 'ltr' }}">
            <h1>{{ $title }}</h1>
            @if ($date)<p class="pagesx-date">{{ \Pages\Words::say('page.date', $written, ['date' => $date]) }}</p>@endif
            @if ($html === null)
                <p class="pagesx-body"><a href="/auth/login">{{ \Pages\Words::say('page.sign_in', $language) }}</a></p>
            @else
                <div class="pagesx-body">{!! $html !!}</div>
            @endif
        </article>
        @if (count($languages) > 1)
            <nav class="pagesx-foot" aria-label="{{ \Pages\Words::say('page.languages', $language) }}">
                @foreach ($languages as $one)
                    <a href="?lang={{ $one }}" lang="{{ $one }}" @if ($one === $written) aria-current="true" @endif>{{ ['en' => 'English', 'ar' => 'العربية', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский', 'zh-Hans' => '中文'][$one] }}</a>
                @endforeach
            </nav>
        @endif
    </main>
    @if ($footer !== [])
        <footer>
            <nav class="pagesx-wrap pagesx-foot" aria-label="{{ \Pages\Words::say('page.links', $language) }}">
                @foreach ($footer as $one)
                    <a href="{{ $one['url'] }}" @if ($one['here']) aria-current="page" @endif>{{ $one['title'] }}</a>
                @endforeach
            </nav>
        </footer>
    @endif
</body>
</html>
