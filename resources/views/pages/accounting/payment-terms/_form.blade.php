{{-- Dipakai create dan edit. Variabel: $term (PaymentTerm), $action, $method ('POST'|'PUT'), $isEdit --}}
<form method="POST" action="{{ $action }}" class="card">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <x-form.input name="nama" label="Nama" :value="$term->nama" maxlength="80" required />
    <div class="grid2">
        <x-form.input name="jumlah_hari" label="Jatuh tempo (hari)" type="number" :value="$term->jumlah_hari" min="0" max="3650" required />
        <div></div>
        <x-form.input name="diskon_persen" label="Diskon pelunasan (%)" type="number" step="0.0001" min="0" max="100"
                      :value="(float) $term->diskon_persen" hint="Kosongkan bila tanpa diskon." />
        <x-form.input name="diskon_hari" label="Hari diskon" type="number" min="0" max="3650" :value="$term->diskon_hari"
                      hint="Wajib bila ada diskon; tidak boleh melebihi jatuh tempo." />
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$term->is_aktif" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.accounting.payment-terms.index') }}" class="btn">Batal</a>
    </div>
</form>
