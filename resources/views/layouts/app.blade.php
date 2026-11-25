{{--
    Layout panel Web (sesudah login dan perusahaan aktif dipilih).
    Section: title (judul halaman), content. Variabel bersama dari middleware company.web: $activeCompany, $activeRole.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') - Kasira</title>
    @include('layouts.partials.styles')
    @stack('styles')
</head>
<body>
<div class="shell">
    @include('layouts.partials.sidebar')
    <div class="main">
        <header class="top">
            <h1>@yield('title', 'Beranda')</h1>
            <div class="who">
                <b>{{ auth()->user()->name }}</b>
                {{ $activeCompany->nama }}@if ($activeRole) &middot; {{ $activeRole }}@endif
            </div>
            <form method="POST" action="{{ route('web.logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm">Keluar</button>
            </form>
        </header>
        <main class="page">
            @include('layouts.partials.alerts')
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
