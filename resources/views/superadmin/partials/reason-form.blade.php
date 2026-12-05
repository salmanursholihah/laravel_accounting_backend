{{-- Formulir aksi sensitif: alasan wajib. Props: $action, $label, $danger (opsional), $extra (slot isian tambahan) --}}
<details>
    <summary class="btn btn-sm {{ ($danger ?? false) ? 'btn-danger' : '' }}">{{ $label }}</summary>
    <form method="POST" action="{{ $action }}" class="row" onsubmit="return confirm('{{ $label }}? Aksi ini dicatat di log platform.')">
        @csrf
        {{ $extra ?? '' }}
        <div class="field"><label class="label">Alasan (wajib)</label><input name="alasan" class="input" required minlength="5" maxlength="500"></div>
        <button class="btn btn-sm {{ ($danger ?? false) ? 'btn-danger' : 'btn-brand' }}" type="submit">Jalankan</button>
    </form>
</details>
