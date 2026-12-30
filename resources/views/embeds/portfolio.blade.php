<!doctype html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }} · Portfolio</title>
    <style>
        :root {
            color-scheme: light dark;
            --page: light-dark(#fbfefa, #07100c);
            --surface: light-dark(#f3f7f2, #101a15);
            --ink: light-dark(#060f03, #f5faf6);
            --muted: light-dark(#474c46, #aab6ae);
            --border: light-dark(#ccd7ce, #27372e);
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.5 system-ui, sans-serif; color: var(--ink); background: var(--page); }
        main { max-width: 1080px; margin: auto; padding: clamp(14px, 4vw, 46px); }
        a { color: inherit; text-underline-offset: .25em; }
        a:focus-visible { outline: 2px solid currentColor; outline-offset: 4px; }
        header { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: clamp(12px, 3vw, 24px); margin-block-end: 30px; }
        header:not(:has(img)) { grid-template-columns: minmax(0, 1fr); }
        header img { width: clamp(54px, 10vw, 86px); aspect-ratio: 1; object-fit: cover; border-radius: 12px; }
        h1, h2, p { margin: 0; overflow-wrap: anywhere; }
        h1 { font-size: clamp(28px, 5vw, 47px); letter-spacing: -.06em; line-height: 1.05; }
        header p { color: var(--muted); max-width: 64ch; margin-block: 9px 12px; }
        .links { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: .82rem; font-weight: 650; }
        .grid { display: grid; gap: 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        article { display: flex; flex-direction: column; min-width: 0; overflow: hidden; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
        article.wide { grid-column: 1 / -1; }
        article.wide .demo svg { max-height: 270px; }
        .demo { display: grid; align-content: center; min-width: 0; background: #101713; }
        .demo svg { display: block; width: 100%; height: auto; }
        .copy { align-self: stretch; min-width: 0; padding: clamp(14px, 3vw, 24px); }
        h2 { font-size: clamp(20px, 3vw, 28px); letter-spacing: -.04em; line-height: 1.12; }
        h2 a { text-decoration: none; }
        h2 a:hover { text-decoration: underline; }
        .arrow { font-size: .72em; }
        .copy p { color: var(--muted); margin-block-start: 9px; }
        .meta { font: .78rem/1.45 ui-monospace, monospace; }
        .mark { width: 27px; height: 3px; margin-block-end: 12px; border-radius: 2px; background: var(--accent); }
        @media (max-width: 620px) {
            .grid { grid-template-columns: minmax(0, 1fr); }
        }
        @include('embeds.motion')
    </style>
</head>
<body>
<main>
    <header>
        @if($portrait)
            <img src="{{ \App\Support\PortfolioEmbed::imageData($portrait) }}" alt="" width="86" height="86">
        @endif
        <div>
            <h1>{{ $name }}</h1>
            <p>{{ $bio }}</p>
            <div class="links">
                <a href="{{ $home }}" target="_blank" rel="noopener noreferrer">Portfolio ↗</a>
                @foreach(array_slice($links, 0, 3) as $link)
                    <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">{{ $link['label'] }} ↗</a>
                @endforeach
            </div>
        </div>
    </header>
    <section class="grid" aria-label="{{ __('Projekte') }}">
        @forelse($projects as $project)
            <article @class(['wide' => $project['wide']])>
                <div class="demo">@include('embeds.demo')</div>
                <div class="copy">
                    <div class="mark" style="--accent:{{ $project['accent'] }}"></div>
                    <h2><a href="{{ $project['url'] }}" target="_blank" rel="noopener noreferrer">{{ $project['title'] }} <span class="arrow" aria-hidden="true">↗</span></a></h2>
                    <p>{{ $project['description'] }}</p>
                    @if($project['technology'] || $project['repository'])
                        <p class="meta">
                            {{ $project['technology'] }}
                            @if($project['repository'])
                                <a href="{{ $project['repository'] }}" target="_blank" rel="noopener noreferrer">GitHub ↗</a>
                            @endif
                        </p>
                    @endif
                </div>
            </article>
        @empty
            <p>{{ __('Derzeit sind keine Projekte für das Embed freigegeben.') }}</p>
        @endforelse
    </section>
</main>
</body>
</html>
