{{-- Layout Super Admin (/platform). Section: title, content. Memakai gaya dasar panel; tidak memuat data keuangan tenant. --}}
@php $brand = \App\Services\Platform\Branding\PlatformBranding::get(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Platform') - {{ $brand['nama'] }} Platform</title>
    @include('layouts.partials.styles')
    @include('layouts.partials.branding')
    <style>
        .sa{display:grid;grid-template-columns:220px 1fr;min-height:100vh}
        .sa nav{background:#101418;color:#DDE5E1;padding:1rem .8rem;position:sticky;top:0;height:100vh;overflow-y:auto}.sa nav .brand{color:#fff}.sa nav .brand b{color:#fff}.sa .pf{display:inline-block;background:var(--ac);color:#3a2600;border-radius:6px;padding:1px 8px;font-size:10.5px;font-weight:800;letter-spacing:.06em;margin-left:.4rem}
        .sa nav a{display:block;padding:.45rem .6rem;border-radius:6px;text-decoration:none;color:inherit}
        .sa nav a:hover{background:rgba(255,255,255,.07)}.sa nav a.on{background:var(--ac);color:#3a2600;font-weight:700}
        .sa nav .grp{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;opacity:.55;margin:1rem .6rem .3rem}
        .sa nav small{opacity:.7}
        .sa main{padding:1.2rem 1.6rem;border-top:4px solid var(--ac)}
        .sa .bar{display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem}
        .sa .grid4{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.8rem;margin-bottom:1rem}
        .sa .kpi b{display:block;font-size:1.6rem}
        .sa form.row{display:flex;gap:.5rem;flex-wrap:wrap;align-items:end;margin:.5rem 0}
        .sa details{margin:.4rem 0}
        .sa .na{opacity:.6;font-style:italic}
        @media(max-width:800px){.sa{grid-template-columns:1fr}}
    </style>
</head>
<body>
<div class="sa">
    <nav>
        <div class="brand" style="padding:0 0 1rem">@include('layouts.partials.brand-mark')<span class="pf">PLATFORM</span></div>
        @php
            $groups = [
                'Inti' => [['sa.dashboard', 'sa.dashboard', 'Dashboard'], ['sa.companies.index', 'sa.companies.*', 'Perusahaan'], ['sa.users.index', 'sa.users.*', 'Pengguna'], ['sa.roles.index', 'sa.roles.*', 'Peran & hak akses'], ['sa.admins.index', 'sa.admins.*', 'Super Admin'], ['sa.security.index', 'sa.security.*', 'Keamanan akses'], ['sa.audit.index', 'sa.audit.*', 'Audit platform']],
                'Paket & fitur' => [['sa.plans.index', 'sa.plans.*', 'Paket & langganan'], ['sa.flags.index', 'sa.flags.*', 'Feature flag'], ['sa.templates.index', 'sa.templates.*', 'Template bawaan'], ['sa.rbac.index', 'sa.rbac.*', 'Hak akses bawaan'], ['sa.sysaccounts.index', 'sa.sysaccounts.*', 'Akun sistem'], ['sa.catalog.index', 'sa.catalog.*', 'Katalog aplikasi']],
                'Sistem' => [['sa.integrations.index', 'sa.integrations.*', 'Integrasi'], ['sa.comms.index', 'sa.comms.*', 'Komunikasi'], ['sa.health.index', 'sa.health.*', 'Kesehatan sistem'], ['sa.data.index', 'sa.data.*', 'Backup & data']],
'Tampilan' => [['sa.branding.index', 'sa.branding.*', 'Tampilan & logo'], ['sa.landing.index', 'sa.landing.*', 'Halaman depan']],            ];
        @endphp
        @foreach ($groups as $judul => $items)
            <div class="grp">{{ $judul }}</div>
            @foreach ($items as [$rute, $pola, $label])
                <a href="{{ route($rute) }}" @class(['on' => request()->routeIs($pola)])>{{ $label }}</a>
            @endforeach
        @endforeach
    </nav>
    <main>
        <div class="bar">
            <h1>@yield('title')</h1>
            <div>
                <small>{{ auth()->user()->email }}</small>
                <form method="POST" action="{{ route('sa.logout') }}" class="inline">@csrf<button class="btn btn-sm" type="submit">Keluar</button></form>
            </div>
        </div>
        @include('layouts.partials.alerts')
        @yield('content')
    </main>
</div>
</body>
</html>
