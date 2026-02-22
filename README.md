# 🕌 Imsyak Bot - WhatsApp Bot Jadwal Sholat

Bot WhatsApp berbasis web untuk mengirimkan jadwal sholat dan imsak secara otomatis. Dibangun dengan **Baileys** (Node.js) untuk koneksi WhatsApp dan **PHP + TailwindCSS** untuk dashboard web.

## ✨ Fitur

- 📱 **Login via QR Code** - Scan langsung dari browser
- 🕌 **Jadwal Sholat Harian** - Data dari API Kementerian Agama RI
- 🌙 **Jadwal Imsak Bulanan** - Lengkap dengan waktu Subuh
- 📢 **Broadcast Otomatis** - Kirim jadwal ke grup WhatsApp terjadwal
- 👥 **Manajemen Grup** - Lihat semua grup bot
- 📋 **Activity Log** - Pantau semua aktivitas bot
- ⚙️ **Dashboard Lengkap** - UI modern glassmorphism dengan TailwindCSS
- 🔍 **Cari Kota** - Lebih dari 500 kota/kabupaten Indonesia

## 📁 Struktur Proyek

```
imsyak/
├── index.php          # Dashboard web utama
├── api.php            # API endpoint PHP
├── .htaccess          # Apache rewrite rules
├── data/
│   ├── config.json    # Konfigurasi bot
│   ├── status.json    # Status koneksi bot
│   ├── logs.json      # Log aktivitas
│   ├── groups.json    # Daftar grup
│   ├── schedules.json # Jadwal broadcast
│   ├── qr.txt         # QR code data
│   └── auth/          # Session Baileys
└── bot/
    ├── package.json   # NPM dependencies
    └── index.js       # Bot Node.js (Baileys)
```

## 🚀 Cara Instalasi

### 1. Requirements

- **PHP** >= 7.4 (dengan extension curl)
- **Node.js** >= 18
- **Web Server** (Apache/Nginx) atau XAMPP/Laragon

### 2. Setup Bot Node.js

```bash
cd bot
npm install
```

### 3. Jalankan Bot

```bash
node bot/index.js
```

### 4. Buka Dashboard

Buka di browser: `http://localhost/imsyak/`

### 5. Scan QR Code

- Masuk ke menu **QR Code**
- Scan QR menggunakan WhatsApp smartphone

## 💬 Perintah Bot

| Perintah | Deskripsi |
|----------|-----------|
| `!sholat [id_kota]` | Jadwal sholat hari ini |
| `!imsak [id_kota]` | Jadwal imsak bulan ini |
| `!kota <nama>` | Cari ID kota |
| `!hari [id_kota] [+/-hari]` | Jadwal hari tertentu |
| `!menu` | Tampilkan menu bantuan |

### Contoh Penggunaan

```
!sholat 1301       → Jadwal Jakarta hari ini
!sholat 1638       → Jadwal Surabaya hari ini
!imsak 1219        → Imsak bulan ini di Bandung
!kota bandung      → Cari kota Bandung
!hari 1301 +1      → Jadwal Jakarta besok
!hari 1301 -1      → Jadwal Jakarta kemarin
```

## 🏙️ ID Kota Populer

| ID | Kota |
|----|------|
| 1301 | Jakarta |
| 1638 | Surabaya |
| 1219 | Bandung |
| 1505 | Yogyakarta |
| 1433 | Kota Semarang |
| 1432 | Kota Salatiga |
| 1423 | Kab. Semarang |
| 1634 | Malang |
| 2622 | Makassar |
| 1709 | Denpasar |
| 1810 | Mataram |
| 0314 | Padang |

> Gunakan perintah `!kota <nama>` untuk mencari ID kota lainnya

## 🔧 Konfigurasi

Edit melalui **Dashboard → Pengaturan** atau langsung di `data/config.json`:

```json
{
  "prefix": "!",
  "ownerNumber": "628123456789",
  "autoReply": true,
  "broadcastDaily": false,
  "broadcastTime": "04:00",
  "defaultCity": "1301",
  "botName": "Imsyak Bot"
}
```

## 📡 Sumber Data

- **Jadwal Sholat**: [api.myquran.com](https://api.myquran.com) → Data dari [bimasislam.kemenag.go.id](https://bimasislam.kemenag.go.id)
- **WhatsApp**: [Baileys](https://github.com/WhiskeySockets/Baileys) by WhiskeySockets

## ⚠️ Catatan Penting

1. Bot menggunakan **WhatsApp Web protocol** - gunakan akun yang tidak aktif digunakan di hp
2. Pastikan folder `data/` **writable** oleh web server
3. Untuk produksi, gunakan **PM2** agar bot berjalan terus: `pm2 start bot/index.js --name imsyak-bot`
4. Jangan expose dashboard ke internet tanpa **password protection**

## 🛡️ Keamanan

- Folder `data/` dilindungi `.htaccess` dari akses langsung
- Gunakan password/auth jika deploy ke server publik

## 📜 License

MIT License - Free to use and modify
