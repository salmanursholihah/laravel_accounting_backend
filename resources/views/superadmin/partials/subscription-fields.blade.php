<div class="field"><label class="label">Paket</label><select name="plan_id" class="input" required>@foreach ($plans as $p)@if ($p->is_active)<option value="{{ $p->id }}">{{ $p->nama }}</option>@endif @endforeach</select></div>
<div class="field"><label class="label">Mode</label><select name="mode" class="input"><option value="active">Aktif</option><option value="trial">Trial</option></select></div>
<div class="field"><label class="label">Mulai</label><input type="date" name="mulai" class="input"></div>
<div class="field"><label class="label">Berakhir (kosong = ikut aturan paket)</label><input type="date" name="berakhir" class="input"></div>
