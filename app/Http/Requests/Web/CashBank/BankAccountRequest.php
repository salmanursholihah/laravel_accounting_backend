<?php

namespace App\Http\Requests\Web\CashBank;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan rekening kas/bank dari formulir Web.
 * Tambah: pilih akun Kas/Bank yang ada (account_id) ATAU isi akun baru (akun_baru_kode + akun_baru_nama).
 * Ubah: hanya data rekening dan status; akun tidak bisa diganti.
 */
class BankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'account_id' => $create ? ['nullable', 'integer', 'required_without:akun_baru_kode'] : ['prohibited'],
            'akun_baru_kode' => $create ? ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z\-.]+$/', 'required_without:account_id'] : ['prohibited'],
            'akun_baru_nama' => $create ? ['nullable', 'string', 'max:190', 'required_with:akun_baru_kode'] : ['prohibited'],
            'akun_baru_parent_id' => $create ? ['nullable', 'integer'] : ['prohibited'],
            'nama_bank' => ['nullable', 'string', 'max:100'],
            'no_rekening' => ['nullable', 'string', 'max:50'],
            'atas_nama' => ['nullable', 'string', 'max:150'],
            'is_kas' => ['sometimes', 'boolean'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['account_id' => 'akun', 'akun_baru_kode' => 'kode akun baru', 'akun_baru_nama' => 'nama akun baru', 'akun_baru_parent_id' => 'induk akun baru'];
    }

    /** Data untuk BankAccountService::create — akun yang ada diutamakan bila keduanya diisi. */
    public function createData(): array
    {
        $data = $this->safe()->only(['nama_bank', 'no_rekening', 'atas_nama', 'is_kas']);
        if ($this->filled('account_id')) {
            $data['account_id'] = (int) $this->input('account_id');
        } else {
            $data['akun_baru'] = ['kode' => $this->input('akun_baru_kode'), 'nama' => $this->input('akun_baru_nama'), 'parent_id' => $this->filled('akun_baru_parent_id') ? (int) $this->input('akun_baru_parent_id') : null];
        }

        return $data;
    }
}
