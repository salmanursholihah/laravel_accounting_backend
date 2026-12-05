<div class="field"><label class="label">Jenis</label><select name="jenis" class="input"><option value="pengumuman" @selected($v['jenis'] === 'pengumuman')>Pengumuman</option><option value="pemeliharaan" @selected($v['jenis'] === 'pemeliharaan')>Pemeliharaan</option></select></div>
<div class="field"><label class="label">Tingkat</label><select name="tingkat" class="input">@foreach (['info', 'peringatan', 'penting'] as $t)<option value="{{ $t }}" @selected($v['tingkat'] === $t)>{{ $t }}</option>@endforeach</select></div>
<div class="field"><label class="label">Judul</label><input name="judul" class="input" required maxlength="150" value="{{ $v['judul'] }}"></div>
<div class="field"><label class="label">Isi (teks biasa)</label><input name="isi" class="input" required maxlength="2000" value="{{ $v['isi'] }}"></div>
<div class="field"><label class="label">Tampil mulai</label><input name="tampil_mulai" type="datetime-local" class="input" required value="{{ $v['tampil_mulai'] }}"></div>
<div class="field"><label class="label">Tampil sampai</label><input name="tampil_sampai" type="datetime-local" class="input" value="{{ $v['tampil_sampai'] }}"></div>
<div class="field"><label class="label">Jadwal pemeliharaan mulai</label><input name="jadwal_mulai" type="datetime-local" class="input" value="{{ $v['jadwal_mulai'] }}"></div>
<div class="field"><label class="label">Jadwal pemeliharaan selesai</label><input name="jadwal_selesai" type="datetime-local" class="input" value="{{ $v['jadwal_selesai'] }}"></div>
