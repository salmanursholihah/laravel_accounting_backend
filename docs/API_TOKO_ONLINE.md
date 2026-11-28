# API pesanan toko online (SmartLink e-Commerce, B18)

Dipakai oleh toko online sendiri (mis. Nexora) untuk mengirim pesanan ke aplikasi akuntansi. Setiap pesanan menjadi **Pesanan Penjualan (Open)** atas pelanggan bawaan koneksi.

## Menyiapkan
1. Panel -> Penjualan -> e-Commerce -> **+ Koneksi toko**. Pilih pelanggan bawaan (buat dulu pelanggan "Pelanggan Toko Online").
2. Salin **kunci API** yang tampil sekali, bentuknya `12.AbCd...` Simpan di `.env` server toko. Hanya hash-nya yang disimpan di sini. Hilang = terbitkan kunci baru (kunci lama langsung mati).

## Endpoint
`POST {APP_URL}/api/v1/store/orders`  
Header: `X-Store-Key: <kunci>` (atau `Authorization: Bearer <kunci>`), `Content-Type: application/json`

```json
{
  "order_id": "TO-1001",
  "tanggal": "2026-11-27",
  "pembeli": "Budi",
  "telepon": "0812xxxx",
  "catatan": "Kirim sore",
  "items": [ { "kode": "BRS-5", "qty": "2", "harga": "65000" } ]
}
```
- `order_id` wajib, unik per toko. Mengirim ulang order_id yang sama **tidak** membuat pesanan ganda (HTTP 200, `created:false`).
- `items[].kode` harus sama dengan kode di Barang & Jasa. `harga` boleh kosong (memakai harga jual barang). `qty` dan `harga` berupa angka, desimal pakai titik.
- Harga dianggap belum termasuk pajak; PPN mengikuti kode pajak jual pada barang.

## Respons
| HTTP | Arti |
|---|---|
| 201 | Pesanan dibuat: `{"data":{"created":true,"sales_order_id":7,"nomor":"SO-0007","status":"open"}}` |
| 200 | order_id sudah pernah masuk: `created:false`, data pesanan yang sama |
| 401 | Kunci salah atau koneksi nonaktif |
| 422 | Data tidak valid, mis. kode barang tidak dikenal: `{"message":"...","errors":{"items.0.kode":["..."]}}` |

`status` bisa `draft` bila periode akuntansi terkunci; pesanan tetap tersimpan untuk ditinjau.

## Contoh curl
```bash
curl -X POST "$APP_URL/api/v1/store/orders" \
  -H "X-Store-Key: $STORE_KEY" -H "Content-Type: application/json" \
  -d '{"order_id":"TO-1001","tanggal":"2026-11-27","items":[{"kode":"BRS-5","qty":"2"}]}'
```

## Contoh Laravel (di sisi toko)
```php
Http::withHeaders(['X-Store-Key' => config('services.akuntansi.key')])
    ->acceptJson()->retry(3, 500)
    ->post(config('services.akuntansi.url') . '/api/v1/store/orders', $payload)
    ->throw();
```
Karena idempoten, aman memakai retry.

## Impor CSV (tanpa API)
Panel -> e-Commerce -> **Impor CSV**. Judul kolom: `order_id,tanggal,kode_barang,qty,harga,pembeli,telepon,catatan`. Pemisah koma atau titik koma; baris dengan order_id sama digabung.
