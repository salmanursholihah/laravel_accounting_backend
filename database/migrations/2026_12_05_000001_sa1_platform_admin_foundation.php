<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-1 (Super Admin Platform): kolom tambahan (semua nullable/default, aman untuk data lama), log platform append-only
 * (trigger MySQL menolak UPDATE/DELETE, sama pola audit_logs), riwayat login, dan catatan internal perusahaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('platform_granted_by')->nullable()->comment('Super Admin yang memberi hak (null = perintah artisan)');
            $t->dateTime('platform_granted_at')->nullable();
            $t->dateTime('session_revoked_at')->nullable()->comment('Sesi web yang dibuat sebelum waktu ini tidak berlaku');
        });

        Schema::table('companies', function (Blueprint $t) {
            $t->string('status_reason', 500)->nullable();
            $t->dateTime('status_changed_at')->nullable();
            $t->unsignedBigInteger('status_changed_by')->nullable();
        });

        Schema::create('platform_audit_logs', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('actor_id')->nullable()->comment('Tanpa FK: log harus bertahan walau akun dihapus');
            $t->string('actor_label', 190)->nullable();
            $t->string('aksi', 60);
            $t->string('target_type', 40)->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->string('target_label', 190)->nullable();
            $t->string('alasan', 500)->nullable();
            $t->json('detail_json')->nullable();
            $t->string('ip', 45)->nullable();
            $t->dateTime('created_at');
            $t->index(['created_at'], 'idx_pal_created');
            $t->index(['target_type', 'target_id'], 'idx_pal_target');
            $t->index(['actor_id'], 'idx_pal_actor');
        });
        DB::unprepared("CREATE TRIGGER trg_platform_audit_bu BEFORE UPDATE ON platform_audit_logs FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'platform_audit_logs is append-only'; END");
        DB::unprepared("CREATE TRIGGER trg_platform_audit_bd BEFORE DELETE ON platform_audit_logs FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'platform_audit_logs is append-only'; END");

        Schema::create('login_histories', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('email', 190)->nullable();
            $t->boolean('success')->default(true);
            $t->string('area', 12)->default('panel')->comment('panel | platform');
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->dateTime('created_at');
            $t->index(['user_id', 'created_at'], 'idx_lh_user');
        });

        Schema::create('platform_company_notes', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('author_id')->nullable();
            $t->text('catatan');
            $t->dateTime('created_at');
            $t->index(['company_id', 'created_at'], 'idx_pcn_company');
            $t->foreign('company_id', 'fk_pcn_company')->references('id')->on('companies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_company_notes');
        Schema::dropIfExists('login_histories');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_platform_audit_bu');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_platform_audit_bd');
        Schema::dropIfExists('platform_audit_logs');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['status_reason', 'status_changed_at', 'status_changed_by']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['platform_granted_by', 'platform_granted_at', 'session_revoked_at']));
    }
};
