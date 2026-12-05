<?php

namespace App\Services\Platform\Comms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** SA-3: templat email sistem yang bisa diedit tanpa deploy; cadangan ke config/comms.php. Pengganti {nama_variabel}, teks biasa. */
class EmailTemplateService
{
    /** @return array{subjek:string, isi:string} */
    public function render(string $kode, array $vars): array
    {
        $t = $this->find($kode);
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }

        return ['subjek' => strtr($t['subjek'], $map), 'isi' => strtr($t['isi'], $map)];
    }

    /** @return array{subjek:string, isi:string} */
    public function find(string $kode): array
    {
        if (Schema::hasTable('platform_email_templates')) {
            $r = DB::table('platform_email_templates')->where('kode', $kode)->where('is_active', true)->first();
            if ($r) {
                return ['subjek' => $r->subjek, 'isi' => $r->isi];
            }
        }
        $d = config("comms.templates.{$kode}");

        return $d ? ['subjek' => $d['subjek'], 'isi' => $d['isi']] : ['subjek' => '{subjek}', 'isi' => '{isi}'];
    }
}
