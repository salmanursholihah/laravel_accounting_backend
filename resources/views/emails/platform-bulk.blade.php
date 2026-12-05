{{-- SA-10: tata letak email memakai tabel dan gaya sebaris (klien email tidak membaca CSS luar). Logo disematkan (cid) hanya saat dikirim sungguhan. --}}
@php
    $b = $brand ?? \App\Services\Platform\Branding\PlatformBranding::get();
    $logoData = $logo ?? (($b['ada_logo'] ?? false) ? \App\Services\Platform\Branding\PlatformBranding::logo() : null);
    $teksKepala = \App\Services\Platform\Branding\PlatformBranding::luminance($b['warna_rail']) > 0.4 ? '#14211E' : '#FFFFFF';
@endphp
<div style="background:#F4F5F5;padding:24px 12px;font-family:Arial,Helvetica,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#FFFFFF;border-radius:6px;overflow:hidden">
    <tr><td style="background:{{ $b['warna_rail'] }};padding:16px 24px;color:{{ $teksKepala }};font-size:18px;font-weight:bold">
        @if ($logoData && isset($message))<img src="{{ $message->embedData($logoData['bin'], 'logo', $logoData['mime']) }}" alt="{{ $b['nama'] }}" height="36" style="height:36px;max-width:200px;vertical-align:middle;border:0">@else{{ $b['nama'] }}@endif
    </td></tr>
    <tr><td style="background:{{ $b['warna_aksen'] }};height:4px;font-size:0;line-height:0">&nbsp;</td></tr>
    <tr><td style="padding:24px;font-size:14px;line-height:1.5;color:#222222;white-space:pre-line;overflow-wrap:anywhere">{{ $isiEmail }}</td></tr>
    <tr><td style="padding:12px 24px;background:#F4F5F5;font-size:12px;color:#666666">@if (! empty($footer))Email ini dikirim oleh {{ $b['nama'] }}. {{ $footer }}@else{{ 'Email ini dikirim oleh '.$b['nama'].' kepada Owner perusahaan.' }}@endif</td></tr>
</table>
</div>
