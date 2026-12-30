@php
    $title = \App\Support\PortfolioEmbed::svgLines($project['title'], 32);
    $lines = \App\Support\PortfolioEmbed::svgLines($project['description'], 51);
    $meta = \App\Support\PortfolioEmbed::svgLines($project['technology'], 62);
    $textY = 324 + 30 * count($title);
    $metaY = $textY + 23 * count($lines) + 10;
    $height = $metaY + 20 * count($meta) + 14;
@endphp
@php([$surface, $ink, $muted, $border] = \App\Support\PortfolioEmbed::palette($theme))
<svg xmlns="http://www.w3.org/2000/svg" xml:lang="{{ $lang }}" width="640" height="{{ $height }}" viewBox="0 0 640 {{ $height }}" role="img">
    <title>{{ $project['title'] }}</title>
    <desc>{{ $project['description'] }}</desc>
    <style>@include('embeds.motion')</style>
    <rect x=".5" y=".5" width="639" height="{{ $height - 1 }}" rx="14" fill="{{ $surface }}" stroke="{{ $border }}"/>
    <defs><clipPath id="card"><rect width="640" height="{{ $height }}" rx="14"/></clipPath></defs>
    <g clip-path="url(#card)">@include('embeds.demo')</g>
    <rect x="24" y="290" width="38" height="4" rx="2" fill="{{ $project['accent'] }}"/>
    <g font-family="monospace">
        @foreach($title as $line)
            <text x="24" y="{{ 324 + $loop->index * 30 }}" fill="{{ $ink }}" font-size="26" font-weight="bold">{{ $line }}</text>
        @endforeach
        @foreach($lines as $line)
            <text x="24" y="{{ $textY + $loop->index * 23 }}" fill="{{ $muted }}" font-size="18">{{ $line }}</text>
        @endforeach
        @foreach($meta as $line)
            <text x="24" y="{{ $metaY + $loop->index * 20 }}" fill="{{ $muted }}" font-size="15">{{ $line }}</text>
        @endforeach
    </g>
</svg>
