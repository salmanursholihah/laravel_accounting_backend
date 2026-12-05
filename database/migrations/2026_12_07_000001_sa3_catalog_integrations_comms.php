<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-3: katalog Toko Aplikasi (data), pengaturan integrasi platform (rahasia terenkripsi), pengumuman/pemeliharaan,
 * email massal, templat email sistem. Hanya tabel baru; tidak menyentuh tabel tenant. Bisa di-rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_apps', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kode', 40)->unique('uq_mkt_kode')->comment('sama dengan kode feature flag/fitur rbac');
            $t->string('grup', 40);
            $t->string('nama', 120);
            $t->string('deskripsi', 500)->nullable();
            $t->string('route', 120)->comment('nama route halaman pengaturan di panel; tidak diedit dari UI');
            $t->string('cek', 20)->default('none')->comment('midtrans|ecommerce|npwp|ai|none: cara menghitung status per perusahaan');
            $t->decimal('harga', 19, 4)->nullable()->comment('Informasi katalog; penagihan manual');
            $t->string('status', 10)->default('tersedia')->comment('tersedia|segera');
            $t->unsignedInteger('urutan')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        $now = now();
        foreach (array_values(config('apps_catalog', [])) as $i => $a) {
            DB::table('marketplace_apps')->insert($a + ['harga' => null, 'status' => 'tersedia', 'urutan' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        Schema::create('platform_integration_settings', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kunci', 30)->unique('uq_pis_kunci')->comment('ai | smtp | midtrans');
            $t->longText('nilai_terenkripsi')->nullable()->comment('JSON rahasia, terenkripsi APP_KEY; tidak pernah masuk log');
            $t->json('meta_json')->nullable()->comment('pengaturan non-rahasia');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('platform_announcements', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('jenis', 15)->default('pengumuman')->comment('pengumuman|pemeliharaan');
            $t->string('judul', 150);
            $t->text('isi');
            $t->string('tingkat', 10)->default('info')->comment('info|peringatan|penting');
            $t->dateTime('tampil_mulai')->comment('banner mulai tampil');
            $t->dateTime('tampil_sampai')->nullable();
            $t->dateTime('jadwal_mulai')->nullable()->comment('khusus pemeliharaan: awal jendela');
            $t->dateTime('jadwal_selesai')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['is_active', 'tampil_mulai', 'tampil_sampai'], 'idx_ann_aktif');
        });

        Schema::create('platform_bulk_emails', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('subjek', 200);
            $t->text('isi');
            $t->string('status', 15)->default('draft')->comment('draft|mengantre|mengirim|terkirim|sebagian_gagal');
            $t->unsignedInteger('jumlah_target')->default(0);
            $t->unsignedInteger('jumlah_terkirim')->default(0);
            $t->unsignedInteger('jumlah_gagal')->default(0);
            $t->json('galat_json')->nullable()->comment('maks 5 pesan galat pertama, tanpa alamat email');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('dikirim_pada')->nullable();
            $t->timestamps();
        });

        Schema::create('platform_email_templates', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('kode', 40)->unique('uq_pet_kode');
            $t->string('nama', 120);
            $t->string('subjek', 200);
            $t->text('isi');
            $t->json('variabel_json')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        foreach ((array) config('comms.templates', []) as $kode => $tpl) {
            DB::table('platform_email_templates')->insert([
                'kode' => $kode, 'nama' => $tpl['nama'], 'subjek' => $tpl['subjek'], 'isi' => $tpl['isi'],
                'variabel_json' => json_encode($tpl['variabel']), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        foreach (['platform_email_templates', 'platform_bulk_emails', 'platform_announcements', 'platform_integration_settings', 'marketplace_apps'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
