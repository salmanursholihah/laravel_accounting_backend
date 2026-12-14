{{-- Satu blok item di luar RAB. Param: $i (indeks atau __i__), $v (nilai awal), $bisaIsiAkun, $akun --}}
@php $g = fn ($k) => $v[$k] ?? ''; @endphp
<div class="it" data-extra>
    <div class="it-h"><b>Item di luar RAB</b><small>Kosongkan semua isian bila tidak dipakai.</small></div>
    <input type="hidden" name="items[{{ $i }}][id]" value="{{ $g('id') }}">
    <div class="it-g">
        <label class="it-f"><span>Kategori</span><input class="input" name="items[{{ $i }}][kategori]" value="{{ $g('kategori') }}" list="kat-list" maxlength="100"></label>
        <label class="it-f"><span>Uraian item</span><input class="input" name="items[{{ $i }}][uraian]" value="{{ $g('uraian') }}" maxlength="255"></label>
        <label class="it-f"><span>Volume</span><input class="input" name="items[{{ $i }}][volume]" value="{{ $g('volume') !== '' ? $g('volume') : '1' }}" inputmode="decimal"></label>
        <label class="it-f"><span>Satuan</span><input class="input" name="items[{{ $i }}][satuan]" value="{{ $g('satuan') }}" maxlength="30"></label>
        <label class="it-f"><span>Harga satuan (Rp)</span><input class="input" name="items[{{ $i }}][harga_satuan]" value="{{ $g('harga_satuan') }}" inputmode="decimal"></label>
    </div>
    <label class="it-f wide"><span>Spesifikasi (satu butir per baris)</span><textarea class="input" name="items[{{ $i }}][spesifikasi]" rows="2" maxlength="4000">{{ $g('spesifikasi') }}</textarea></label>
    <div class="it-g">
        <label class="it-f"><span>Sumber harga / keterangan</span><input class="input" name="items[{{ $i }}][sumber_harga]" value="{{ $g('sumber_harga') }}" maxlength="500"></label>
        <label class="it-f"><span>Dibeli online (*)</span><input type="checkbox" name="items[{{ $i }}][is_online]" value="1" @checked(in_array((string) $g('is_online'), ['1', 'true', 'on'], true))></label>
        @if ($bisaIsiAkun)
            <label class="it-f"><span>Kode akun</span>
                <select class="input" name="items[{{ $i }}][account_id]">
                    <option value="">— pilih akun —</option>
                    @foreach ($akun as $aid => $t)<option value="{{ $aid }}" @selected((string) $g('account_id') === (string) $aid)>{{ $t }}</option>@endforeach
                </select>
            </label>
            @php $jenisOpsi = \App\Services\Ledger\Budgets\BudgetPlanService::JENIS_PENGELUARAN; $jl = (string) $g('jenis_pengeluaran'); @endphp
            <label class="it-f"><span>Jenis pengeluaran</span>
                <select class="input" name="items[{{ $i }}][jenis_pengeluaran]">
                    <option value="">— pilih jenis —</option>
                    @foreach ($jenisOpsi as $j)<option value="{{ $j }}" @selected($jl === $j)>{{ $j }}</option>@endforeach
                    @if ($jl !== '' && ! in_array($jl, $jenisOpsi, true))<option value="{{ $jl }}" selected>{{ $jl }}</option>@endif
                </select>
            </label>
        @endif
    </div>
</div>
