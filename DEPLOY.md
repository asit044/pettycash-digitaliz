# Checklist Deploy — Petty Cash Digitaliz

Jalankan dari atas ke bawah saat memasang aplikasi di server.

## 1. Kode dan dependensi

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

## 2. File `.env` di server

Salin dari `.env.example`, lalu pastikan:

| Kunci | Nilai di server | Kenapa |
| --- | --- | --- |
| `APP_ENV` | `production` | Mematikan fitur khusus pengembangan; `DemoSeeder` menolak berjalan |
| `APP_DEBUG` | `false` | Jika `true`, halaman error menampilkan isi kode dan `.env` ke pengguna |
| `APP_URL` | alamat aplikasi, mis. `https://pettycash.digitaliz.id` | Dipakai untuk tautan dan berkas |
| `APP_KEY` | hasil `php artisan key:generate` | Wajib untuk enkripsi sesi |
| `DB_*` | kredensial MySQL server | |
| `LOG_LEVEL` | `warning` | Log tidak membengkak |
| `FONNTE_TOKEN` | token dari akun Fonnte | Tanpa ini notifikasi WhatsApp hanya dicatat di log |
| `GOOGLE_SERVICE_ACCOUNT_JSON` | path absolut file JSON service account | Tanpa ini berkas hanya disimpan di server |
| `DRIVE_ROOT_FOLDER_ID` | ID folder Drive kantor yang sudah dibagikan ke email service account | Service account tidak punya kuota penyimpanan sendiri |

## 3. Basis data dan cache

```bash
php artisan migrate --force
php artisan db:seed --force          # akun Admin/Finance/Head, kode anggaran, pengaturan awal
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jangan jalankan `DemoSeeder` di server. Setelah seeding, segera ganti password ketiga akun awal
(default `password`) lewat menu **Pengguna**.

## 4. Akun dan password

- Akun karyawan dibuat Admin di menu **Pengguna**, atau karyawan mendaftar sendiri sebagai Pengaju.
- Aplikasi tidak mengirim email. Pengguna yang lupa password menghubungi Admin, lalu Admin
  mengisi **Reset password** di menu Pengguna. Pengguna itu otomatis keluar dari semua perangkat.

## 5. Uji coba sebelum dipakai

- [ ] Login sebagai Admin, Finance, dan Head berhasil
- [ ] Ajukan satu pengajuan uji, lalu cek WhatsApp masuk ke Admin
- [ ] Cek folder pengajuan muncul di Google Drive
- [ ] Approve → WhatsApp masuk ke Finance dan Pengaju
- [ ] Finance unggah bukti → status Selesai, WhatsApp masuk ke Pengaju
- [ ] Ekspor PDF memuat blok "Mengetahui" dengan nama yang benar
- [ ] Menu **Pengaturan → Log Notifikasi WhatsApp** menunjukkan status "terkirim"
