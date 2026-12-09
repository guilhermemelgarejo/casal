@php $sobrioCss = public_path('css/sobrio.css'); @endphp
@if (file_exists($sobrioCss))
    <link href="{{ asset('css/sobrio.css') }}?v={{ filemtime($sobrioCss) }}" rel="stylesheet">
@endif
