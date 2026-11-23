<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 7D-3a: Lokasi Aset (pohon), Pindah Aset (tanpa jurnal), tarif saldo menurun. Hanya penambahan (kompatibel mundur). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_locations', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('kode', 30);
            $table->string('nama', 150);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at');

            $table->unique(['id', 'company_id'], 'uq_asset_loc_id');
            $table->unique(['company_id', 'kode'], 'uq_asset_loc_kode');
            $table->foreign(['company_id'], 'fk_asset_loc_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['parent_id', 'company_id'], 'fk_asset_loc_parent')->references(['id', 'company_id'])->on('asset_locations')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable()->after('category_id');
            $table->decimal('tarif_tahunan', 9, 6)->nullable()->after('metode')->comment('Persen per tahun; hanya untuk metode saldo_menurun');
            $table->foreign(['location_id', 'company_id'], 'fk_fixed_assets_loc')->references(['id', 'company_id'])->on('asset_locations')->restrictOnDelete()->restrictOnUpdate();
        });

        // Riwayat pindah aset: hanya ditambah (tanpa ubah/hapus), tanpa jurnal.
        Schema::create('asset_transfers', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('asset_id');
            $table->unsignedBigInteger('lokasi_asal_id')->nullable();
            $table->unsignedBigInteger('lokasi_tujuan_id');
            $table->date('tanggal');
            $table->string('keterangan', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at');

            $table->unique(['id', 'company_id'], 'uq_asset_transfers_id');
            $table->index(['company_id', 'asset_id', 'tanggal'], 'idx_asset_transfers_asset');
            $table->foreign(['company_id'], 'fk_asset_tr_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['asset_id', 'company_id'], 'fk_asset_tr_asset')->references(['id', 'company_id'])->on('fixed_assets')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['lokasi_asal_id', 'company_id'], 'fk_asset_tr_asal')->references(['id', 'company_id'])->on('asset_locations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['lokasi_tujuan_id', 'company_id'], 'fk_asset_tr_tujuan')->references(['id', 'company_id'])->on('asset_locations')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_transfers');
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropForeign('fk_fixed_assets_loc');
            $table->dropColumn(['location_id', 'tarif_tahunan']);
        });
        Schema::dropIfExists('asset_locations');
    }
};
