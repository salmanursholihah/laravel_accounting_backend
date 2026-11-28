<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Web\Crud\CrudWebController;
use App\Models\Account;
use App\Models\Budget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Anggaran: satu baris per nama, tahun, akun laba rugi, dan bulan. Monitor Anggaran membandingkannya dengan jurnal. */
class BudgetController extends CrudWebController
{
    public const BULAN = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

    public const TIPE_AKUN = ['revenue', 'cogs', 'expense', 'other_income', 'other_expense'];

    protected function model(): string { return Budget::class; }

    protected function fitur(): string { return 'anggaran'; }

    protected function doc(): string { return 'budget'; }

    protected function routeBase(): string { return 'web.ledger.budgets'; }

    protected function judul(): string { return 'Anggaran'; }

    protected function defaults(): array { return ['tahun' => (int) now()->year, 'is_aktif' => true]; }

    protected function options(): array
    {
        return [
            'akun' => Account::query()->where('is_header', false)->whereIn('tipe', self::TIPE_AKUN)->orderBy('kode')->get()
                ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all(),
            'bulan' => self::BULAN,
        ];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'nama', 'label' => 'Nama anggaran', 'type' => 'text', 'required' => true, 'maxlength' => 150],
            ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number', 'required' => true, 'min' => 2000, 'max' => 2100, 'step' => 1],
            ['name' => 'account_id', 'label' => 'Akun', 'type' => 'select', 'options' => 'akun', 'required' => true, 'hint' => 'Akun laba rugi (pendapatan, HPP, beban).'],
            ['name' => 'periode', 'label' => 'Periode (bulan)', 'type' => 'select', 'options' => 'bulan', 'required' => true],
            ['name' => 'nominal', 'label' => 'Nominal', 'type' => 'number', 'required' => true, 'min' => 0, 'step' => '0.0001'],
        ];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'nama', 'label' => 'Nama'],
            ['key' => 'tahun', 'label' => 'Tahun'],
            ['key' => 'account_id', 'label' => 'Akun', 'type' => 'opt', 'options' => 'akun'],
            ['key' => 'periode', 'label' => 'Periode', 'type' => 'opt', 'options' => 'bulan'],
            ['key' => 'nominal', 'label' => 'Nominal', 'type' => 'money'],
        ];
    }

    protected function filterFields(): array
    {
        return [
            ['name' => 'nama', 'label' => 'Nama anggaran', 'type' => 'text'],
            ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number'],
        ];
    }

    protected function applyFilters(Builder $q, Request $request): void
    {
        if ($request->filled('nama')) {
            $q->where('nama', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->input('nama')) . '%');
        }
        if ($request->filled('tahun')) {
            $q->where('tahun', (int) $request->input('tahun'));
        }
    }

    protected function orderBy(Builder $q): void
    {
        $q->orderByDesc('tahun')->orderBy('nama')->orderBy('account_id')->orderBy('periode');
    }

    protected function rules(?int $id): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'account_id' => ['required', 'integer', Rule::in(array_keys($this->options()['akun']))],
            'periode' => ['required', 'integer', 'between:1,12'],
            'nominal' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    protected function check(array $d, ?int $id): ?array
    {
        $ada = Budget::query()->where('nama', $d['nama'])->where('tahun', (int) $d['tahun'])
            ->where('account_id', (int) $d['account_id'])->where('periode', (int) $d['periode'])
            ->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();

        return $ada ? ['form' => 'Baris anggaran dengan nama, tahun, akun, dan periode yang sama sudah ada.'] : null;
    }
}
