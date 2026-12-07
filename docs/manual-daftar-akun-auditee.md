# Panduan Pengguna: Cara Mendaftar Akun COBIT sebagai Auditee

Dokumen ini menjelaskan tata cara pendaftaran, aktivasi, dan penggunaan awal akun **Auditee** pada platform **IT Governance (COBIT 2019 Assessment Platform)**.

---

## 1. Gambaran Umum Pendaftaran Akun

Pada platform ini, rute pendaftaran mandiri dengan form email dan password (`/register`) tidak digunakan dan akan otomatis diarahkan ke halaman login (`/login`). Oleh karena itu, terdapat **dua cara resmi** untuk mendapatkan akun **Auditee**:

1. **Jalur 1 — Daftar Mandiri dengan Akun Google (Self-Registration + Persetujuan Admin)**  
   Calon Auditee masuk lewat tombol **Lanjutkan dengan Google** di halaman login, lalu Admin menyetujui dan menetapkan profil **Auditee** beserta organisasinya.
2. **Jalur 2 — Pembuatan Akun Langsung oleh Admin (Email & Password)**  
   Admin membuatkan akun secara langsung melalui menu **Manage User**, lalu menyerahkan email dan password kepada Auditee.

```mermaid
flowchart TD
    Start["Buka Halaman Login (/login)"] --> Choice{"Punya akun Google<br/>yang akan dipakai?"}
    Choice -- "Ya (Jalur 1: Daftar Mandiri)" --> Google["Klik 'Lanjutkan dengan Google'"]
    Google --> AuthGoogle["Login & izinkan akses akun Google"]
    AuthGoogle --> Pending["Akun dibuat otomatis dengan status<br/>'Pending Approval' & diarahkan ke /home"]
    Pending --> ContactAdmin["Hubungi Admin untuk verifikasi &<br/>pengaturan paket akses 'Auditee'"]
    Choice -- "Tidak (Jalur 2: Via Admin)" --> SendData["Kirim data ke Admin:<br/>Nama, Email, Jabatan, Organisasi, Role COBIT"]
    SendData --> AdminCreate["Admin membuat akun via<br/>Admin Console → Manage User → Tambah User"]
    ContactAdmin --> AdminApprove["Admin memproses di Manage User:<br/>Role = User, Paket Akses = Auditee,<br/>Jabatan, Organisasi, Role COBIT 2019"]
    AdminApprove --> Active["Akun Auditee Aktif"]
    AdminCreate --> Creds["Admin menyerahkan Email & Password"]
    Creds --> ManualLogin["Auditee login di /login dengan Email & Password"]
    ManualLogin --> Active
    Active --> Dashboard["Masuk ke /home dan akses modul Auditee (Read-Only)"]
```

---

## 2. Jalur 1: Daftar Mandiri Menggunakan Akun Google

Gunakan cara ini apabila Anda ingin masuk ke sistem menggunakan akun Google (SSO) tanpa harus menghafal password baru.

### Langkah-langkah untuk Calon Auditee

1. **Buka Halaman Login**  
   Akses alamat aplikasi di browser Anda (misalnya halaman utama `/` yang otomatis mengarah ke `/login`). Anda akan melihat tampilan **IT Governance — Selamat Datang**.
2. **Pilih Login dengan Google**  
   Di bawah formulir email dan password, klik tombol **Lanjutkan dengan Google** (tombol akan menampilkan status *Memproses...*).
3. **Autentikasi Akun Google**  
   Pilih akun Google yang ingin Anda gunakan sebagai identitas akun COBIT Anda, lalu selesaikan proses masuk Google.
4. **Status Akun Terdaftar (*Pending Approval*)**  
   Jika email Google Anda belum pernah terdaftar sebelumnya, sistem otomatis membuat akun baru untuk Anda dan mengarahkan Anda ke halaman `/home`. Pada tahap ini:
   - Halaman `/home` akan menampilkan pesan: **"Selamat Datang, [Nama Anda] — Mohon menunggu approval dari admin."**
   - Muncul jendela popup **Menunggu Persetujuan Admin** dengan keterangan:
     > *"Akun Anda berhasil terdaftar melalui Google. Admin perlu mengatur organisasi, role, dan paket akses sebelum modul dapat digunakan."*
   - Klik **Saya Mengerti** (atau **Logout** jika ingin keluar sementara).
5. **Konfirmasi ke Admin**  
   Hubungi Admin sistem dan informasikan **nama**, **email Google**, **jabatan**, **nama organisasi/perusahaan**, serta **role COBIT 2019** Anda (jika ada) agar Admin dapat memproses akun Anda sebagai **Auditee**.
6. **Masuk Kembali Setelah Disetujui**  
   Setelah Admin menyetujui akun Anda, muat ulang halaman `/home` atau klik kembali **Lanjutkan dengan Google** di `/login`. Modul kerja untuk Auditee akan langsung tampil.

> [!NOTE]
> Selama status akun masih **Pending Approval**, menu modul belum dapat dibuka dan akses langsung ke halaman kerja akan dialihkan kembali ke `/home`.

---

## 3. Jalur 2: Pembuatan Akun Langsung oleh Admin (Email & Password)

Gunakan cara ini apabila login Google tidak digunakan atau seluruh akun pengguna dikelola secara terpusat oleh Admin.

### Langkah-langkah untuk Calon Auditee

1. **Siapkan dan Kirimkan Data ke Admin**  
   Berikan informasi berikut kepada Admin sistem:
   - **Nama lengkap**
   - **Alamat email** aktif (harus unik dan belum terdaftar di sistem)
   - **Jabatan** di organisasi
   - **Organisasi / Perusahaan** yang perlu diakses (bisa lebih dari satu)
   - **Role COBIT 2019** yang relevan dengan peran Anda (opsional, ditetapkan oleh Admin)
2. **Terima Kredensial dari Admin**  
   Setelah Admin selesai membuat akun, Anda akan menerima **Email** dan **Password** awal (minimal 8 karakter).
3. **Masuk ke Sistem**  
   - Buka halaman `/login`.
   - Masukkan **Email** dan **Password** pada formulir login (gunakan ikon mata di sisi kanan kolom password jika ingin memeriksa ketikan password).
   - Klik tombol **Masuk**.
   - Anda akan langsung diarahkan ke halaman `/home` dengan modul Auditee yang sudah aktif.

> [!TIP]
> Jika alamat email yang didaftarkan Admin pada Jalur 2 juga merupakan akun Google aktif, Anda tetap dapat masuk menggunakan tombol **Lanjutkan dengan Google**.

---

## 4. Panduan untuk Admin: Menyetujui atau Membuat Akun Auditee

Bagian ini ditujukan bagi **Admin** yang memproses pendaftaran calon Auditee melalui **Admin Console**.

### A. Menyetujui Pendaftar Google (*Pending Approval*)

1. Masuk sebagai **Admin**, klik menu profil di pojok kanan atas, lalu pilih **Admin Console** (atau buka `/admin/users`).
2. Pada sidebar admin, pilih **Manage User**.
3. Di bagian atas halaman, buka tabel **Pending Approval** (baris dengan status **Pending**).
4. Klik tombol **Proses** pada akun calon Auditee yang bersangkutan untuk membuka modal **Edit User**.
5. Lengkapi data berikut:
   - **Nama** & **Email**: Pastikan sudah sesuai dengan identitas pendaftar.
   - **Role**: Pilih **User**.
   - **Paket Akses**: Pilih **Auditee**.
   - **Jabatan**: Ubah teks bawaan `Pending Approval` menjadi jabatan sebenarnya (wajib diisi).
   - **Organisasi**: Centang minimal satu organisasi/perusahaan yang boleh diakses oleh Auditee tersebut (dapat mencentang lebih dari satu untuk akses multi-perusahaan).
   - **Role COBIT 2019**: Centang satu atau lebih dari 33 role COBIT 2019 (dikelompokkan ke dalam *Board*, *Executive Management*, *Business Managers*, *IT Managers*, *Risk Management*, dan *Assurance Providers*) sesuai tanggung jawab RACI Auditee.
6. Klik **Simpan Perubahan**. Akun akan berpindah ke **User Directory** dengan status **Aktif** dan paket akses **Auditee**.

### B. Membuat Akun Auditee Baru Secara Manual

1. Buka **Admin Console → Manage User** (`/admin/users`).
2. Klik tombol **Tambah User** di kanan atas.
3. Pada modal **Tambah User Baru**, isi seluruh kolom wajib:
   - **Nama** dan **Email**
   - **Password** (minimal 8 karakter) dan **Konfirmasi Password**
   - **Role**: Pilih **User**
   - **Paket Akses**: Pilih **Auditee**
   - **Jabatan**
   - **Organisasi**: Centang minimal satu organisasi
   - **Role COBIT 2019**: Centang role COBIT yang sesuai (jika diperlukan)
4. Pastikan tombol geser **Aktifkan akun saat dibuat** berada dalam posisi aktif (menyala).
5. Klik **Simpan User**, lalu sampaikan email dan password kepada Auditee terkait.

---

## 5. Apa yang Dapat Diakses Setelah Akun Auditee Aktif?

Akun dengan paket akses **Auditee** bersifat **read-only** (hanya melihat dan meninjau data sesuai organisasi yang diberikan, tanpa hak mengubah atau menghapus data).

Setelah login berhasil, Auditee dapat mengakses:

| Fitur / Menu | Lokasi | Keterangan untuk Auditee |
|---|---|---|
| **Home** | `/home` | Menampilkan kartu ringkasan **Role COBIT anda** (jika Role COBIT sudah di-assign), daftar modul aktif, dan nama organisasi aktif. |
| **Governance System Component** | `/focus-areas` | Melihat kamus komponen tata kelola COBIT dan **COBIT GAMO Mapping Evolution** (read-only). |
| **Role COBIT & RACI** | `/cobit-roles` | Melihat daftar Role COBIT milik sendiri beserta pemetaan **GAMO → Practice (RACI) → Activity**. |
| **Assessment Maturity & Capability** | `/assessment` | Melihat daftar assessment milik organisasi yang di-assign, membuka halaman **Hasil** (grafik *Spiderweb Capability Level*, tabel nilai per GAMO, serta kolom *RACI Saya*), **Detail** & **Evidence** (read-only), serta mengunduh laporan yang tersedia. |
| **Pengaturan Perusahaan Aktif** | Navbar kanan atas | Jika akun diberi akses lebih dari satu organisasi, klik chip nama organisasi atau ikon profil → **Pilih perusahaan** → centang organisasi → klik **Terapkan pilihan**. |

> [!IMPORTANT]
> Auditee **tidak dapat** membuat, mengubah, atau menghapus data assessment, evidence, design factor, pengguna, maupun pengaturan akses sistem.

---

## 6. Penanganan Kendala Umum (*Troubleshooting*)

| Pesan / Kendala di Layar | Penyebab | Solusi |
|---|---|---|
| Muncul popup **Menunggu Persetujuan Admin** / pesan *"Mohon menunggu approval dari admin."* | Akun Google sudah berhasil tercatat, tetapi Admin belum menetapkan Organisasi atau Paket Akses **Auditee**. | Hubungi Admin untuk memproses akun Anda di menu **Manage User → Pending Approval**. |
| *"Gagal login dengan Google. Silakan coba lagi."* | Proses autentikasi Google dibatalkan, sesi berakhir, atau terjadi gangguan koneksi ke layanan Google. | Ulangi klik **Lanjutkan dengan Google** dan pastikan Anda memilih akun Google hingga selesai. Jika terus berulang, minta Admin memeriksa konfigurasi Google OAuth atau membuatkan akun via Jalur 2. |
| *"Maaf, akun Anda sedang dinonaktifkan."* | Status akun sedang nonaktif (`Nonaktif`). | Hubungi Admin agar akun Anda diaktifkan kembali melalui tombol **Aktifkan** di **Manage User**. |
| Email atau password ditolak saat login manual | Kredensial belum dibuat oleh Admin atau terdapat kesalahan ketik pada email/password. | Periksa ulang email dan password menggunakan ikon mata pada kolom password. Karena tidak ada reset password mandiri, hubungi Admin jika perlu pengecekan akun. |
| Di `/home` muncul *"Tidak ada modul aktif"* | Paket akses belum memiliki izin yang aktif atau proses assignment belum selesai. | Hubungi Admin untuk memastikan **Paket Akses** diset ke **Auditee** dan izin profil **Auditee** aktif di **Manage Akses**. |
| Daftar assessment kosong atau muncul peringatan *"Role COBIT belum di-assign ke akun anda..."* | Organisasi belum terhubung ke akun atau daftar **Role COBIT 2019** masih kosong. | Hubungi Admin untuk menambahkan **Organisasi** dan mencentang **Role COBIT 2019** pada akun Anda di **Manage User**. |
