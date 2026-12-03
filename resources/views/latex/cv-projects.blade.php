@if($cv['projects'])\sectiontitle{Projekte}
@foreach($cv['projects'] as $item)\entry{ {{ $e($item['title']) }} }{ {{ $e($item['period']) }} }{}{ {{ $u($item['url']) }} }{ {{ $e($item['summary']) }} }@endforeach
@endif
