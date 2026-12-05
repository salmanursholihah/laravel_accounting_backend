{{-- SA-5: warna platform (variabel CSS) dan favicon dari logo. Butuh $brand dari layout pemanggil. --}}
<style>{!! \App\Services\Platform\Branding\PlatformBranding::css($brand) !!}</style>
@if ($brand['ada_logo'])<link rel="icon" href="{{ $brand['logo_url'] }}">@endif
