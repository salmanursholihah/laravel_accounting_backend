<div class="field"><label class="label">Pemilik baru (anggota aktif)</label>
    <select name="pemilik_baru" class="input" required>
        @foreach ($members->where('status', 'active') as $m)<option value="{{ $m->user?->public_id }}">{{ $m->user?->name }} ({{ $m->role?->nama }})</option>@endforeach
    </select></div>
