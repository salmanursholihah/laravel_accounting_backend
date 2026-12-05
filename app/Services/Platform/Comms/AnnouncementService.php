<?php

namespace App\Services\Platform\Comms;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** SA-3 Menu 11: pengumuman dan pemberitahuan pemeliharaan yang tampil sebagai banner di panel semua tenant. */
class AnnouncementService
{
    private function activeQuery()
    {
        return DB::table('platform_announcements')->where('is_active', true)->where('tampil_mulai', '<=', now())
            ->where(fn ($q) => $q->whereNull('tampil_sampai')->orWhere('tampil_sampai', '>=', now()));
    }

    /** Banner untuk panel. Tidak pernah melempar galat: panel tenant tidak boleh rusak karena pengumuman. */
    public function activeBanners(): Collection
    {
        try {
            return $this->activeQuery()->orderByRaw("FIELD(tingkat, 'penting', 'peringatan', 'info')")->orderByDesc('id')->limit(3)->get()
                ->map(fn ($a) => (object) [
                    'tingkat' => $a->tingkat, 'judul' => $a->judul, 'isi' => $a->isi,
                    'jadwal' => $a->jenis === 'pemeliharaan' && $a->jadwal_mulai ? $this->window($a->jadwal_mulai, $a->jadwal_selesai) : null,
                ]);
        } catch (\Throwable) {
            return collect();
        }
    }

    public function activeCount(): int
    {
        return $this->activeQuery()->count();
    }

    private function window(string $mulai, ?string $selesai): string
    {
        $m = \Illuminate\Support\Carbon::parse($mulai);

        return 'Jadwal: ' . $m->format('d/m/Y H:i') . ($selesai ? ' - ' . \Illuminate\Support\Carbon::parse($selesai)->format('d/m/Y H:i') : '') . ' WIB';
    }
}
