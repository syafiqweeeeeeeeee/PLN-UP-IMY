# Laporan Analisis Fitur — Portal PLTU Indramayu

**Tanggal analisis:** 12 November 2026  
**Objek analisis:** Aplikasi web Portal Internal UP PLTU Indramayu (Laravel 12)  
**Sumber utama:** `routes/web.php`, controller, model, middleware, service, view Blade, serta dokumen `README.md` dan `DEVELOPER_GUIDE.md`  
**Sifat analisis:** Analisis statis terhadap implementasi kode (bukan pengujian black-box menyeluruh)

---

## 1. Ringkasan Eksekutif

Portal PLTU Indramayu adalah aplikasi internal berbasis Laravel 12 yang menyatukan empat kebutuhan utama: **portal publik**, **buku tamu digital**, **portal karyawan**, dan **panel administrasi/RBAC**. Aplikasi tidak memakai framework SPA; antarmuka dibangun dengan Blade, Bootstrap, CSS/JS statis, serta komponen navigasi cepat (pjax-style) buatan sendiri.

Hasil pemetaan kode menemukan:

- **175 route** terdaftar pada `php artisan route:list --json`.
- **51 migrasi** database dan **42 file test** (`*Test.php`).
- **3 role dasar** (Super Admin, Admin Bidang, Karyawan) dengan RBAC per aksi dan *direct permission* per akun.
- **13 menu admin** pada matriks hak akses dengan **47 permission** granular.
- **62 fitur** yang dapat diidentifikasi dan dikelompokkan ke dalam tujuh area: portal publik, buku tamu, portal karyawan, panel admin/konten, data karyawan & organisasi, pengguna/hak akses/keamanan, serta komponen lintas aplikasi.

Fitur paling kompleks adalah **Buku Tamu Digital**: registrasi publik dengan validasi berlapis, penjadwalan berbasis hari libur, verifikasi berulang, check-in/check-out, kalender jadwal, dokumen privat, ekspor/cetak, notifikasi, dan konfirmasi WhatsApp. Fitur paling sensitif adalah **RBAC + data scoping per bidang**, karena melibatkan tiga lapis pemeriksaan akses dan pembatasan data lintas bidang.

---

## 2. Metode dan Cakupan

Analisis dilakukan dengan menelusuri:

1. **Rute** — seluruh endpoint publik, portal karyawan, dan admin pada `routes/web.php`, termasuk middleware dan permission per aksi.
2. **Controller** — 17 controller admin, 5 controller portal karyawan, 3 controller autentikasi, serta controller publik (`HomeController`, `TamuController`, `GuestRegistrationController`, `TamuDocumentController`).
3. **Model dan service** — relasi, scope, status, aturan bisnis, `ActivityLogger`, `NotificationService`, `PortalContentService`, `PublicPageCache`, `XlsxReader`, `XlsxWriter`, dan `MasterOrgMatcher`.
4. **View** — 89 file view (termasuk komponen dan partial Blade) untuk memastikan fitur benar-benar tersedia di antarmuka, bukan hanya di backend.
5. **Middleware** — `admin.access`, `karyawan.access`, `role.scope`, `permission`, dan `must.password`.
6. **Dokumentasi** — `README.md`, `DEVELOPER_GUIDE.md`, `docs/matriks-role.md`, dan `SRD_Portal_PLTU_Indramayu.md` sebagai pembanding.

Batasan: laporan ini tidak menjalankan seluruh test suite, tidak melakukan uji penetrasi, dan tidak menguji setiap alur di browser. Pernyataan “tersedia” berarti fitur memiliki route, controller, dan tampilan yang terhubung di kode.

---

## 3. Arsitektur dan Aktor

### 3.1 Peta Area Aplikasi

| Area | Prefix | Karakteristik |
|---|---|---|
| Portal Publik | `/` | Tanpa login; berita, pengumuman, galeri, profil perusahaan, FAQ, layanan, registrasi tamu |
| Portal Karyawan | `/karyawan` | Login + `karyawan.access`; informasi internal, link kerja, kunjungan tamu pribadi, profil |
| Panel Admin | `/admin` | Login + `admin.access`; CMS, buku tamu, data karyawan, master organisasi, pengguna, role, log |
| Autentikasi | `/admin/login`, `/account/password/*` | Login tunggal, lupa password OTP, ganti password wajib |

### 3.2 Aktor dan Cakupan Akses

| Aktor | Cara Masuk | Cakupan Implementasi |
|---|---|---|
| Tamu | Tanpa akun | Membaca konten publik dan mengirim form registrasi kunjungan |
| Karyawan | Login | Portal karyawan; dapat diberi permission tambahan sehingga dapat masuk area admin secara terbatas |
| Admin Bidang | Login | Pengumuman dan Link Kerja sesuai bidangnya; dapat melihat master bidang/jabatan; tidak dapat mengelola pengguna/role |
| Super Admin | Login | Akses penuh, termasuk pengguna dan role |
| Role kustom | Login | Mengikuti matriks permission dan pilihan dashboard (admin atau karyawan) yang diset saat membuat role |

> Catatan: role legacy `Administrator` masih dikenali sistem untuk kompatibilitas, tetapi tidak dapat dipilih saat membuat/mengubah akun.

---

## 4. Peta Fitur

| Area | Jumlah Fitur | Fokus |
|---|---:|---|
| A. Portal Publik | 12 | Informasi publik, navigasi, tema, registrasi tamu |
| B. Registrasi & Buku Tamu | 15 | Pendaftaran, verifikasi, kunjungan, jadwal, dokumen, notifikasi |
| C. Portal Karyawan | 6 | Informasi internal, link kerja, profil, akses portal |
| D. Panel Admin & Konten | 9 | Dashboard, CMS, link kerja, pencarian, pengaturan, log |
| E. Data Karyawan & Organisasi | 8 | Master HR, impor/ekspor, master bidang/jabatan, profil kepegawaian |
| F. Pengguna, Hak Akses & Keamanan | 9 | Akun, role, permission, scoping, autentikasi, proteksi area |
| G. Komponen Lintas Aplikasi | 3 | Date picker, pop-up, cache halaman publik |
| **Total** | **62** | |

---

## 5. Deskripsi Fitur

### A. Portal Publik (Tanpa Login)

**Landing Page Publik**
Landing Page Publik digunakan untuk memperkenalkan UP PLTU Indramayu dan mengarahkan pengunjung ke layanan utama, dengan kemampuan menampilkan hero profil 3×330 MW, slider tiga banner (Wilayah Operasional 1, Wilayah Operasional 2, dan Sistem Interkoneksi), kartu layanan (Informasi Layanan, Berita, FAQ, Registrasi Tamu), serta promosi PLN Mobile; slider menghormati preferensi `prefers-reduced-motion` dan tampilan menyesuaikan ukuran layar.

**Halaman Tentang Kami**
Halaman Tentang Kami digunakan untuk menyajikan profil perusahaan secara statis, dengan kemampuan membuka empat halaman terpisah—Profil Perusahaan, Sejarah, Visi & Misi, dan Struktur Organisasi—melalui navigasi dropdown di navbar publik.

**Berita Publik**
Berita Publik digunakan untuk menampilkan kabar terbaru perusahaan kepada pengunjung umum, dengan kemampuan hanya menampilkan berita berstatus terbit dan bertarget publik (`public`/`all`), paginasi 9 berita per halaman, halaman detail berdasarkan slug, serta tiga berita terkait dari kategori yang sama; halaman listing dan detail memakai cache 10 menit dan berita yang tidak terbit tetap menghasilkan 404.

**Pengumuman Publik**
Pengumuman Publik digunakan untuk menyampaikan pengumuman resmi yang boleh dibaca masyarakat, dengan kemampuan menampilkan pengumuman terbit bertarget publik, paginasi 8 per halaman, halaman detail, serta tiga pengumuman terkait; data scoping per bidang sengaja dinonaktifkan di halaman publik agar pengumuman global/bidang yang bertarget publik tetap tampil.

**Galeri Publik**
Galeri Publik digunakan untuk mendokumentasikan kegiatan dan fasilitas dalam bentuk foto, dengan kemampuan menampilkan foto berstatus publikasi sebanyak 9 per halaman, badge empat kategori (Kegiatan, Fasilitas, Dokumentasi, Seremonial), filter kategori di sisi klien, penghitung foto, empty state dengan tombol reset, serta lightbox yang menampilkan judul, tanggal, kategori, dan deskripsi lengkap; navigasi lightbox mendukung tombol sebelumnya/berikutnya dan tombol panah keyboard.

**Informasi Standar Pelayanan**
Informasi Standar Pelayanan digunakan untuk mempublikasikan standar dan prosedur layanan PPID, dengan kemampuan menampilkan maklumat pelayanan, accordion standar layanan (FABA, kunjungan industri/edukasi, dan CSR/TJSL), tabel jenis layanan, tautan buku standar pelayanan, serta ajakan menghubungi kanal resmi.

**FAQ**
FAQ digunakan untuk menjawab pertanyaan yang sering diajukan pengunjung, dengan kemampuan menampilkan sembilan tanya-jawab dalam accordion, pencarian langsung berdasarkan kata kunci, filter empat kategori (Operasional & Pembangkit, Layanan & Kemitraan, K3L, Karir & Umum), penghitung hasil, empty state dengan reset, serta atribut aksesibilitas (`aria-expanded`, `aria-controls`).

**Navigasi Publik**
Navigasi Publik digunakan untuk menghubungkan seluruh halaman publik dalam satu menu yang konsisten, dengan kemampuan menampilkan menu Beranda, Tentang Kami, Informasi, dan Layanan beserta submenu, navbar responsif yang dapat dilipat di perangkat mobile, tautan login, pemilih bahasa, tombol tema, serta footer berisi identitas dan kontak perusahaan.

**Bahasa Indonesia–Inggris**
Bahasa Indonesia–Inggris digunakan untuk menyajikan antarmuka publik dalam dua bahasa, dengan kemampuan mengganti teks melalui atribut `data-i18n` dan `data-i18n-placeholder`, menyimpan pilihan bahasa di `localStorage`, serta menandai opsi bahasa aktif di dropdown tanpa memuat ulang halaman.

**Mode Terang/Gelap/Sistem**
Mode Terang/Gelap/Sistem digunakan untuk menyesuaikan tampilan dengan preferensi pengguna, dengan kemampuan memilih tiga mode (light, dark, system), membaca preferensi sistem, mencegah kedipan tema saat halaman dimuat, dan menyimpan preferensi per akun/perangkat melalui cookie dan `localStorage`; tombol tema tersedia di layout publik, admin, dan portal karyawan.

**Navigasi Halaman Cepat**
Navigasi Halaman Cepat digunakan untuk mempercepat perpindahan halaman tanpa reload penuh, dengan kemampuan mengambil konten secara asinkron (pjax-style), melakukan prefetch terbatas pada tautan navigasi utama, menyimpan maksimal 15 halaman dalam cache memori selama 2 menit, menggabungkan request yang sama, memiliki timeout 8 detik dengan fallback reload biasa, serta mengeksekusi ulang skrip setelah konten diganti.

**Halaman Error Kustom**
Halaman Error Kustom digunakan untuk memberikan tampilan yang konsisten saat terjadi kegagalan, dengan kemampuan menampilkan halaman khusus untuk status 403, 404, 419, 429, dan 500 melalui layout error tersendiri.

---

### B. Registrasi dan Buku Tamu Digital

**Form Registrasi Tamu Publik**
Form Registrasi Tamu Publik digunakan untuk menerima pendaftaran kunjungan tanpa akun, dengan kemampuan memvalidasi NIK tepat 16 digit dan unik, nama, instansi, nomor WhatsApp, email, satu berkas pendukung multi-format (PDF, DOC/DOCX, XLS/XLSX, ZIP, RAR, JPG/JPEG/PNG) maksimal 10MB, jumlah tamu 1–100, tujuan bidang/jabatan/orang, tanggal dan jam kunjungan, serta maksud kunjungan maksimal 2.000 karakter; pengiriman dibatasi 10 request per menit per IP, berkas disimpan di disk privat, dan pendaftaran berhasil menampilkan modal konfirmasi dengan status awal menunggu verifikasi.

**Dropdown Bertingkat Bidang, Jabatan, dan Orang**
Dropdown Bertingkat Bidang, Jabatan, dan Orang digunakan untuk memastikan tamu memilih pihak yang benar-benar dapat ditemui, dengan kemampuan menyediakan dropdown kustom yang dapat dicari, mengurutkan pilihan dari Master Bidang → Master Jabatan → karyawan aktif, membatasi jabatan pada tiga level yang boleh ditemui tamu (Asisten Manajer, Junior, Staff), serta memvalidasi ulang pasangan bidang–jabatan–karyawan di server agar tidak dapat dimanipulasi dari sisi klien.

**API Data Dependent Dropdown**
API Data Dependent Dropdown digunakan untuk memasok pilihan dropdown registrasi tamu secara dinamis, dengan kemampuan menyediakan `GET /api/get-jabatan?bidang_id`, `GET /api/get-karyawan?jabatan_id`, dan endpoint legacy `GET /api/get-pegawai?bidang=&jabatan=`; endpoint bersifat publik, hanya mengembalikan data ringan, hanya menyertakan karyawan aktif, dan menyertakan `user_id` bila karyawan tertaut ke akun agar kunjungan dapat dihubungkan ke portal karyawan.

**Kalender Kunjungan dan Slot Jam**
Kalender Kunjungan dan Slot Jam digunakan untuk memilih jadwal kunjungan yang valid, dengan kemampuan menampilkan kalender kustom yang memblokir tanggal lampau, akhir pekan, dan tanggal bertipe `libur`, membuka kembali akhir pekan yang ditetapkan admin sebagai `masuk_kerja`, menyediakan tujuh slot jam (08:00–11:00 dan 13:00–15:00, melewati jam istirahat), serta menegakkan aturan tanggal dan jam yang sama di validasi server.

**Manajemen Data Tamu**
Manajemen Data Tamu digunakan untuk mengelola seluruh registrasi kunjungan dari panel admin, dengan kemampuan menampilkan statistik tamu hari ini/aktif/bulan ini, pencarian nama-instansi-NIK, filter rentang tanggal dan status, urutan berdasarkan jadwal kunjungan terbaru, modal detail berisi identitas-jadwal-keperluan-dokumen-log verifikasi, tambah tamu manual, edit data, ganti dokumen, hapus data beserta berkasnya, serta pembatasan aksi per permission `tamu.*`.

**Verifikasi Kunjungan Tamu**
Verifikasi Kunjungan Tamu digunakan untuk memutuskan apakah kunjungan disetujui atau dibatalkan, dengan kemampuan menyimpan `status_verifikasi`, `verified_by`, dan `verified_at`, mencatat aktivitas, menampilkan pop-up konfirmasi WhatsApp setelah keputusan, serta mengizinkan revisi status berulang kali (Menunggu, Disetujui, dan Dibatalkan dapat saling ditukar) dengan jejak siapa dan kapan perubahan terakhir dilakukan.

**Check-in dan Check-out Tamu**
Check-in dan Check-out Tamu digunakan untuk mencatat kedatangan dan kepulangan tamu di front office, dengan kemampuan mewajibkan kunjungan sudah disetujui sebelum check-in, mewajibkan check-in sebelum check-out, mencegah aksi ganda, menghitung durasi kunjungan, memperbarui tampilan secara langsung melalui respons JSON untuk request AJAX, serta mencatat kedua aksi ke log aktivitas.

**Jadwal Tamu**
Jadwal Tamu digunakan untuk melihat sebaran kunjungan dalam tampilan kalender bulanan, dengan kemampuan memilih bulan melalui parameter `?bulan=YYYY-MM`, menyusun grid kalender Senin-pertama, menampilkan jumlah tamu per status (Menunggu, Disetujui, Ditolak) pada setiap tanggal, menampilkan statistik bulan, dan membuka pop-up berisi detail tamu ketika tanggal diklik.

**Ekspor CSV Data Tamu**
Ekspor CSV Data Tamu digunakan untuk mengunduh data kunjungan sesuai filter yang sedang aktif, dengan kemampuan mengikuti pencarian/rentang tanggal/status, menulis CSV secara streaming agar hemat memori, menyertakan BOM UTF-8 agar terbaca benar di Excel, serta mengekspor 14 kolom (waktu daftar, jadwal, identitas, kontak, instansi, tujuan, jumlah, keperluan, check-in/out, dan status); aksi ekspor dicatat di log.

**Cetak Data Tamu**
Cetak Data Tamu digunakan untuk menghasilkan rekap kunjungan siap cetak, dengan kemampuan menyediakan dua gaya tampilan—`excel` (menyerupai spreadsheet) dan `pdf` (laporan formal)—mengikuti filter aktif, mengabaikan pagination agar seluruh hasil tercetak, dan mencatat jumlah baris yang dicetak ke log aktivitas.

**Dokumen Privat Tamu**
Dokumen Privat Tamu digunakan untuk melindungi berkas pendukung kunjungan dari akses publik, dengan kemampuan menyimpan berkas di disk `private` (bukan `/storage` publik), menyajikannya melalui route ber-autentikasi dan ber-permission `tamu.view`, melakukan streaming unduhan, serta menghapus berkas saat data tamu dihapus atau dokumen diganti.

**Konfirmasi Kunjungan via WhatsApp dan Email**
Konfirmasi Kunjungan via WhatsApp dan Email digunakan untuk mempermudah front office menghubungi tamu, dengan kemampuan menormalisasi nomor Indonesia ke format `62`, membuat tautan `wa.me` berisi pesan persetujuan/penolakan yang sudah terisi nama, jadwal, tujuan, dan jumlah tamu, menyediakan tautan `mailto` dengan subjek konfirmasi, serta menampilkan pop-up WhatsApp setelah verifikasi; pengiriman pesan tetap dilakukan manual oleh admin, bukan otomatis oleh sistem.

**Notifikasi Tamu Baru**
Notifikasi Tamu Baru digunakan untuk memberi tahu admin bahwa ada pendaftaran kunjungan baru, dengan kemampuan melakukan polling JSON setiap 30 detik, menampilkan badge jumlah tamu yang belum dilihat, menyimpan penanda `last_seen_tamu_id` per akun secara permanen, menandai sudah dilihat saat dropdown dibuka, serta menampilkan informasi pasif jumlah konten draf.

**Manajemen Hari Libur**
Manajemen Hari Libur digunakan untuk mengatur tanggal yang memengaruhi jadwal kunjungan, dengan kemampuan mengelola dua tipe tanggal—`libur` (tanggal merah yang diblokir) dan `masuk_kerja` (akhir pekan yang dibuka)—melalui CRUD, menampilkan total dan jumlah tanggal mendatang, mewajibkan tanggal unik dan tidak lampau saat ditambahkan, serta memakai permission khusus `hari_libur.*` yang tidak otomatis diberikan oleh permission modul tamu.

**Kunjungan Tamu Saya**
Kunjungan Tamu Saya digunakan agar karyawan dapat memantau dan memverifikasi tamu yang datang menemuinya, dengan kemampuan membatasi data berdasarkan `orang_ditemui_user_id` (bukan nama teks), menampilkan statistik total/menunggu/disetujui/ditolak, filter tanggal dan status, aksi Setujui/Batalkan beserta revisi status, log verifikator, akses dokumen privat, serta tautan WhatsApp/email; halaman ini tidak memerlukan permission khusus karena dibatasi oleh kepemilikan akun.

---

### C. Portal Karyawan

**Dashboard Karyawan**
Dashboard Karyawan digunakan untuk memberi ringkasan informasi dan alat kerja kepada pegawai, dengan kemampuan menampilkan sapaan pengguna, jumlah informasi aktif, jumlah link kerja yang dapat diakses, tiga pengumuman terbaru, tiga berita terbaru, empat link kerja yang diselang-seling antara umum dan khusus, serta tautan “Lihat Semua”.

**Informasi Internal**
Informasi Internal digunakan untuk menyajikan berita dan pengumuman khusus pegawai, dengan kemampuan menampilkan maksimal enam pengumuman dan enam berita bertarget portal (`portal`/`all`), halaman detail berdasarkan tipe dan slug, serta tiga konten terkait; pengumuman tetap mengikuti data scoping bidang, sedangkan tampilan bersifat baca saja.

**Direktori Link Kerja**
Direktori Link Kerja digunakan untuk menyediakan akses cepat ke aplikasi dan web internal, dengan kemampuan membaca link aktif dari tabel `work_links`, membedakan kategori Umum dan Khusus, menyaring link sesuai hirarki organisasi pengguna, menyediakan dropdown dan tab filter, mengunci staf/asisten manajer pada sub-bidangnya, menampilkan badge target, serta membuka tautan di tab baru.

**Profil Saya**
Profil Saya digunakan agar karyawan dapat memperbarui data pribadinya, dengan kemampuan mengubah nama, nomor HP, dan alamat, menampilkan email sebagai identitas yang tidak dapat diubah, serta mengganti kata sandi secara opsional dengan verifikasi kata sandi lama, konfirmasi kata sandi baru, dan panjang minimal 8 karakter.

**Pengelolaan Konten dari Portal**
Pengelolaan Konten dari Portal digunakan agar karyawan dengan hak tambahan dapat mengelola konten tanpa berpindah ke panel admin, dengan kemampuan menampilkan menu Berita, Pengumuman, Galeri, dan Data Tamu bila akun memiliki permission terkait, memakai ulang logika controller admin (khusus Data Tamu melalui subclass controller), serta tetap menegakkan permission `news.*`, `announcements.*`, `galleries.*`, dan `tamu.*`.

**Kontrol Akses Portal**
Kontrol Akses Portal digunakan untuk memastikan area `/karyawan` hanya diakses oleh akun yang berhak, dengan kemampuan mengizinkan role Karyawan murni dan role kustom yang memilih dashboard karyawan, mengalihkan akun admin ke dashboard admin, menolak request JSON dengan 403, serta membiarkan halaman profil sendiri di panel admin tetap terbuka untuk semua akun yang login.

---

### D. Panel Admin dan Manajemen Konten

**Dashboard Admin**
Dashboard Admin digunakan untuk memberikan ringkasan operasional dan pintasan kerja, dengan kemampuan menampilkan sapaan dan statistik yang berbeda untuk Admin Bidang (berita/pengumuman/link kerja bidangnya) versus admin umum (total pengguna, berita terbit, konten draf), aksi cepat yang disaring permission, enam aktivitas terbaru, lima konten terbaru, notifikasi kondisi data, status database/aplikasi/storage, serta persentase pemakaian disk.

**Manajemen Berita**
Manajemen Berita digunakan untuk mengelola berita yang tampil di portal publik dan/atau portal karyawan, dengan kemampuan CRUD judul, kategori (umum, teknis, kegiatan, kepegawaian), ringkasan, isi, gambar maksimal 5MB, penulis, target publikasi (`public`, `portal`, `all`), publish/unpublish dengan timestamp otomatis, pembuatan slug unik, pencarian judul/isi, penghapusan gambar saat data dihapus, dan pencatatan log aktivitas.

**Manajemen Pengumuman**
Manajemen Pengumuman digunakan untuk mengelola pengumuman internal dan publik, dengan kemampuan CRUD judul, lima kategori (umum, teknis, kepegawaian, keuangan, layanan), ringkasan, isi, target publikasi, publish/unpublish, slug unik, serta penentuan audiens: Admin Bidang terkunci pada bidangnya dan dapat memilih “umum” atau “bidang”, sedangkan Super Admin dapat memilih bidang pemilik atau global; akses lintas bidang melalui URL langsung ditolak 403, bukan 404.

**Manajemen Galeri**
Manajemen Galeri digunakan untuk mengelola dokumentasi foto, dengan kemampuan unggah gambar PNG/JPG/JPEG maksimal 5MB, empat kategori, tanggal kegiatan yang tidak boleh melewati hari ini, status publikasi/draf, filter kategori/status/pencarian, toggle publikasi tanpa membuka form, penggantian gambar dengan penghapusan file lama, penghapusan file fisik saat data dihapus, serta penampilan nama pembuat foto dari log aktivitas.

**Manajemen Link Kerja**
Manajemen Link Kerja digunakan untuk mengatur direktori tautan pada portal karyawan, dengan kemampuan CRUD judul, URL, deskripsi, ikon, kategori Umum/Khusus, target Bidang dan Sub-Bidang dari master, normalisasi URL tanpa skema menjadi `https://`, toggle aktif/nonaktif, pembaruan baris tabel via AJAX, serta pembatasan Admin Bidang: boleh melihat seluruh katalog tetapi hanya boleh menulis link umum dan link khusus bidangnya.

**Pencarian Global Topbar**
Pencarian Global Topbar digunakan untuk menemukan data lintas modul dengan cepat, dengan kemampuan dibuka melalui `Ctrl+K` atau ikon pencarian, mencari berita, pengumuman, galeri, pengguna, role, dan log aktivitas, membatasi lima hasil per kategori, menyaring modul berdasarkan permission `view`, melakukan debounce 250ms, serta mendukung ekspresi waktu pada log seperti “hari ini”, “kemarin”, “17 sep 2026”, “3 jam terakhir”, atau “01:53”.

**Pencarian Dashboard**
Pencarian Dashboard digunakan untuk mencari data dari halaman dashboard tanpa membuka modul satu per satu, dengan kemampuan mencari pengguna (nama/email), berita (judul/isi), pengumuman (judul/isi), dan tamu (nama/instansi/NIK), membatasi delapan hasil per kategori, menyaring hasil berdasarkan permission, serta mengarahkan setiap hasil ke halaman pengelolaan yang sesuai.

**Pengaturan Panel**
Pengaturan Panel digunakan untuk menyesuaikan tampilan dan keamanan akun admin, dengan kemampuan memilih tema terang/gelap/sistem, menyimpan preferensi notifikasi (desktop, ringkasan mingguan, konten tertunda) secara otomatis, mengubah nama tampilan, menampilkan email sebagai identitas login yang hanya-baca, serta mengganti kata sandi melalui modal dengan verifikasi kata sandi saat ini.

**Log Aktivitas**
Log Aktivitas digunakan sebagai jejak audit tindakan pengguna, dengan kemampuan mencatat aksi CRUD, login/logout, verifikasi, check-in/out, ekspor, cetak, dan perubahan pengaturan ke file JSONL harian (maksimal 3.000 baris per file, lalu dipecah menjadi `part2`, `part3`, dan seterusnya), membaca 30 hari terakhir, mengelompokkan entri per tanggal, memfilter berdasarkan nama/email pelaku, modul, dan jenis aksi, memaginasi per kelompok hari, menghapus satu entri, serta membersihkan seluruh log dengan aksi pembersihan itu sendiri tetap tercatat.

---

### E. Data Karyawan dan Organisasi

**Data Karyawan**
Data Karyawan digunakan sebagai master data HR di panel admin, dengan kemampuan menyimpan 24 kolom spesifikasi (identitas, pekerjaan, riwayat tanggal, kontak, dan data pribadi), pencarian NID/nama, filter bidang, tampilan default hanya karyawan aktif, tombol beralih ke daftar nonaktif, pilihan 25/50/100 baris per halaman, CRUD, detail karyawan, aktif/nonaktif tanpa menghapus data, serta penghapusan data karyawan yang sekaligus menghapus akun pengguna terkait.

**Impor Data Karyawan**
Impor Data Karyawan digunakan untuk memasukkan data HR secara massal, dengan kemampuan menerima CSV/TXT/XLSX maksimal 5MB, memetakan header 24 kolom, memvalidasi setiap baris di memori sebelum menulis database, melewati NID duplikat (baik yang sudah ada di database maupun ganda di dalam file) tanpa menimpa data lama, menampilkan ringkasan baris valid/gagal/duplikat, serta membaca XLSX secara native tanpa ekstensi ZIP dengan pengamanan terhadap arsip berbahaya.

**Template dan Ekspor Data Karyawan**
Template dan Ekspor Data Karyawan digunakan untuk mempermudah pertukaran data HR, dengan kemampuan mengunduh template Excel `.xlsx` berisi 24 kolom dengan header tebal, baris header dibekukan, dan filter otomatis; ekspor juga menghasilkan `.xlsx` sesuai filter aktif (termasuk status aktif/nonaktif), memformat tanggal dan label gender/status kawin, serta mencatat aksi ekspor di log.

**Petakan Data Karyawan ke Master**
Petakan Data Karyawan ke Master digunakan untuk menghubungkan data lama ke Master Bidang/Jabatan secara massal, dengan kemampuan menampilkan pratinjau JSON tanpa menulis data, menerapkan pemetaan dalam satu transaksi, hanya mengisi relasi `bidang_id`/`jabatan_id` yang masih kosong, menyamakan teks bidang/jabatan dengan nama master bila relasi sudah terpetakan, serta melaporkan nama yang belum ada di master tanpa membuat master baru secara otomatis.

**Pendaftaran Akun dari Data Karyawan**
Pendaftaran Akun dari Data Karyawan digunakan untuk membuat akun login langsung dari baris master HR, dengan kemampuan memakai data nama/email/HP/bidang/jabatan dari karyawan, memberikan role Karyawan, menautkan akun ke profil kepegawaian, membuat kata sandi sementara acak 12 karakter, memaksa ganti kata sandi saat login pertama, mencegah dua akun untuk satu karyawan/NID, menjalankan seluruh penulisan dalam satu transaksi, serta menampilkan kredensial sekali saja.

**Master Bidang**
Master Bidang digunakan untuk mengelola struktur bidang dan sub-bidang, dengan kemampuan CRUD hierarki melalui `parent_id`, menampilkan daftar berjenjang beserta statistik total/tingkat atas/sub-bidang, mencegah bidang menjadi parent dirinya sendiri atau membentuk siklus, menolak penghapusan bila masih memiliki sub-bidang/jabatan/data karyawan/akun pengguna/link kerja, menampilkan detail penggunaan, serta menyediakan kode legacy dan fitur “Petakan Kode Legacy” dengan pratinjau dan penerapan idempoten.

**Master Jabatan**
Master Jabatan digunakan untuk mengelola jabatan yang terikat pada bidang, dengan kemampuan CRUD jabatan, relasi wajib ke Master Bidang, hierarki `parent_id` antarjabatan, pencegahan siklus, penolakan penghapusan bila masih memiliki jabatan anak/data karyawan/akun pengguna/link kerja, serta halaman detail yang menampilkan bidang, parent, anak jabatan, dan jumlah penggunaan.

**Data Kepegawaian Akun**
Data Kepegawaian Akun digunakan untuk melengkapi profil kepegawaian milik akun pengguna, dengan kemampuan menyimpan 24 kolom yang sama dengan master HR, menampilkan data pada halaman Detail Pengguna, mengisi/memperbarui melalui modal, menarik data dari master berdasarkan NID, memastikan satu NID hanya terhubung ke satu akun, menyinkronkan nama akun dengan nama kepegawaian, serta menautkan profil ke baris master (`karyawan_id`) bila NID cocok.

---

### F. Pengguna, Hak Akses, dan Keamanan

**Manajemen Pengguna**
Manajemen Pengguna digunakan untuk mengelola akun login, dengan kemampuan menampilkan daftar dan statistik total/aktif/belum verifikasi, pencarian nama/email di sisi klien, membuat akun dengan role dan master bidang/jabatan, menampilkan detail akun, mengedit profil sendiri (atau semua akun bagi Super Admin), mengatur direct permission, mengaktifkan/menonaktifkan akun, mereset kata sandi, menghapus akun, menegakkan kuota maksimal 3 akun Super Admin dan 3 akun Senior Manager aktif, serta menolak role legacy `Administrator` saat pembuatan/pengubahan akun.

**Manajemen Role**
Manajemen Role digunakan untuk mengatur paket hak akses, dengan kemampuan CRUD role kustom, mengunci nama dan mencegah penghapusan tiga role dasar (Super Admin, Admin Bidang, Karyawan), menampilkan jumlah pengguna dan permission per role, mengatur matriks 13 menu × aksi CRUD, memilih dashboard setelah login (admin atau karyawan), mengaktifkan/menonaktifkan role, serta menyinkronkan perubahan role ke seluruh pemegangnya secara langsung.

**Matriks Hak Akses dan Direct Permission**
Matriks Hak Akses dan Direct Permission digunakan untuk mengatur izin secara granular per role maupun per akun, dengan kemampuan menyediakan 47 permission dari 13 menu (dashboard hanya `view`, log aktivitas hanya `view`/`delete`), menyimpan centang matriks ke pivot role, memberikan permission langsung ke akun Admin Bidang/Karyawan, memakai semantik union (direct permission hanya menambah, tidak mencabut hak role), memetakan aksi khusus seperti `news.publish` ke `news.edit`, `tamu.checkout` ke `tamu.edit`, dan `user.reset-password` ke `users.edit`, serta membersihkan cache gate agar perubahan berlaku tanpa logout.

**Data Scoping per Bidang**
Data Scoping per Bidang digunakan untuk membatasi data yang terlihat sesuai unit kerja, dengan kemampuan membedakan level `bypass` (Super Admin/Senior Manager), `bidang`, dan `bidang_sub`, membatasi pengumuman pada bidang sendiri plus pengumuman global, membatasi link kerja sesuai hirarki, mewajibkan Admin Bidang terikat pada satu bidang sebelum mengelola konten bidang, serta menolak akses lintas bidang melalui URL langsung dengan 403.

**Autentikasi Terpadu**
Autentikasi Terpadu digunakan sebagai satu pintu login untuk admin dan karyawan, dengan kemampuan menampilkan/menyembunyikan kata sandi, menyediakan “remember me”, membatasi lima percobaan login per email+IP dalam 60 detik, mencatat login/logout ke log aktivitas, mengarahkan pengguna ke dashboard admin atau portal karyawan sesuai role/pilihan role, serta menonaktifkan pendaftaran mandiri dengan mengalihkan `/register` ke halaman login.

**Lupa Password via OTP**
Lupa Password via OTP digunakan agar pengguna dapat memulihkan akun tanpa bantuan admin, dengan kemampuan mengirim OTP enam digit ke email terdaftar, menyimpan OTP sebagai hash di cache selama 10 menit, membatasi pengiriman ulang setiap 60 detik, membatasi lima percobaan verifikasi salah, menerapkan throttle 10 request/menit per IP, menyamarkan alamat email pada pesan sukses, membatalkan seluruh sesi lama setelah reset, dan mencatat reset ke log; pada lingkungan lokal kode OTP dapat dikembalikan untuk pengujian.

**Ganti Password Wajib**
Ganti Password Wajib digunakan untuk memaksa pengguna mengganti kata sandi sementara sebelum mengakses aplikasi, dengan kemampuan mengarahkan akun ber-`must_change_password` ke halaman pemberitahuan/form, mewajibkan kata sandi sementara yang benar, meminta kata sandi baru minimal 8 karakter dan berbeda dari kata sandi lama, menghapus penanda wajib ganti setelah berhasil, serta membalas request JSON dengan status 409 dan URL pengalihan.

**Reset Password oleh Admin**
Reset Password oleh Admin digunakan untuk membantu pengguna yang kehilangan akses, dengan kemampuan membuat kata sandi sementara acak 10 karakter, menyimpan hash tanpa plaintext di database, menandai `must_change_password`, membatalkan seluruh sesi login lama, menampilkan kata sandi sementara sekali pada respons/modal, mencatat aksi reset, serta mencegah admin mereset akunnya sendiri atau akun administrator lain melalui jalur ini.

**Kontrol Akses Area dan Middleware**
Kontrol Akses Area dan Middleware digunakan untuk menjaga batas antara area publik, portal karyawan, dan panel admin, dengan kemampuan menerapkan `admin.access` (Karyawan murni ditolak, Karyawan dengan permission ekstra diizinkan), `karyawan.access` (hanya Karyawan/role dashboard karyawan), `role.scope` (super admin/admin/department admin), `permission` per aksi, dan `must.password`; penolakan berupa redirect dengan pesan atau 403, dan request JSON tidak menerima HTML portal secara diam-diam.

---

### G. Komponen Lintas Aplikasi

**Date Picker Global**
Date Picker Global digunakan untuk menyediakan pemilih tanggal yang seragam di seluruh aplikasi, dengan kemampuan membatasi tanggal minimum/maksimum, memblokir akhir pekan, memblokir tanggal tertentu beserta keterangannya, membuka tanggal kerja khusus, menyediakan tombol “Hari ini” dan “Bersihkan”, memilih bulan/tahun melalui dropdown, mendukung navigasi keyboard dan penempatan popup otomatis, serta menyesuaikan diri dengan mode gelap; komponen dipakai pada form tambah/edit tamu admin dan portal, hari libur, galeri, data karyawan, detail pengguna, serta filter tanggal, sedangkan form registrasi publik memakai kalender kustomnya sendiri.

**Pop-up Konfirmasi dan Notifikasi**
Pop-up Konfirmasi dan Notifikasi digunakan untuk mengganti `alert()`/`confirm()` bawaan browser dengan dialog yang konsisten, dengan kemampuan menampilkan konfirmasi sebelum form berbahaya dikirim melalui atribut `data-swal-confirm`, judul dan tone bahaya, notifikasi sukses/info/peringatan/error dari flash session, serta toast untuk respons AJAX seperti toggle status dan reset password.

**Cache Halaman Publik**
Cache Halaman Publik digunakan untuk mengurangi beban query pada halaman yang sama bagi semua pengunjung, dengan kemampuan menyimpan hasil listing/detail berita, pengumuman, dan galeri selama 10 menit, memakai version tag agar seluruh cache lama otomatis tidak terpakai saat konten berubah, tetap memeriksa keberadaan slug ke database agar 404 tidak berasal dari cache basi, serta menyimpan cache notifikasi 10 detik dan daftar link kerja selama satu request.

---

## 6. Matriks Ringkas Modul Admin

| Menu | Permission | Catatan Implementasi |
|---|---|---|
| Dashboard | `dashboard.view` | Statistik adaptif role, aksi cepat adaptif permission |
| Berita | `news.view/create/edit/delete` | Publish/unpublish melalui alias `news.edit` |
| Data Tamu | `tamu.view/create/edit/delete` | Check-in/out dan verifikasi memakai `tamu.checkout` (alias `tamu.edit`) |
| Hari Libur | `hari_libur.view/create/edit/delete` | Permission terpisah, tidak otomatis dari `tamu.*` |
| Pengumuman | `announcements.view/create/edit/delete` | Admin Bidang dibatasi bidangnya; publish via alias |
| Pengguna | `users.view/create/edit/delete` | Khusus Super Admin; reset password via alias `users.edit` |
| Galeri | `galleries.view/create/edit/delete` | Toggle status publikasi/draf |
| Link Kerja | `work_links.view/create/edit/delete` | Admin Bidang dapat melihat semua, menulis miliknya + umum |
| Data Karyawan | `karyawan_data.view/create/edit/delete` | Master HR, impor/ekspor, petakan master |
| Master Bidang | `master_bidang.view/create/edit/delete` | Hierarki, proteksi hapus, petakan kode legacy |
| Master Jabatan | `master_jabatan.view/create/edit/delete` | Hierarki per bidang, proteksi hapus |
| Log Aktivitas | `activity_logs.view/delete` | Tidak ada create/edit; sistem yang menulis |
| Role / Hak Akses | `roles.view/create/edit/delete` | Matriks 13 menu × CRUD, role dasar terlindungi |

---

## 7. Alur Utama

### 7.1 Alur Registrasi dan Kunjungan Tamu

1. Tamu membuka `/layanan/form-registrasi-tamu`.
2. Tamu memilih Bidang → Jabatan → Orang yang ditemui melalui dropdown bertingkat.
3. Tamu memilih tanggal pada kalender (hari libur/akhir pekan diblokir) dan slot jam.
4. Tamu mengunggah satu berkas pendukung dan mengirim form.
5. Sistem memvalidasi seluruh aturan, menyimpan berkas di disk privat, dan menyimpan data dengan status `menunggu`.
6. Admin/karyawan yang dituju memverifikasi (setuju/batal), lalu front office melakukan check-in dan check-out.
7. Sistem mencatat durasi, log aktivitas, dan menyediakan tautan konfirmasi WhatsApp/email.

### 7.2 Alur Konten

1. Admin membuat berita/pengumuman/galeri dengan target publikasi.
2. Konten disimpan sebagai draf atau langsung terbit.
3. Perubahan memicu pembersihan cache halaman publik.
4. Konten muncul di portal publik dan/atau portal karyawan sesuai target dan scoping bidang.

### 7.3 Alur Akun dan Hak Akses

1. Super Admin membuat akun, memilih role, serta master bidang/jabatan.
2. Sistem menurunkan `department`, `sub_department`, dan `level_jabatan` dari master.
3. Direct permission dapat ditambahkan untuk role Admin Bidang/Karyawan.
4. Perubahan role langsung disinkronkan ke pemegangnya dan cache gate dibersihkan.
5. Pengguna diarahkan ke dashboard sesuai role/pilihan dashboard role.

---

## 8. Temuan dan Catatan Kesenjangan

| No | Temuan | Dampak |
|---|---|---|
| 1 | `README.md` menyatakan Super Admin tidak mengelola pengguna/role, sedangkan kode mengizinkannya melalui `role.scope:super_admin`. | Dokumentasi role perlu diselaraskan dengan implementasi. |
| 2 | README menyebut unggahan foto KTP dan surat permohonan PDF terpisah; implementasi memakai **satu berkas pendukung** multi-format maksimal 10MB. | Ekspektasi pengguna dan dokumentasi form berbeda. |
| 3 | README menyebut konfirmasi via WhatsApp dan email; implementasi menyediakan tautan click-to-chat dan `mailto`, bukan pengiriman otomatis. | Perlu klarifikasi bahwa konfirmasi masih manual. |
| 4 | README/portal menyebut “Tab Layanan” pada Portal Karyawan; route dan navigasi aktual hanya memiliki Dashboard, Informasi, Link Kerja, Kunjungan Tamu, dan Profil. | Fitur layanan internal yang direncanakan belum diimplementasikan sebagai halaman terpisah. |
| 5 | Verifikasi tamu dapat diubah berulang kali (revisi status), meskipun sebagian komentar UI menyebut aksi “sekali”. | Perlu penetapan kebijakan resmi: revisi bebas atau sekali keputusan. |
| 6 | Filter kategori galeri publik hanya bekerja pada 9 foto halaman aktif, bukan seluruh dataset. | Pada dataset besar, pengguna bisa salah mengira kategori lain kosong. |
| 7 | Konten FAQ menyebut KTP maksimal 2MB, sedangkan form menerima berkas pendukung maksimal 10MB. | Informasi di FAQ tidak konsisten dengan validasi form. |
| 8 | README menyebut 537 test; repositori memiliki 42 file test. Jumlah test aktual tidak diverifikasi karena suite penuh tidak dijalankan. | Klaim kualitas perlu diverifikasi ulang sebelum rilis. |
| 9 | Data Tamu di panel admin tidak dibatasi per bidang, berbeda dengan Pengumuman dan Link Kerja. | Perlu konfirmasi apakah ini keputusan produk atau celah scoping. |
| 10 | Mode tema disimpan di sisi klien (cookie/`localStorage`), sedangkan preferensi notifikasi disimpan di database. | Sinkronisasi tema antarperangkat tidak tersedia. |

---

## 9. Kesimpulan

Implementasi Portal PLTU Indramayu sudah mencakup rantai kerja internal yang lengkap: publikasi informasi, buku tamu digital, portal karyawan, pengelolaan konten, master data HR, serta tata kelola akses berbasis role dan bidang. Kekuatan utamanya terletak pada **kedalaman alur buku tamu** dan **kontrol akses berlapis**; keduanya memiliki validasi server, pencatatan audit, dan pembatasan data yang cukup rinci.

Area yang perlu menjadi perhatian bukan kekurangan fitur inti, melainkan **konsistensi dokumentasi**, **kebijakan revisi verifikasi tamu**, **cakupan filter galeri**, dan **penegasan scoping Data Tamu per bidang**. Temuan pada Bagian 8 sebaiknya ditindaklanjuti sebagai keputusan produk sebelum dokumentasi pengguna dan pengujian UAT final disusun.
