@php
    $image = \App\Support\PortfolioEmbed::imageData($portrait);
    $x = $image ? 122 : 24;
    $lines = \App\Support\PortfolioEmbed::svgLines($bio, $image ? 45 : 54);
    $height = max(124, 92 + count($lines) * 21);
@endphp
@php([$surface, $ink, $muted, $border] = \App\Support\PortfolioEmbed::palette($theme))
<svg xmlns="http://www.w3.org/2000/svg" xml:lang="{{ $lang }}" width="640" height="{{ $height }}" viewBox="0 0 640 {{ $height }}" role="img">
    <style>@include('embeds.motion')</style>
    <title>{{ $name }}</title>
    <desc>{{ $bio }}</desc>
    <rect x=".5" y=".5" width="639" height="{{ $height - 1 }}" rx="14" fill="{{ $surface }}" stroke="{{ $border }}"/>
    @if($image)
        <defs><clipPath id="portrait"><rect x="24" y="24" width="76" height="76" rx="10"/></clipPath></defs>
        <image x="24" y="24" width="76" height="76" href="{{ $image }}" preserveAspectRatio="xMidYMid slice" clip-path="url(#portrait)"/>
    @endif
    <text x="{{ $x }}" y="51" fill="{{ $ink }}" font-family="system-ui, sans-serif" font-size="34" font-weight="bold">{{ $name }}</text>
    @foreach($lines as $line)
        <text x="{{ $x }}" y="{{ 76 + $loop->index * 21 }}" fill="{{ $muted }}" font-family="monospace" font-size="17">{{ $line }}</text>
    @endforeach
    <text x="{{ $x }}" y="{{ $height - 19 }}" fill="{{ $ink }}" font-family="monospace" font-size="15">Portfolio ↗</text>
    <svg x="{{ $x + 112 }}" y="{{ $height - 28 }}" width="36" height="4" class="embed-demo">
        <rect class="progress" width="36" height="4" rx="2" fill="#5adbbd"/>
    </svg>
</svg>
