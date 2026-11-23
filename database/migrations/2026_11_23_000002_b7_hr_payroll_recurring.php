<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B7: Karyawan, Gaji/Tunjangan, Pencatatan Gaji, Transaksi Berulang. Tabel/kolom dijaga hasTable/hasColumn agar aman bila sebagian sudah ada. */
return new class extends Migration {
    private function audit(Blueprint $t): void
    {
        $t->unsignedBigInteger('created_by')->nullable();
        $t->unsignedBigInteger('updated_by')->nullable();
        $t->timestamps();
    }

    public function up(): void
    {
        foreach (['is_pemasok', 'is_karyawan'] as $c) {
            if (Schema::hasTable('contacts') && ! Schema::hasColumn('contacts', $c)) {
                Schema::table('contacts', fn (Blueprint $t) => $t->boolean($c)->default(false));
            }
        }

        if (! Schema::hasTable('salary_components')) {
            Schema::create('salary_components', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('kode', 30);
                $t->string('nama', 120);
                $t->string('tipe', 20); // tunjangan | pph21 | bpjs | potongan_lain
                $t->unsignedBigInteger('akun_id')->nullable();
                $t->boolean('kena_pajak')->default(false);
                $t->boolean('is_aktif')->default(true);
                $this->audit($t);
                $t->unique(['company_id', 'kode']);
            });
        }
        if (! Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('contact_id');
                $t->string('nik', 40)->nullable();
                $t->string('jabatan', 100)->nullable();
                $t->string('departemen', 100)->nullable();
                $t->date('tanggal_masuk')->nullable();
                $t->decimal('gaji_pokok', 19, 4)->default(0);
                $t->string('status', 12)->default('aktif'); // aktif | nonaktif
                $this->audit($t);
                $t->unique(['company_id', 'contact_id']);
            });
        }
        if (! Schema::hasTable('employee_components')) {
            Schema::create('employee_components', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('employee_id')->index();
                $t->unsignedBigInteger('component_id');
                $t->decimal('nominal', 19, 4)->default(0);
                $this->audit($t);
                $t->unique(['employee_id', 'component_id']);
            });
        }
        if (! Schema::hasTable('payroll_runs')) {
            Schema::create('payroll_runs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->string('nomor', 50)->nullable();
                $t->date('tanggal');
                $t->string('periode_gaji', 7);
                $t->date('tanggal_bayar')->nullable();
                $t->unsignedBigInteger('rekening_pembayaran_id')->nullable();
                $t->string('status', 20)->default('draft');
                $t->unsignedInteger('version')->default(1);
                $t->decimal('total_bruto', 19, 4)->default(0);
                $t->decimal('total_potongan', 19, 4)->default(0);
                $t->decimal('total_bersih', 19, 4)->default(0);
                $t->string('memo', 500)->nullable();
                $t->unsignedBigInteger('journal_id')->nullable();
                $t->unsignedBigInteger('diposting_oleh')->nullable();
                $t->dateTime('diposting_pada')->nullable();
                $t->unsignedBigInteger('void_oleh')->nullable();
                $t->dateTime('void_pada')->nullable();
                $t->string('alasan_void', 500)->nullable();
                $this->audit($t);
                $t->index(['company_id', 'status', 'tanggal']);
                $t->index(['company_id', 'periode_gaji']);
            });
        }
        if (! Schema::hasTable('payroll_run_lines')) {
            Schema::create('payroll_run_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->unsignedBigInteger('payroll_run_id')->index();
                $t->unsignedInteger('line_no');
                $t->unsignedBigInteger('employee_id')->index();
                $t->decimal('gaji_pokok', 19, 4)->default(0);
                $t->decimal('total_tunjangan', 19, 4)->default(0);
                $t->decimal('total_potongan', 19, 4)->default(0);
                $t->decimal('bersih', 19, 4)->default(0);
            });
        }
        if (! Schema::hasTable('payroll_line_components')) {
            Schema::create('payroll_line_components', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->unsignedBigInteger('payroll_line_id')->index();
                $t->unsignedBigInteger('component_id');
                $t->decimal('nominal', 19, 4)->default(0);
            });
        }
        if (! Schema::hasTable('recurring_templates')) {
            Schema::create('recurring_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->string('nama', 120);
                $t->string('doc_type', 30);
                $t->json('template_json');
                $t->string('frekuensi', 12); // harian | mingguan | bulanan | tahunan
                $t->unsignedInteger('interval')->default(1);
                $t->date('mulai');
                $t->date('selesai')->nullable();
                $t->date('run_berikut');
                $t->date('terakhir_run')->nullable();
                $t->string('status', 10)->default('aktif'); // aktif | jeda | selesai
                $this->audit($t);
                $t->index(['company_id', 'status', 'run_berikut']);
            });
        }
        if (! Schema::hasTable('recurring_runs')) {
            Schema::create('recurring_runs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->unsignedBigInteger('template_id');
                $t->date('tanggal_run');
                $t->unsignedBigInteger('dokumen_hasil_id')->nullable();
                $t->string('status', 10); // ok | gagal
                $t->text('error')->nullable();
                $t->timestamps();
                $t->unique(['template_id', 'tanggal_run']); // idempoten
            });
        }
    }

    public function down(): void
    {
        foreach (['recurring_runs', 'recurring_templates', 'payroll_line_components', 'payroll_run_lines', 'payroll_runs', 'employee_components', 'employees', 'salary_components'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
