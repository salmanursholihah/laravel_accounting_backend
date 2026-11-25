@php($navItems = app(\App\Support\Web\Navigation::class)->items(auth()->user()))
<aside class="side">
    <div class="brand">Kasira</div>
    <nav class="nav" aria-label="Menu">
        @foreach ($navItems as $item)
            <a href="{{ route($item['route']) }}" @class(['on' => request()->routeIs($item['match'])])>{{ $item['label'] }}</a>
        @endforeach
        <div class="sep">Aplikasi</div>
        <a href="{{ url('/app') }}">Buka Kasira (aplikasi utama)</a>
        <a href="{{ route('web.company.choose') }}">Ganti perusahaan</a>
    </nav>
</aside>
