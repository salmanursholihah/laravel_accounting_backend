/* Langkah 8a: Kontak (kontak), Karyawan (karyawan), Gaji/Tunjangan (gaji_tunjangan) lewat mesin master (master.js, dimuat lebih dulu).
   Backend: app/Modules/Hr. Daftar karyawan hanya memuat isian inti (tanpa alamat/telepon/email/NPWP/komponen), jadi layar ini TIDAK menampilkan
   isian itu; kalau ditampilkan kosong lalu disimpan, server akan mengosongkan datanya. Kontak karyawan diubah di layar Kontak. */
const HR_TIPE = [["tunjangan", "Tunjangan"], ["pph21", "PPh 21"], ["bpjs", "BPJS"], ["potongan_lain", "Potongan lain"]];
const HR_PERAN = p => p ? ["pelanggan", "pemasok", "karyawan"].filter(k => p[k]).map(k => k[0].toUpperCase() + k.slice(1)).join(", ") : "";
const HR_MASTERS = {
  kontak: {
    path: "/contacts", noun: "kontak", paged: true, toggle: true, deletable: false,
    cols: [{ key: "kode", label: "Kode" }, { key: "nama", label: "Nama" }, { key: "kota", label: "Kota" }, { key: "peran", label: "Peran", fmt: v => esc(HR_PERAN(v)) || "-" }],
    fields: KONTAK,
    note: "Kontak adalah data induk pelanggan, pemasok, dan karyawan. Peran diatur dari layar masing-masing, bukan di sini. Kontak tidak dihapus, cukup dinonaktifkan.",
  },
  karyawan: {
    path: "/employees", noun: "karyawan", paged: true, toggle: false, deletable: false,
    statusFilter: { param: "status", on: "aktif", off: "nonaktif" },
    cols: [{ key: "kode", label: "Kode" }, { key: "nama", label: "Nama" }, { key: "jabatan", label: "Jabatan" },
      { key: "gaji_pokok", label: "Gaji pokok", num: true, fmt: v => rp(+v || 0) }, { key: "status", label: "Status", fmt: v => v === "nonaktif" ? "Nonaktif" : "Aktif" }],
    fields: [
      { key: "kode", label: "Kode", req: true }, { key: "nama", label: "Nama", req: true },
      { key: "nik", label: "NIK", nullable: true }, { key: "jabatan", label: "Jabatan", nullable: true }, { key: "departemen", label: "Departemen", nullable: true },
      { key: "tanggal_masuk", label: "Tanggal masuk", type: "date", nullable: true },
      { key: "gaji_pokok", label: "Gaji pokok (Rp)", type: "num", min: 0, def: "0" },
      { key: "status", label: "Status", opts: [["aktif", "Aktif"], ["nonaktif", "Nonaktif"]], req: true, def: "aktif" },
    ],
    note: "Alamat, telepon, email, dan NPWP karyawan diubah di layar Kontak. Komponen gaji tetap per karyawan belum ada di layar ini.",
  },
  gaji_tunjangan: {
    path: "/salary-components", noun: "komponen gaji", paged: false, toggle: true, deletable: true,
    cols: [{ key: "kode", label: "Kode" }, { key: "nama", label: "Nama" },
      { key: "tipe", label: "Tipe", fmt: v => esc((HR_TIPE.find(t => t[0] === v) || [0, v || ""])[1]) }, { key: "kena_pajak", label: "Kena pajak", fmt: v => v ? "Ya" : "Tidak" }],
    fields: [
      { key: "kode", label: "Kode", req: true }, { key: "nama", label: "Nama", req: true },
      { key: "tipe", label: "Tipe", opts: HR_TIPE, req: true, def: "tunjangan" },
      { key: "akun_id", label: "Akun", type: "int", nullable: true, ref: { path: "/accounts?postable=1", label: a => (a.kode ? a.kode + " " : "") + a.nama, filter: a => !a.is_header && a.is_aktif !== false } },
      { key: "kena_pajak", label: "Kena pajak", type: "bool", def: false },
    ],
    note: "Tunjangan dan potongan lain wajib punya akun (beban untuk tunjangan; kewajiban atau aset untuk potongan). PPh 21 dan BPJS memakai akun sistem bila akun dikosongkan. Tipe tidak bisa diubah setelah dipakai.",
  },
};
Object.keys(HR_MASTERS).forEach(slug => { MASTERS[slug] = HR_MASTERS[slug]; SCREENS[slug] = masterScreen(HR_MASTERS[slug]); });
