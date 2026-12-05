<?php

namespace App\Services\Ledger\Budgets;

use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Models\Account;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestApproval as Step;
use App\Models\Division;
use App\Models\PrintTemplate;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\Fmt;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

/**
 * PDF RAB (DomPDF, sama dengan ekspor laporan). Mengikuti Desain Cetakan (jenis dokumen `budget_request`) bila ada yang aktif:
 *  - header_teks, tampil_alamat, footer_teks, tanda_tangan (label), ukuran kertas (A4/A5/Letter; lainnya jatuh ke A4) dan orientasi.
 *  - RAB ringkas: lanskap (bawaan) = matriks akun x 12 bulan; potret = daftar rincian (akun, bulan, nominal, catatan). Kolom kustom `kolom` tidak dipakai.
 *  - RAB Tahunan dan RAB Bulanan (B30): format Excel RAB (kategori A, B, C dengan subtotal, spesifikasi per item, tanda * online, cadangan tak terduga,
 *    tanda tangan Disusun/Diperiksa/Disetujui). Item "DI LUAR RAB" diberi penanda. Orientasi bawaan lanskap; label tanda tangan Desain Cetakan tetap dipakai bila ada.
 * Tanpa desain: lanskap A4, tanda tangan otomatis dari jejak persetujuan (Disusun oleh + tiap tahap beserta nama dan tanggal keputusan).
 * RAB yang belum disetujui final dicetak dengan pita status yang jelas supaya tidak disangka dokumen sah.
 * Logo (tampil_logo) belum didukung: belum ada penyimpanan logo perusahaan yang bisa dibaca. Setiap cetak dicatat di audit_logs.
 */
class BudgetRequestPrinter
{
    private const KERTAS = ['A4', 'A5', 'Letter'];

    public function __construct(private AuditLogger $audit, private CurrentCompany $current, private BudgetPlanService $plans, private BudgetPlanRealization $realization) {}

    public function filename(BudgetRequest $req): string
    {
        $base = $req->nomor ?: 'draft-' . $req->id;
        $jenis = ['tahunan' => 'Tahunan-', 'bulanan' => 'Bulanan-'][$req->jenis] ?? '';

        return 'RAB-' . $jenis . trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $base), '-') . '.pdf';
    }

    public function pdf(BudgetRequest $req, User $by): string
    {
        $d = $this->data($req, $by);
        $html = view('pages.budget-requests.print', $d)->render();

        $tmp = storage_path('app/dompdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $o = new Options();
        $o->set('isRemoteEnabled', false);
        $o->set('defaultFont', 'DejaVu Sans');
        $o->set('tempDir', $tmp);
        $o->set('fontCache', $tmp);
        $o->set('chroot', base_path());

        $pdf = new Dompdf($o);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($d['kertas'], $d['orientasi']);
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 26, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.4, 0.4, 0.4]);
        $canvas->page_text(36, $canvas->get_height() - 26, 'Dicetak ' . now()->format('d/m/Y H:i') . ' oleh ' . $by->name, $font, 7.5, [0.4, 0.4, 0.4]);

        $this->audit->log(BudgetRequestService::DOC, (int) $req->id, 'print', null, ['status' => $req->status, 'ronde' => $req->ronde], null, null, (int) $by->getKey());

        return (string) $pdf->output();
    }

    /** Semua data yang dibutuhkan view cetak. Dipisah dari pdf() agar bisa diuji tanpa membaca biner PDF. */
    public function data(BudgetRequest $req, User $by): array
    {
        $company = $this->current->company();
        $tpl = PrintTemplate::query()->where('doc_type', 'budget_request')->where('is_aktif', true)->orderByDesc('is_default')->orderBy('id')->first();
        $layout = (array) ($tpl?->layout_json ?? []);

        $kertas = in_array($tpl?->ukuran_kertas, self::KERTAS, true) ? $tpl->ukuran_kertas : 'A4';
        $orientasi = $tpl ? ($tpl->orientasi === 'portrait' ? 'portrait' : 'landscape') : 'landscape';

        $lines = $req->lines()->get();
        $akun = Account::query()->whereIn('id', $lines->pluck('account_id'))->get()->keyBy('id');

        $steps = $req->ronde > 0 ? $req->approvals()->where('ronde', $req->ronde)->orderBy('urutan')->get() : collect();
        $nama = DB::table('users')->whereIn('id', array_filter([$req->created_by, $req->diajukan_oleh, ...$steps->pluck('keputusan_oleh')->all()]))->pluck('name', 'id')->all();

        $item = in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true);

        return [
            'req' => $req,
            'jenis' => $req->jenis,
            'dokumen' => $item ? $this->document($req) : null,
            'perusahaan' => $company->nama,
            'alamat' => ! empty($layout['header']['tampil_alamat']) ? (string) $company->alamat : null,
            'header_teks' => $layout['header']['teks'] ?? null,
            'footer_teks' => $layout['footer']['teks'] ?? null,
            'kertas' => $kertas,
            'orientasi' => $orientasi,
            'pivot' => ! $item && $orientasi === 'landscape',
            'bulan' => BudgetController::BULAN,
            'matriks' => $this->matrix($lines, $akun),
            'daftar' => $this->list($lines, $akun),
            'banner' => $this->banner($req),
            'tanda_tangan' => $item
                ? $this->itemSignatures($req, $steps, $nama, (array) ($layout['footer']['tanda_tangan'] ?? []))
                : $this->signatures($req, $steps, $nama, (array) ($layout['footer']['tanda_tangan'] ?? [])),
            'riwayat' => $steps->map(fn($s) => [
                'tahap' => $s->label,
                'status' => $s->status,
                'oleh' => $s->keputusan_oleh ? ($nama[$s->keputusan_oleh] ?? '-') : null,
                'tanggal' => $s->keputusan_pada?->format('d/m/Y H:i'),
                'catatan' => $s->catatan,
            ])->all(),
            'lampiran' => DB::table('budget_request_attachments as a')->join('files as f', 'f.id', '=', 'a.file_id')
                ->where('a.budget_request_id', $req->id)->where('a.company_id', $this->current->id())->orderBy('a.id')->pluck('f.nama')->all(),
            'pembuat' => $nama[$req->created_by] ?? '-',
            'pengaju' => $req->diajukan_oleh ? ($nama[$req->diajukan_oleh] ?? '-') : null,
            'dicetak_oleh' => $by->name,
        ];
    }

    /**
     * Isi dokumen RAB Tahunan/Bulanan untuk view cetak: kategori huruf + item + subtotal, cadangan, total, penanda "di luar RAB", dan (RAB Bulanan) perbandingan dengan RAB Tahunan.
     *
     * @return array<string,mixed>
     */
    private function document(BudgetRequest $req): array
    {
        $req->loadMissing('items');
        $s = $this->plans->summary($req);
        $akun = Account::query()->whereIn('id', $req->items->pluck('account_id')->filter()->all())->get()->keyBy('id');
        $division = $req->division_id ? Division::query()->find($req->division_id) : null;
        $acuan = $req->rab_tahunan_id ? BudgetRequest::query()->find($req->rab_tahunan_id) : null;

        $no = 0;
        $luar = '0.0000';
        $groups = [];
        foreach ($s['groups'] as $g) {
            $items = [];
            foreach ($g['items'] as $it) {
                $no++;
                $a = $it->account_id ? $akun->get($it->account_id) : null;
                if ($it->di_luar_rab) {
                    $luar = bcadd($luar, (string) $it->jumlah, 4);
                }
                $items[] = [
                    'id' => (int) $it->id, 'no' => $no, 'kode' => $a?->kode, 'akun' => $a?->nama, 'jenis' => $it->jenis_pengeluaran, 'uraian' => $it->uraian,
                    'online' => (bool) $it->is_online, 'luar' => (bool) $it->di_luar_rab, 'spek' => $it->spesifikasiList(),
                    'volume' => Fmt::qty($it->volume), 'satuan' => $it->satuan, 'harga' => (string) $it->harga_satuan, 'jumlah' => (string) $it->jumlah,
                    'bulan' => $it->bulan_rencana ? (int) $it->bulan_rencana : null, 'sumber' => $it->sumber_harga,
                ];
            }
            $groups[] = ['huruf' => $g['huruf'], 'kategori' => $g['kategori'], 'items' => $items, 'subtotal' => $g['subtotal']];
        }

        return [
            'groups' => $groups, 'total' => $s['total'], 'persen' => $s['persen'], 'cadangan' => $s['cadangan'], 'grand' => $s['grand'],
            'tanpa_akun' => $s['tanpa_akun'], 'luar_total' => $luar, 'jumlah_item' => $no,
            'divisi' => $division ? "{$division->kode} - {$division->nama}" : '-',
            'tanggal' => $req->created_at?->format('d/m/Y'),
            'acuan' => $acuan?->nomor,
            'banding' => $req->jenis === BudgetRequest::BULANAN ? $this->realization->forMonthly($req) : null,
        ];
    }

    /**
     * Tanda tangan format Excel: Disusun oleh (penyusun), Diperiksa oleh (tahap Akuntan), Disetujui oleh (tahap Owner final).
     * Label dari Desain Cetakan, bila ada, dipakai apa adanya. Tahap yang dilewati karena pengajuinya sendiri berperan itu diisi nama pengaju;
     * tahap yang dilewati karena tidak ada anggota berperan itu dibiarkan kosong untuk tanda tangan basah.
     *
     * @return list<array{label:string,nama:?string,tanggal:?string,catatan:?string}>
     */
    private function itemSignatures(BudgetRequest $req, $steps, array $nama, array $labels): array
    {
        $custom = array_values(array_filter(array_map('trim', array_map('strval', $labels)), fn ($v) => $v !== ''));
        if ($custom !== []) {
            return array_map(fn ($l) => ['label' => $l, 'nama' => null, 'tanggal' => null, 'catatan' => null], $custom);
        }

        $out = [['label' => 'Disusun oleh', 'nama' => $nama[$req->created_by] ?? null, 'tanggal' => $req->created_at?->format('d/m/Y'), 'catatan' => null]];
        foreach (['akuntan' => 'Diperiksa oleh', 'owner' => 'Disetujui oleh'] as $kode => $label) {
            $s = $steps->firstWhere('kode', $kode);
            $nm = null;
            $tgl = null;
            $cat = null;
            if ($s && $s->status === Step::DISETUJUI) {
                $nm = $nama[$s->keputusan_oleh] ?? null;
                $tgl = $s->keputusan_pada?->format('d/m/Y');
            } elseif ($s && $s->status === Step::DILEWATI && str_starts_with((string) $s->catatan, 'Diajukan oleh')) {
                // pengaju sendiri berperan di tahap ini; namanya baru dicetak setelah RAB final supaya tidak terkesan sudah disetujui
                if ($req->status === BudgetRequest::DISETUJUI) {
                    $nm = $nama[$req->diajukan_oleh] ?? null;
                    $tgl = $req->diputuskan_pada?->format('d/m/Y');
                } else {
                    $cat = 'Belum diputuskan';
                }
            } elseif ($s && $s->status === Step::DITOLAK) {
                $cat = 'Ditolak';
            } elseif ($s && $s->status === Step::MENUNGGU) {
                $cat = 'Belum diputuskan';
            }
            $out[] = ['label' => $label, 'nama' => $nm, 'tanggal' => $tgl, 'catatan' => $cat];
        }

        return $out;
    }

    /** @return array{rows:list<array>,bulan:array<int,string>,total_bulan:array<int,string>,total:string} matriks akun x bulan */
    private function matrix($lines, $akun): array
    {
        $per = [];
        $totalBulan = array_fill(1, 12, '0.0000');
        $total = '0.0000';
        foreach ($lines as $l) {
            $per[$l->account_id][$l->periode] = $l->nominal;
            $totalBulan[$l->periode] = bcadd($totalBulan[$l->periode], (string) $l->nominal, 4);
            $total = bcadd($total, (string) $l->nominal, 4);
        }
        $rows = [];
        foreach ($per as $accId => $bln) {
            $a = $akun->get($accId);
            $cells = [];
            $sum = '0.0000';
            for ($m = 1; $m <= 12; $m++) {
                $cells[$m] = isset($bln[$m]) ? (string) $bln[$m] : null;
                $sum = bcadd($sum, $cells[$m] ?? '0', 4);
            }
            $rows[] = ['kode' => $a?->kode ?? '?', 'nama' => $a?->nama ?? 'Akun tidak ditemukan', 'bulan' => $cells, 'total' => $sum];
        }
        usort($rows, fn($x, $y) => strcmp($x['kode'], $y['kode']));

        return ['rows' => $rows, 'total_bulan' => $totalBulan, 'total' => $total];
    }

    /** @return list<array{akun:string,periode:int,nominal:string,catatan:?string}> */
    private function list($lines, $akun): array
    {
        return $lines->map(fn($l) => [
            'akun' => ($akun->get($l->account_id)?->kode ?? '?') . ' - ' . ($akun->get($l->account_id)?->nama ?? 'Akun tidak ditemukan'),
            'kode' => $akun->get($l->account_id)?->kode ?? '?',
            'periode' => (int) $l->periode,
            'nominal' => (string) $l->nominal,
            'catatan' => $l->catatan,
        ])->sortBy([['kode', 'asc'], ['periode', 'asc']])->values()->all();
    }

    /** @return array{tone:string,teks:string} */
    private function banner(BudgetRequest $req): array
    {
        [$tone, $teks] = match ($req->status) {
            BudgetRequest::DISETUJUI => ['ok', 'DISETUJUI FINAL' . ($req->diterapkan_pada ? ' - diterapkan ke Anggaran ' . $req->diterapkan_pada->format('d/m/Y') : '')],
            BudgetRequest::MENUNGGU => ['warn', 'MENUNGGU PERSETUJUAN - bukan dokumen final'],
            BudgetRequest::DITOLAK => ['bad', 'DITOLAK' . ($req->alasan_tolak ? ': ' . $req->alasan_tolak : '')],
            default => ['off', 'DRAFT - belum diajukan'],
        };

        if ($req->isSuperseded()) {
            [$tone, $teks] = ['off', 'ARSIP - DISETUJUI, DIGANTIKAN OLEH REVISI (bukan acuan lagi)'];
        }
        if ((int) $req->revisi_ke > 0) {
            $teks .= ' | REVISI KE-' . (int) $req->revisi_ke;
        }

        return ['tone' => $tone, 'teks' => $teks];
    }

    /**
     * Desain Cetakan punya label tanda tangan: dipakai apa adanya (kolom nama dikosongkan untuk tanda tangan basah).
     * Tanpa label: Disusun oleh + tiap tahap persetujuan ronde terbaru, lengkap dengan nama dan tanggal bila sudah diputuskan.
     *
     * @return list<array{label:string,nama:?string,tanggal:?string,catatan:?string}>
     */
    private function signatures(BudgetRequest $req, $steps, array $nama, array $labels): array
    {
        $labels = array_values(array_filter(array_map('trim', array_map('strval', $labels)), fn($v) => $v !== ''));
        if ($labels !== []) {
            return array_map(fn($l) => ['label' => $l, 'nama' => null, 'tanggal' => null, 'catatan' => null], $labels);
        }

        $out = [['label' => 'Disusun oleh', 'nama' => $nama[$req->created_by] ?? null, 'tanggal' => $req->created_at?->format('d/m/Y'), 'catatan' => null]];
        foreach ($steps as $s) {
            $ok = $s->status === Step::DISETUJUI;
            $out[] = [
                'label' => $s->label,
                'nama' => $ok ? ($nama[$s->keputusan_oleh] ?? null) : null,
                'tanggal' => $ok ? $s->keputusan_pada?->format('d/m/Y') : null,
                'catatan' => match ($s->status) {
                    Step::DISETUJUI => 'Disetujui',
                    Step::DILEWATI => 'Dilewati',
                    Step::DITOLAK => 'Ditolak',
                    Step::BATAL => 'Dibatalkan',
                    default => 'Belum diputuskan',
                },
            ];
        }

        return $out;
    }
}
