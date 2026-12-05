{{-- Kolom kontak bersama Pelanggan/Pemasok. Variabel: $row (array dari service, boleh kosong) --}}
<div class="grid2">
    <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" required />
    <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="190" required />
    <x-form.input name="telepon" label="Telepon" :value="$row['telepon'] ?? null" maxlength="40" />
    <x-form.input name="email" label="Email" type="email" :value="$row['email'] ?? null" maxlength="190" />
    <x-form.input name="kota" label="Kota" :value="$row['kota'] ?? null" maxlength="100" />
    <x-form.input name="npwp" label="NPWP" :value="$row['npwp'] ?? null" maxlength="25" />
    <x-form.input name="nik" label="NIK (16 digit)" :value="$row['nik'] ?? null" maxlength="16" inputmode="numeric" hint="Untuk pelanggan perorangan tanpa NPWP." />
    <x-form.input name="nama_kontak" label="Nama kontak/penanggung jawab" :value="$row['nama_kontak'] ?? null" maxlength="150" />
    <x-form.input name="ponsel" label="Ponsel" :value="$row['ponsel'] ?? null" maxlength="30" />
</div>
<x-form.textarea name="alamat" label="Alamat" :value="$row['alamat'] ?? null" />
