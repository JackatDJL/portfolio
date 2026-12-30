@extends('statamic::layout')
@section('title', __('Portfolio-Embed'))
@section('content')
    <header class="mb-6">
        <h1>{{ __('Portfolio-Embed') }}</h1>
    </header>
    <div class="card space-y-4">
        <iframe src="{{ $url }}" title="{{ __('Portfolio-Embed') }}" width="100%" height="660"
            sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer"></iframe>
        <label for="embed-iframe">{{ __('Iframe-Code') }}</label>
        <textarea id="embed-iframe" class="input-text w-full font-mono" rows="3" readonly>{{ $iframe }}</textarea>
        <label for="embed-readme">README · JackatDJL/JackatDJL</label>
        <textarea id="embed-readme" class="input-text w-full font-mono" rows="12" readonly>{{ $markdown }}</textarea>
    </div>
@endsection
