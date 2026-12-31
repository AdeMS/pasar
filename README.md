# Pasar AdeMS

Modul [Dapur AdeMS](https://github.com/AdeMS/dapur) untuk mencatat **di mana membeli** (merchant dan cabangnya),
**apa yang dibeli** (produk, pembuat, merek, ukuran), dan **berapa harganya** (catatan harga bertanggal). Data Pasar
dipakai bersama oleh semua user di satu website, jadi daftar toko dan produk saling melengkapi.

Pasar dibuat untuk dipakai modul lain: [Uang AdeMS](https://www.adems.id) mencatat belanja dari merchant dan produk di
Pasar, dan kelak Kedai, Barbershop, dan Saham AdeMS memakai data usaha yang sama.

## Fitur

- **Merchant dan pembuat** dalam satu daftar usaha. Satu usaha bisa menjadi merchant (tempat membeli), pembuat
  (merek/manufaktur), atau keduanya, misalnya pabrik roti yang juga punya toko. Toko daring (online) ditandai sendiri.
- **Cabang** setiap merchant: nama cabang, alamat, kota (dengan saran kota bila
  [adems/dapur-user](https://github.com/AdeMS/dapur-user) mengatur sumber kota), dan **titik peta** yang boleh kosong.
  Titik dipilih dengan mengetuk peta atau tombol **Lokasi saya**, dan semua cabang tampil di peta halaman merchant.
  Cabang pertama bisa langsung diisi di jendela **Tambah Usaha** (bagian Lokasi, boleh kosong, hanya untuk merchant).
- **Cari tempat** di atas peta cabang: ketik nama tempat atau alamat lalu Enter, pilih hasilnya, maka titik dipasang dan
  alamat serta kota yang masih kosong ikut terisi. Tombol **Isi alamat dari titik** mengisi alamat dan kota dari titik
  yang ditandai (atau Lokasi saya). Isian yang diketik sendiri tidak ditimpa. Datanya dari OpenStreetMap lewat
  [adems/dunia](https://github.com/AdeMS/dunia); toko kecil sering belum ada, tetapi jalan dan tempat terkenal
  biasanya ketemu.
- **Produk** dengan **seri atau tipe** (boleh kosong; produk "ZXA10" seri "C300" tampil sebagai "ZXA10 C300"),
  pembuat, merek, **satuan** (buah, unit, pak, lusin, kg, gram, liter, ml, meter, cm, kWh), dan **ukuran
  kemasan**. Harga juga dihitung per satuan dasar, sehingga "minyak 2 liter Rp38.000" bisa dibandingkan dengan
  "minyak 1 liter Rp20.000" (Rp19.000 dan Rp20.000 per liter). Pembuat yang belum ada dibuat sendiri saat produk
  disimpan.
- **Produk menurut merchant**: setiap merchant punya daftar produk yang dijualnya. Saran produk di form lebih dulu
  menampilkan produk yang dijual merchant yang dipilih. Produk tercatat dijual di sebuah merchant saat harganya dicatat
  di sana, atau dicatat langsung dari halaman merchant atau produk.
- **Catatan harga manual**: harga yang dilihat di toko, brosur, atau iklan, tanpa membeli, lengkap dengan merchant,
  cabang, tanggal, dan catatan. Halaman produk menampilkan harga terakhir, termurah dan rata-rata 90 hari, dan harga
  per satuan dasar.
- **Harga dari pembelian sendiri** dihitung oleh Uang AdeMS (1.9 atau lebih baru) dari transaksi Anda dan hanya
  terlihat oleh Anda: kartu **Pembelian Anda** di halaman produk, ringkasan harga yang menggabung pembelian dan catatan
  manual, dan harga terakhir di daftar produk. Pasar sendiri tidak pernah menyimpan pembelian pribadi.
- **Gambar** merchant dan produk (logo toko, foto kemasan): diunggah dari halaman merchant atau produk (ketuk gambar di
  judul: Lihat, Ganti, Hapus). Gambar diperkecil di browser, lalu disimpan server sebagai WebP paling besar 512 piksel
  tanpa data EXIF. Tampil di daftar, halaman, dan saran isian.
- **Urutkan** daftar Merchant (nama, terbaru, paling banyak produk) dan Produk (nama, terbaru, paling banyak merchant).
- **Riwayat**: siapa menambah, mengubah, atau menghapus merchant, cabang, produk, dan harga.
- **Hak ubah**: semua user website boleh menambah. Mengubah dan menghapus hanya oleh yang menambahkannya dan admin
  website.

## Kebutuhan

- Dapur AdeMS 2.13 atau lebih baru (helper `rupiah()` dan `tanggal()`)
- [adems/dapur-dashboard](https://github.com/AdeMS/dapur-dashboard) 2.17 atau lebih baru (halaman dari modul lain),
  bersama [adems/dapur-user](https://github.com/AdeMS/dapur-user) dan
  [adems/dapur-database](https://github.com/AdeMS/dapur-database) (ikut terpasang otomatis)
- [adems/dunia](https://github.com/AdeMS/dunia) 1.2 (pencarian tempat di peta; ikut terpasang otomatis, butuh
  ekstensi PHP `curl`)
- [adems/dapur-aset](https://github.com/AdeMS/dapur-aset) 1.5 (CSS, JS, dan Leaflet Pasar dilayani lewat alamat
  `/aset/adems/pasar/...`)
- MySQL/MariaDB, PostgreSQL, atau SQLite

## Pemasangan

1. Tambahkan paket di `composer.local.json` milik inti Dapur, lalu jalankan `composer update adems/pasar`:

   ```json
   {
       "require": {
           "adems/pasar": "^1.0"
       }
   }
   ```

2. Aktifkan modul untuk website yang memakainya (sesudah dashboard), dari folder inti:

   ```bash
   php dapur modul aktifkan pasar --website=toko.contoh.com
   ```

   Perintah itu menulis `AdeMS\Pasar\ConfigProvider::class` ke daftar `'modul'` di `config/website.php` website
   tersebut. Pada instalasi satu website, cukup `php dapur modul aktifkan pasar`.

3. Buat tabel:

   ```bash
   php dapur pasang --website=toko.contoh.com
   ```

Menu **Merchant**, **Produk**, dan **Riwayat Pasar** muncul di kelompok "Pasar" pada menu samping dashboard website
itu.

### Memperbarui dari 1.3 ke 1.4

**Wajib** `php dapur pasang --website=<domain>`: kolom `seri` di `pasar_produk` (1 perubahan). Sebelum itu Pasar berjalan
seperti 1.3 tanpa isian Seri. Seri ikut dicari dan ditulis sesudah nama produk di daftar, saran, dan halaman produk.
Untuk modul lain: `Produk::$seri`, `Produk::judul()`, dan isian `seri` di `KelolaPasar::simpanProduk()`; isian yang tidak
dikirim saat mengubah tidak mengosongkan seri.

### Memperbarui dari 1.3.0 ke 1.3.1

Cabang merchant bisa ditambahkan dari form modul lain: `POST /merchant/<kode>` dengan `aksi=lokasi` dan `json=1` dijawab
`{kode, nama}`. Dipakai form transaksi Uang AdeMS 1.12.2. Tidak ada perubahan tabel.

### Memperbarui dari 1.2 ke 1.3

Jalankan `composer update adems/pasar adems/dunia` (Pasar kini membutuhkan adems/dunia 1.2), tanpa `php dapur pasang`.
Pencarian tempat memakai server Nominatim umum dan bisa diatur atau dimatikan lewat `'dunia' => ['tempat' => [...]]`
(lihat README adems/dunia).

Perubahan lain di 1.3:
- **Lokasi di Tambah Usaha**: merchant baru bisa langsung diberi cabang pertama (nama cabang, alamat, kota, titik peta).
  Kotak **Cari nama tempat atau alamat** memasang titik dan mengisi alamat serta kota yang masih kosong; **Isi alamat
  dari titik** melakukan hal yang sama dari titik yang ditandai. Isian yang Anda ketik sendiri tidak ditimpa.
- **Gambar di form Tambah/Ubah** merchant dan produk: isian Gambar paling atas; ketuk lingkaran gambar untuk menu Ambil
  foto, Pilih/Ganti gambar, dan Hapus gambar, sama seperti di halaman detail.
- **Ambil foto** (layar sentuh saja) langsung membuka kamera belakang, juga di menu gambar halaman detail.
- **Potong gambar**: dengan Dapur AdeMS 2.19 ke atas, gambar dibuka dulu di jendela Potong Gambar (Persegi atau Bebas);
  di inti yang lebih lama gambar dikirim utuh.

### Memperbarui dari 1.1 ke 1.2

Jalankan `composer update adems/pasar`, lalu `php dapur pasang --website=<domain>`: usaha dan produk mendapat kolom
`gambar`. Sebelum pasang, Pasar tetap berjalan; pilihan gambar belum tampil. Gambar disimpan di `data/upload/pasar`
folder inti (ubah lewat `'pasar' => ['folder_gambar' => '/path/ke/gambar-pasar']`); folder dibuat 2770 dan harus bisa
ditulis web server.

## Cara kerja

### Halaman lewat dashboard

Pasar tidak punya route sendiri. Halamannya didaftarkan ke dashboard lewat `'dashboard' => ['halaman' => ...]` di
`ConfigProvider`, sehingga ikut alamat dasar dashboard, wajib login, dan memakai tampilan website itu:

| Alamat | Isi |
|---|---|
| `/merchant` | daftar usaha (Merchant, Pembuat, Semua), cari, tambah |
| `/merchant/<kode>` | satu usaha: cabang dan peta, produk yang dijual, produk buatannya, riwayat |
| `/produk` | daftar produk, cari (nama, seri, merek, pembuat), `?merchant=<kode>`, tambah |
| `/produk/<kode>` | satu produk: ringkasan harga, catat harga, catatan harga, merchant yang menjual, riwayat |
| `/pasar/riwayat` | semua perubahan Pasar di website ini |
| `/pasar/saran` | saran isian (JSON) untuk form modul lain |
| `/pasar/tempat` | pencarian tempat (JSON): `?cari=<teks>` atau `?y=<lintang>&x=<bujur>` |
| `/pasar/gambar/<kode>` | gambar merchant atau produk (hanya untuk user yang login di website ini) |

Kode di alamat adalah 22 huruf/angka acak, bukan nomor urut. Data website lain tidak pernah terlihat.

### Dipakai modul lain

Form modul lain (misalnya Catat Transaksi di Uang AdeMS) memakai dua hal:

- **Saran**: `GET /pasar/saran?jenis=merchant&cari=mak`, `?jenis=produk&cari=min&merchant=<kode>` (produk yang dijual
  merchant itu lebih dulu, dengan `tersedia: true`), dan `?jenis=lokasi&merchant=<kode>` (cabang). Jawabannya
  `{"hasil": [...]}`.
- **Menambah tanpa pindah halaman**: `POST /merchant` dan `POST /produk` dengan `aksi=simpan`, `json=1`, dan token
  CSRF. Jawabannya `{"kode": ..., "nama": ...}` atau `{"galat": ...}` (422). Produk baru dengan isian `merchant`
  sekalian dicatat dijual di merchant itu.

Di kode PHP, layanan `AdeMS\Pasar\KelolaPasar` menyediakan semua aturan (`simpanUsaha`, `simpanProduk`,
`tandaiTersedia`, `catatHarga`, `saranProduk`, dan seterusnya), sehingga aturan isian sama di mana pun data ditambah.

Modul yang tahu pembelian user (Uang AdeMS) bisa mendaftarkan layanan bernama `AdeMS\Pasar\HargaPembelian`
(interface dengan `pembelian()` dan `terakhir()`); Pasar memakainya untuk kartu Pembelian Anda bila ada.

### Tabel

| Tabel | Isi |
|---|---|
| `pasar_usaha` | usaha: nama, merchant, pembuat, daring, situs, keterangan, gambar, `organisasi_id` (boleh kosong) |
| `pasar_lokasi` | cabang merchant: nama, alamat, kota, `kota_id`, lintang, bujur |
| `pasar_produk` | produk: nama, seri, `pembuat_id`, merek, satuan, ukuran, keterangan, gambar |
| `pasar_tersedia` | produk yang dijual merchant (pasangan usaha dan produk) |
| `pasar_harga` | catatan harga manual: produk, merchant, cabang, harga (sen), mata uang, tanggal, catatan |
| `pasar_riwayat` | perubahan: sasaran, peristiwa, keterangan, pelaku, waktu |

Semua tabel memakai awalan tabel Dapur (`'database' => ['awalan_tabel' => ...]`). Harga disimpan dalam **sen**
(bilangan bulat), sama dengan Uang AdeMS, agar tidak ada selisih pembulatan. `organisasi_id` menautkan usaha ke
organisasi [adems/dapur-organisasi](https://github.com/AdeMS/dapur-organisasi) tanpa foreign key, karena modul itu
pilihan; misalnya Barbershop AdeMS milik sebuah organisasi yang juga tercatat sebagai merchant.

### Peta

Peta memakai [Leaflet](https://leafletjs.com/) 1.9.4 (disertakan di `aset/vendor/leaflet`, lisensi BSD-2) dan ubin
[OpenStreetMap](https://www.openstreetmap.org/copyright). Halaman Dapur mengirim `Referrer-Policy: same-origin`,
sedangkan server ubin OSM menolak permintaan tanpa Referer; karena itu lapisan ubin memakai
`referrerPolicy: 'strict-origin-when-cross-origin'` (hanya asal website yang terkirim). Tombol **Lokasi saya** hanya
bekerja lewat HTTPS.

## Uji

```bash
composer install
composer test
```

## Lisensi

BSD 3-Clause. Lihat [LICENSE.md](LICENSE.md) dan [COPYRIGHT.md](COPYRIGHT.md).
