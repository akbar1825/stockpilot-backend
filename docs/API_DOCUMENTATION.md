# StockPilot API (draft integrasi frontend)

Base lokal: `http://localhost:8000/api`. Kirim dan terima JSON. Setelah login, sertakan `Authorization: Bearer <token>`.

## Auth dan pengguna

- `POST /auth/register`: `{ "nama":"Akbar", "email":"owner@example.com", "password":"minimal8karakter", "nama_cafe":"Kafe" }`
- `POST /auth/login`: `{ "email":"owner@example.com", "password":"..." }`; token ada di `data.token`.
- `GET /auth/profile`
- Owner: `GET /users`, `POST /users` dengan nama/email/password, `PATCH /users/{id}` dengan `{ "is_active": true }`.

## Menu dan bahan (owner)

- `GET, POST /categories`; create `{ "nama_category":"Minuman" }`; `PATCH /categories/{id}`; `DELETE /categories/{id}`.
- `GET, POST /menus`; create `{ "id_category":1, "nama_menu":"Kopi susu" }`; `PATCH /menus/{id}`.
- `GET, POST /menus/{id_menu}/variants`; create `{ "nama_variant":"Reguler", "harga":18000 }`; `PATCH /variants/{id}`.
- `GET, POST /ingredients`; create `{ "nama_bahan":"Biji kopi", "satuan":"gram", "minimum_stok":500, "harga_rata2":150 }`; `PATCH /ingredients/{id}`.
- `POST /ingredients/{id}/adjustments`: `{ "jumlah":100, "alasan":"Stok awal" }` untuk menambah; angka negatif untuk mengurangi.
- `GET /recipes/{id_variant}`; `PUT /recipes/{id_variant}` dengan `{ "items":[{"id_ingredient":1,"jumlah_pemakaian":18}] }`.

## Kasir dan penjualan

- `POST /cash/sessions/open`: `{ "saldo_awal":100000 }`.
- `GET /cash/sessions/current`.
- `POST /sales`: `{ "items":[{"id_variant":1,"jumlah":2}], "diskon":0, "metode_bayar":"cash" }`. Harga diambil dari database dan stok resep dipotong atomik.
- `GET /sales?from=YYYY-MM-DD&to=YYYY-MM-DD` (filter tanggal opsional; maksimal 500 transaksi); `GET /sales/{id}` untuk detail item dan pembayaran.
- `POST /cash/sessions/request-close`: `{ "counts":[{"nominal":50000,"jumlah_lembar":2},{"nominal":10000,"jumlah_lembar":1}] }`. Status menunggu persetujuan owner.

## Pembelian, persetujuan, pengeluaran

- Owner/kasir dapat `GET /suppliers`; owner `POST /suppliers` dengan `{ "nama_supplier":"Pemasok A", "kontak":"08..." }`.
- Owner/kasir dapat `GET /purchases` dan `POST /purchases/drafts` dengan `{ "id_supplier":1, "items":[{"id_ingredient":1,"jumlah":1000,"harga_satuan":150}], "id_run":1, "idempotency_key":"run-1-po-1" }`. `id_run` dan `idempotency_key` opsional. Draft selalu menunggu persetujuan.
- Owner memeriksa `GET /approvals/pending`, lalu memproses `POST /approvals/{id}/approve` atau `/reject`, opsional `{ "catatan":"..." }`.
- Setelah barang datang, owner memanggil `POST /purchases/{id}/receive`; stok dan harga rata-rata diperbarui.
- Owner: `GET, POST /expense-categories`; create `{ "nama_category":"Listrik" }`.
- Owner: `GET /expenses?from=2026-12-01&to=2026-12-31`; `POST /expenses` dengan `{ "id_category":1, "jumlah":250000, "metode_bayar":"transfer", "keterangan":"Tagihan listrik", "tanggal":"2026-12-15" }`.

## Laporan dan AI

- Layanan chat Python berjalan pada `http://localhost:8001`; `POST /chat` dengan header bearer token PHP dan body `{ "message":"Bahan apa yang perlu dibeli?", "history":[] }`. Jawaban memuat `run_id`, status, provider, dan teks `answer`.
- Owner: `GET /reports/summary?from=YYYY-MM-DD&to=YYYY-MM-DD`, `GET /reports/sales?from=...&to=...`, `GET /reports/stock`.
- Owner/kasir: `POST /agent/runs` dengan `{ "prompt":"Bahan apa yang perlu dibeli?" }`; simpan `data.id_run`.
- AI/backend: `GET /agent/tools/stock-summary`; `GET /agent/tools/sales-summary?from=...&to=...`.
- Catat tool call dengan `POST /agent/runs/{id}/logs`: `{ "nama_tool":"stock_summary", "input":{}, "output":{}, "status":"success" }`.
- Selesaikan run dengan `POST /agent/runs/{id}/complete`: `{ "status":"completed", "hasil":"..." }`; gunakan `waiting_approval` jika masih ada usulan yang menunggu owner.
- Riwayat: `GET /agent/runs/{id}`.

## Batas izin

Semua query bisnis disaring berdasarkan `id_cafe` pada token login. AI dapat membaca ringkasan dan membuat draft pembelian; perubahan stok karena penerimaan pembelian hanya dilakukan setelah owner menyetujui dan barang diterima. Backend ini tidak menggantikan layar chat LLM Python atau UI React.
