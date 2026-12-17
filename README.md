# StockPilot Backend

Backend PHP 8.2 untuk aplikasi StockPilot. PHP menjadi sumber utama perubahan data MySQL; aplikasi AI meminta data melalui endpoint dan usulan pembelian harus disetujui owner sebelum pembelian berstatus `approved`.

## Menjalankan di XAMPP

1. Nyalakan **Apache** dan **MySQL** di XAMPP.
2. Pastikan database `stockpilot_fnb` sudah berisi skema dari `stockpilot_fnb_schema.sql`.
3. Periksa `.env`: host `127.0.0.1`, port `3306`, nama database `stockpilot_fnb`, user dan password MySQL XAMPP.
4. Buka PowerShell di folder ini lalu jalankan:

   ```powershell
   php -S localhost:8000 index.php
   ```

5. Buka `http://localhost:8000/api/health`. Respons sukses memuat `database: ok`.

File `.env` berisi rahasia lokal dan tidak boleh dimasukkan ke Git. Jika membuat salinan proyek, salin `.env.example` menjadi `.env`, lalu isi `JWT_SECRET` dengan string acak panjang.

## Catatan tabel sesi kas

Model sesi kas membutuhkan `cash_sessions.id_cafe` dan status `pending_close`, seperti skema lengkap. Jika tabel yang sudah ada dibuat dari SQL awal tanpa `id_cafe`, periksa struktur tabel di phpMyAdmin. Jalankan `database/migrations/001_align_cash_sessions.sql` **satu kali saja**, hanya jika kolom `id_cafe` belum ada. Migrasi ini mempertahankan sesi yang sudah ada dengan mengisi kafe dari akun kasir. Jangan jalankan ulang setelah kolom dibuat.

## Autentikasi

Semua endpoint selain health, register, dan login membutuhkan header:

```text
Authorization: Bearer <token>
```

Format respons sukses adalah `{ "success": true, "data": ... }`; kegagalan adalah `{ "success": false, "error": ... }`.

## Endpoint

Base URL lokal: `http://localhost:8000/api`

| Fitur | Metode dan path | Akses |
|---|---|---|
| Status backend/database | `GET /health` | Publik |
| Registrasi owner dan kafe | `POST /auth/register` | Publik |
| Login | `POST /auth/login` | Publik |
| Profil | `GET /auth/profile` | Login |
| Kelola kasir | `GET, POST /users`; `PATCH /users/{id}` | Owner |
| Kategori, menu, varian, bahan, resep | Lihat `docs/API_DOCUMENTATION.md` | Owner |
| Penyesuaian stok | `POST /ingredients/{id}/adjustments` | Owner |
| Buka/lihat/tutup sesi kas | `/cash/sessions/*` | Owner/kasir |
| Penjualan manual | `POST /sales` | Owner/kasir |
| Supplier dan usulan pembelian | `/suppliers`, `/purchases*` | Sesuai dokumen API |
| Pengeluaran dan laporan | `/expenses*`, `/reports/*` | Owner |
| Human-in-the-loop | `/approvals/*` | Owner |
| AI runs dan data tools | `/agent/*` | Owner/kasir |

Contoh login:

```json
{"email":"owner@example.com","password":"password-rahasia"}
```

Token dari `data.token` dipakai untuk permintaan berikutnya. Jangan kirim token atau kata sandi ke repositori atau tangkapan layar publik.

## Catatan integrasi AI

Layanan Python/FastAPI tersedia di `ai-agent/`. Untuk menyalakannya di terminal PowerShell kedua:

```powershell
cd ai-agent
py -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
Copy-Item .env.example .env
# Isi salah satu atau beberapa API key provider pada ai-agent/.env
uvicorn app.main:app --host 127.0.0.1 --port 8001
```

React mengirim `POST http://localhost:8001/chat` dengan bearer token login PHP dan body `{ "message":"Bahan apa yang stoknya menipis?", "history":[] }`. Gemini dicoba lebih dulu, lalu Groq dan OpenRouter sebagai fallback selama key provider tersedia. Model dapat diubah lewat `.env`.

Endpoint `/agent/tools/*` memberikan data baca-saja untuk analisis; `/purchases/drafts` membuat usulan yang menunggu approval owner; `/approvals/{id}/approve` adalah batas persetujuan manusia. Backend PHP tidak menerima API key LLM dari browser.
