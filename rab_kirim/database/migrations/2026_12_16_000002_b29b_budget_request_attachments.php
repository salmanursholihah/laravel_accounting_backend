<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B29 step 2: lampiran RAB. Berkas disimpan di tabel `files` (sudah ada); tabel ini hanya menghubungkannya ke RAB. Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('budget_request_attachments')) {
            return;
        }
        Schema::create('budget_request_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->unsignedBigInteger('budget_request_id');
            $t->unsignedBigInteger('file_id');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['budget_request_id', 'file_id'], 'uq_bra_attach');
            $t->foreign('budget_request_id', 'fk_brat_request')->references('id')->on('budget_requests')->cascadeOnDelete();
            $t->foreign('file_id', 'fk_brat_file')->references('id')->on('files')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_request_attachments');
    }
};
