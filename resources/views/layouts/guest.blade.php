{{-- Layout halaman tanpa menu (login, pilih perusahaan). Section: title, content. --}}
@php $brand = \App\Services\Platform\Branding\PlatformBranding::get(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') - {{ $brand['nama'] }}</title>
    @include('layouts.partials.styles')
    @include('layouts.partials.branding')
</head>
<body>
<div class="guest">
    <div class="card">
        <div class="brand" style="padding:0 0 1rem">@include('layouts.partials.brand-mark')</div>
        @include('layouts.partials.alerts')
        @yield('content')
    </div>
</div>
</body>
</html>
