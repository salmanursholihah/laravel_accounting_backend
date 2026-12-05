<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-4: status platform (mode pemeliharaan), pemeriksaan integritas, riwayat backup, permintaan data pribadi (UU PDP),
 * kebijakan retensi. Hanya tabel baru; tidak menyentuh tabel tenant. Bisa di-rollback.
 */
return new class extends Migration
{
    private function base(Blueprint $t): void
    {
        $t->charset = 'utf8mb4';
        $t->collation = 'utf8mb4_0900_ai_ci';
    }

    public function up(): void
    {
        Schema::create('platform_state', function (Blueprint $t) {
            $this->base($t);
            $t->string('kunci', 40)->primary();
            $t->json('nilai_json')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->dateTime('updated_at');
        });

        Schema::create('platform_integrity_runs', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->string('pemicu', 10)->default('malam')->comment('malam|manual');
            $t->string('status', 10)->default('berjalan')->comment('berjalan|ok|temuan|gagal');
            $t->unsignedInteger('perusahaan_diperiksa')->default(0);
            $t->unsignedInteger('total_temuan')->default(0);
            $t->unsignedBigInteger('dijalankan_oleh')->nullable();
            $t->dateTime('mulai');
            $t->dateTime('selesai')->nullable();
            $t->index(['mulai'], 'idx_pir_mulai');
        });

        // Hanya kode cek + jumlah baris bermasalah per perusahaan. TIDAK ada nilai uang atau isi dokumen.
        Schema::create('platform_integrity_findings', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->unsignedBigInteger('run_id');
            $t->unsignedBigInteger('company_id');
            $t->string('cek', 40);
            $t->integer('jumlah')->nullable()->comment('null = pemeriksaan itu sendiri galat');
            $t->index(['run_id', 'company_id'], 'idx_pif_run');
            $t->foreign('run_id', 'fk_pif_run')->references('id')->on('platform_integrity_runs')->cascadeOnDelete();
        });

        Schema::create('platform_backup_runs', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->string('jenis', 12)->comment('full|binlog|manual|uji_restore');
            $t->string('driver', 20)->comment('fake|manual|...');
            $t->string('status', 10)->default('berjalan')->comment('berjalan|sukses|gagal');
            $t->unsignedBigInteger('ukuran_bytes')->nullable();
            $t->string('lokasi_label', 190)->nullable()->comment('label lokasi (bukan kredensial)');
            $t->string('checksum', 80)->nullable();
            $t->unsignedBigInteger('sumber_id')->nullable()->comment('uji_restore: id backup yang diuji');
            $t->string('pesan', 300)->nullable();
            $t->unsignedBigInteger('dijalankan_oleh')->nullable();
            $t->dateTime('mulai');
            $t->dateTime('selesai')->nullable();
            $t->index(['jenis', 'status', 'mulai'], 'idx_pbr_jenis');
        });

        Schema::create('platform_data_requests', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('label', 120)->comment('email tersamar saat permintaan diterima');
            $t->string('jenis', 10)->comment('hapus|ekspor');
            $t->string('status', 10)->default('diterima')->comment('diterima|selesai|ditolak');
            $t->dateTime('diterima_pada');
            $t->dateTime('batas_waktu');
            $t->dateTime('selesai_pada')->nullable();
            $t->string('catatan', 500)->nullable()->comment('alasan penolakan/ringkasan; tanpa data pribadi');
            $t->unsignedBigInteger('diproses_oleh')->nullable();
            $t->index(['status', 'batas_waktu'], 'idx_pdr_status');
        });

        Schema::create('platform_retention_policies', function (Blueprint $t) {
            $this->base($t);
            $t->string('kunci', 40)->primary();
            $t->string('label', 120);
            $t->unsignedInteger('hari');
            $t->boolean('is_active')->default(true);
            $t->dateTime('terakhir_jalan')->nullable();
            $t->unsignedInteger('terakhir_dihapus')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->dateTime('updated_at')->nullable();
        });
        foreach (config('platform_ops.retention', []) as $k => $r) {
            DB::table('platform_retention_policies')->insert(['kunci' => $k, 'label' => $r['label'], 'hari' => $r['hari'], 'is_active' => true]);
        }
    }

    public function down(): void
    {
        foreach (['platform_retention_policies', 'platform_data_requests', 'platform_backup_runs', 'platform_integrity_findings', 'platform_integrity_runs', 'platform_state'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
