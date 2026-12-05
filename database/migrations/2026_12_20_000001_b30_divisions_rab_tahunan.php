<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B30 tahap 1: Divisi + RAB Tahunan berbasis item.
 *  - divisions                 : master divisi per perusahaan (kode + nama).
 *  - company_users.division_id : satu anggota perusahaan ditautkan ke paling banyak satu divisi (null = lintas divisi).
 *  - budget_requests           : dipakai ulang; kolom `jenis` (ringkas = RAB lama, tahunan, bulanan), division_id, bulan, rab_tahunan_id, cadangan_persen.
 *  - budget_request_items      : item barang/jasa (RAB Tahunan; tahap 2 dipakai juga oleh RAB Bulanan).
 * Dokumen RAB lama otomatis berjenis 'ringkas'. Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('divisions')) {
            Schema::create('divisions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('kode', 20);
                $t->string('nama', 100);
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'kode'], 'uq_divisions_kode');
            });
        }

        if (Schema::hasTable('company_users') && ! Schema::hasColumn('company_users', 'division_id')) {
            Schema::table('company_users', function (Blueprint $t) {
                $t->unsignedBigInteger('division_id')->nullable()->index('idx_cu_division');
            });
        }

        Schema::table('budget_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('budget_requests', 'jenis')) {
                $t->string('jenis', 15)->default('ringkas');             // ringkas | tahunan | bulanan
            }
            if (! Schema::hasColumn('budget_requests', 'division_id')) {
                $t->unsignedBigInteger('division_id')->nullable();
            }
            if (! Schema::hasColumn('budget_requests', 'bulan')) {
                $t->unsignedTinyInteger('bulan')->nullable();            // khusus RAB Bulanan (tahap 2)
            }
            if (! Schema::hasColumn('budget_requests', 'rab_tahunan_id')) {
                $t->unsignedBigInteger('rab_tahunan_id')->nullable();    // khusus RAB Bulanan (tahap 2)
            }
            if (! Schema::hasColumn('budget_requests', 'cadangan_persen')) {
                $t->decimal('cadangan_persen', 7, 4)->default(0);
            }
        });

        if (! Schema::hasTable('budget_request_items')) {
            Schema::create('budget_request_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('budget_request_id');
                $t->unsignedSmallInteger('urut');
                $t->string('kategori', 100);
                $t->unsignedBigInteger('account_id')->nullable();        // diisi Akuntan/Owner (kolom abu-abu di Excel)
                $t->string('jenis_pengeluaran', 100)->nullable();        // idem
                $t->string('uraian', 255);
                $t->text('spesifikasi')->nullable();                     // satu butir per baris
                $t->decimal('volume', 19, 4)->default(1);
                $t->string('satuan', 30)->nullable();
                $t->decimal('harga_satuan', 19, 4)->default(0);
                $t->decimal('jumlah', 19, 4)->default(0);                // = volume x harga satuan, dihitung server
                $t->unsignedTinyInteger('bulan_rencana')->nullable();    // opsional: hanya perkiraan
                $t->string('sumber_harga', 500)->nullable();
                $t->boolean('is_online')->default(false);
                // Tahap 2 (RAB Bulanan): item bulanan menunjuk item RAB Tahunan; claim_item_id mengunci "sekali pakai".
                $t->unsignedBigInteger('plan_item_id')->nullable();
                $t->unsignedBigInteger('claim_item_id')->nullable();
                $t->boolean('di_luar_rab')->default(false);
                $t->unique('claim_item_id', 'uq_bri_claim');
                $t->index(['budget_request_id', 'urut'], 'idx_bri_req');
                $t->foreign('budget_request_id', 'fk_bri_request')->references('id')->on('budget_requests')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_request_items');
        Schema::table('budget_requests', function (Blueprint $t) {
            foreach (['jenis', 'division_id', 'bulan', 'rab_tahunan_id', 'cadangan_persen'] as $c) {
                if (Schema::hasColumn('budget_requests', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
        if (Schema::hasColumn('company_users', 'division_id')) {
            Schema::table('company_users', fn (Blueprint $t) => $t->dropColumn('division_id'));
        }
        Schema::dropIfExists('divisions');
    }
};
