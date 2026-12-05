{{-- SA-10: memakai nama, warna, dan logo dari Tampilan & logo. $brand dikirim middleware; bila kosong memakai bawaan. --}}
@php
    $b = $brand ?? \App\Services\Platform\Branding\PlatformBranding::DEFAULTS + ['ada_logo' => false, 'logo_url' => null];
@endphp
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pemeliharaan - {{ $b['nama'] }}</title>
<style>
:root{--pri:{{ $b['warna_utama'] }};--ac:{{ $b['warna_aksen'] }};--rail:{{ $b['warna_rail'] }};--bg:#f5f5f5;--card:#fff;--ink:#222;--mut:#666}
@media(prefers-color-scheme:dark){:root{--bg:#181818;--card:#242424;--ink:#eee;--mut:#aaa}}
body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:var(--bg);color:var(--ink)}
main{max-width:32rem;width:calc(100% - 2rem);box-sizing:border-box;padding:2rem;text-align:center;background:var(--card);border-radius:8px;border-top:6px solid var(--pri);box-shadow:0 1px 6px rgba(0,0,0,.12)}
.logo{max-height:56px;max-width:220px;margin:0 auto 1rem;display:block}.nama{font-weight:700;margin:0 0 1rem;color:var(--pri)}
h1{font-size:1.4rem;margin:.25rem 0 .75rem}small{color:var(--mut)}.bar{height:3px;background:var(--ac);border-radius:2px;margin:1rem auto;width:4rem}
</style></head>
<body><main>
@if (! empty($b['ada_logo']) && ! empty($b['logo_url']))<img class="logo" src="{{ $b['logo_url'] }}" alt="{{ $b['nama'] }}">@else<p class="nama">{{ $b['nama'] }}</p>@endif
<h1>Sedang dalam pemeliharaan</h1><div class="bar"></div><p>{{ $pesan }}</p>@if ($selesai)<p><small>Perkiraan selesai: {{ \Illuminate\Support\Carbon::parse($selesai)->format('d/m/Y H:i') }} WIB</small></p>@endif<p><small>Data Anda aman. Silakan coba lagi beberapa saat lagi.</small></p>
</main></body></html>
