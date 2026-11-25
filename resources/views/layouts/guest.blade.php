{{-- Layout halaman tanpa menu (login, pilih perusahaan). Section: title, content. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') - Kasira</title>
    @include('layouts.partials.styles')
</head>
<body>
<div class="guest">
    <div class="card">
        <div class="brand" style="padding:0 0 1rem">Kasira</div>
        @include('layouts.partials.alerts')
        @yield('content')
    </div>
</div>
</body>
</html>
