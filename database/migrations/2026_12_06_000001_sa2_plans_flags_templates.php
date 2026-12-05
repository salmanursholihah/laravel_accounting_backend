<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-2: paket dan langganan, feature flag, template bawaan yang bisa diedit tanpa deploy.
 * Hanya tabel baru (tidak menyentuh tabel tenant). Perusahaan lama TIDAK diberi langganan: tanpa baris langganan = "legacy",
 * tanpa batas dan semua fitur aktif, jadi tidak ada perilaku yang berubah sampai Super Admin menetapkan paket.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Sisa percobaan gagal sebelumnya (DDL MySQL tidak bisa di-rollback): semua tabel ini baru milik SA-2.
        $this->down();

        Schema::create('platform_plans', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kode', 30)->unique('uq_plan_kode');
            $t->string('nama', 80);
            $t->string('deskripsi', 500)->nullable();
            $t->decimal('harga_bulanan', 19, 4)->nullable()->comment('Informasi saja; penagihan manual');
            $t->unsignedInteger('max_users')->nullable()->comment('null = tanpa batas');
            $t->unsignedInteger('max_companies')->nullable()->comment('perusahaan per akun pemilik; null = tanpa batas');
            $t->unsignedInteger('max_tx_month')->nullable()->comment('dokumen terposting per bulan; null = tanpa batas');
            $t->unsignedInteger('max_file_mb')->nullable()->comment('ukuran satu berkas lampiran; null = tanpa batas');
            $t->unsignedInteger('masa_aktif_hari')->nullable()->comment('null = tanpa batas waktu');
            $t->unsignedInteger('trial_days')->default(0);
            $t->json('features_json')->nullable()->comment('daftar kode feature flag yang termasuk paket');
            $t->boolean('is_default')->default(false)->comment('paket untuk perusahaan baru dan fallback saat langganan kedaluwarsa');
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('urutan')->default(0)->comment('makin besar = paket makin tinggi (untuk label naik/turun)');
            $t->timestamps();
        });

        Schema::create('company_subscriptions', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('plan_id');
            $t->string('status', 12)->comment('trial | active | cancelled');
            $t->date('mulai_pada');
            $t->date('berakhir_pada')->nullable();
            $t->boolean('is_current')->default(true);
            $t->unsignedBigInteger('current_key')->nullable()->virtualAs('IF(is_current = 1, company_id, NULL)');
            $t->string('jenis', 12)->default('tetapkan')->comment('awal | tetapkan | naik | turun | perpanjang');
            $t->string('alasan', 500)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('created_at');
            $t->unique('current_key', 'uq_cs_current'); // satu langganan berjalan per perusahaan
            $t->index(['company_id', 'id'], 'idx_cs_company');
            $t->foreign('company_id', 'fk_cs_company')->references('id')->on('companies')->restrictOnDelete();
            $t->foreign('plan_id', 'fk_cs_plan')->references('id')->on('platform_plans')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE `company_subscriptions` ADD CONSTRAINT `chk_cs_status` CHECK (status IN ('trial','active','cancelled'))");

        Schema::create('platform_feature_flags', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kode', 60)->unique('uq_flag_kode')->comment('sama dengan kode fitur di config/rbac.php');
            $t->string('nama', 120);
            $t->string('deskripsi', 500)->nullable();
            $t->string('status_rilis', 10)->default('segera')->comment('segera | tersedia');
            $t->timestamps();
        });

        Schema::create('platform_company_feature_overrides', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('flag_kode', 60);
            $t->boolean('enabled');
            $t->string('alasan', 500)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'flag_kode'], 'uq_cfo');
            $t->foreign('company_id', 'fk_cfo_company')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('platform_templates', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kunci', 30)->unique('uq_tpl_kunci')->comment('coa | tax_defaults | numbering');
            $t->json('data_json');
            $t->unsignedInteger('versi')->default(1);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->dateTime('updated_at');
        });

        Schema::create('platform_template_revisions', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kunci', 30);
            $t->unsignedInteger('versi')->comment('0 = dikembalikan ke bawaan config');
            $t->json('data_json')->nullable();
            $t->string('alasan', 500)->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->dateTime('created_at');
            $t->index(['kunci', 'id'], 'idx_tplrev_kunci');
        });

        $now = now();
        $flags = [
            ['smartlink_e_commerce', 'SmartLink e-Commerce', 'Hubungkan toko online; pesanan masuk menjadi Pesanan Penjualan.', 'tersedia'],
            ['smartlink_virtual_account', 'SmartLink Virtual Account & QRIS', 'Nomor Virtual Account atau QRIS untuk faktur penjualan.', 'tersedia'],
            ['smartlink_e_banking', 'SmartLink e-Banking', 'Sinkronisasi mutasi bank otomatis.', 'segera'],
            ['analisa_ai', 'Analisa AI', 'Tanya data usaha dengan bahasa biasa.', 'tersedia'],
            ['e_faktur_ctas', 'e-Faktur Coretax', 'Berkas XML faktur pajak keluaran.', 'tersedia'],
            ['check_in', 'Check In', 'Kunjungan petugas lapangan dengan lokasi.', 'tersedia'],
        ];
        foreach ($flags as [$kode, $nama, $desk, $rilis]) {
            DB::table('platform_feature_flags')->insert(['kode' => $kode, 'nama' => $nama, 'deskripsi' => $desk, 'status_rilis' => $rilis, 'created_at' => $now, 'updated_at' => $now]);
        }
        $all = array_column($flags, 0);
        DB::table('platform_plans')->insert([
            ['kode' => 'free', 'nama' => 'Free', 'deskripsi' => 'Paket dasar untuk mencoba.', 'harga_bulanan' => 0, 'max_users' => 3, 'max_companies' => 1, 'max_tx_month' => 100, 'max_file_mb' => 5, 'masa_aktif_hari' => null, 'trial_days' => 0, 'features_json' => json_encode([]), 'is_default' => true, 'is_active' => true, 'urutan' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => 'pro', 'nama' => 'Pro', 'deskripsi' => 'Untuk usaha berjalan, semua fitur tambahan.', 'harga_bulanan' => null, 'max_users' => 15, 'max_companies' => 3, 'max_tx_month' => 5000, 'max_file_mb' => 25, 'masa_aktif_hari' => 30, 'trial_days' => 14, 'features_json' => json_encode($all), 'is_default' => false, 'is_active' => true, 'urutan' => 2, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_template_revisions');
        Schema::dropIfExists('platform_templates');
        Schema::dropIfExists('platform_company_feature_overrides');
        Schema::dropIfExists('platform_feature_flags');
        Schema::dropIfExists('company_subscriptions');
        Schema::dropIfExists('platform_plans');
    }
};
