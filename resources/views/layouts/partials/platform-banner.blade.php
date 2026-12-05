{{-- SA-3: banner pengumuman/pemeliharaan dari Super Admin. Hanya teks; gagal membaca = tidak tampil. --}}
@foreach (app(\App\Services\Platform\Comms\AnnouncementService::class)->activeBanners() as $b)
    <div class="alert {{ $b->tingkat === 'info' ? 'alert-ok' : 'alert-err' }}" role="status" data-platform-banner="{{ $b->tingkat }}">
        <b>{{ $b->judul }}</b> {{ $b->isi }} @if ($b->jadwal)<small>{{ $b->jadwal }}</small>@endif
    </div>
@endforeach
