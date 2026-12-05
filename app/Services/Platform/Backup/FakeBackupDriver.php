<?php

namespace App\Services\Platform\Backup;

/** Driver uji: tidak menyalin data apa pun. Checksum = sha256(label), uji restore memeriksa kecocokan itu. */
class FakeBackupDriver implements BackupDriver
{
    public function name(): string
    {
        return 'fake';
    }

    public function run(string $jenis): array
    {
        $label = 'fake://' . $jenis . '/' . now()->format('YmdHis');

        return ['ukuran_bytes' => 1048576, 'lokasi_label' => $label, 'checksum' => hash('sha256', $label)];
    }

    public function restoreTest(string $lokasiLabel, string $checksum): array
    {
        return hash('sha256', $lokasiLabel) === $checksum
            ? ['ok' => true, 'pesan' => 'Uji restore (fake) lolos.']
            : ['ok' => false, 'pesan' => 'Checksum tidak cocok.'];
    }
}
