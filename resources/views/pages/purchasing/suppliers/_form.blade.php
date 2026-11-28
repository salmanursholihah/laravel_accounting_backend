{{-- Variabel: $row (array), $categories, $terms, $action, $method ('POST'|'PUT'), $isEdit --}}
<form method="POST" action="{{ $action }}" class="card">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    @include('pages.partials._form_errors')

    @include('pages.partials._contact_fields', ['row' => $row])
    <div class="grid2">
        <x-form.select name="supplier_category_id" label="Kategori" :options="$categories" :value="$row['supplier_category_id'] ?? null" placeholder="— Tanpa kategori —" />
        <x-form.select name="payment_term_id" label="Syarat pembayaran" :options="$terms" :value="$row['payment_term_id'] ?? null" placeholder="— Tunai / tanpa syarat —" />
        <x-form.input name="no_rekening" label="Nomor rekening" :value="$row['no_rekening'] ?? null" maxlength="60" />
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$row['is_aktif'] ?? true" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.purchasing.suppliers.index') }}" class="btn">Batal</a>
    </div>
</form>
