# Meeting AI V3 — putar dan koreksi per poin

Pembaruan untuk Laravel Meeting AI dengan fitur Ringkas Ulang V2 sampai V2.3. Paket ini tidak berisi seluruh aplikasi. Cadangkan database dan file tujuan. Salin folder app, database, public, resources, routes, scripts ke direktori project. Jika ada tambahan lokal pada routes/web.php, gabungkan import MeetingPointController dan lima route baru di grup auth/account.active. Pertahankan route lain milik Anda.

## Pemasangan di server

Jalankan dari root project sebagai akun deployment yang dapat mengakses database. Pastikan akses tulis www-data ke storage dan bootstrap/cache. Untuk SQLite, file database dan direktori induknya juga harus dapat ditulis oleh proses aplikasi.

```bash
cd /var/www/meeting-ai || exit 1
php artisan migrate --path=database/migrations/2026_12_18_140000_create_meeting_point_reviews.php --force &&
sudo -u www-data php artisan route:clear &&
sudo -u www-data php artisan view:clear &&
sudo -u www-data php artisan queue:restart &&
php artisan route:list --path=meetings | grep -E 'stream|points|index-audio|audio-progress|forget'
```

Pastikan worker processing telah berganti PID setelah job aktif selesai. Jika deployment memakai Composer classmap authoritative, bangun kembali classmap seperti biasa. Muat ulang browser dengan Ctrl+F5. Jika OPcache tidak memeriksa perubahan file, muat ulang PHP-FPM sesuai instalasi. Tidak perlu npm atau Tinker.

## Penggunaan

1. Buka rapat Completed dengan notulen per departemen. Tombol audio membutuhkan rekaman final M4A di disk local. Rapat dengan format lama perlu diringkas ulang ke format departemen terlebih dahulu.
2. Pilih waktu di samping poin. Saran dihitung dari kemiripan kata pada jendela transkrip. Saran dapat meleset, khususnya saat kata berulang atau transkrip keliru. Jika kecocokan kurang, Cari di audio membuka rekaman lengkap. Streaming lewat route yang memeriksa hak baca meeting, termasuk hak view-history. Server harus meneruskan HTTP Range untuk seek.
3. Untuk rapat lama, perkiraan menggunakan posisi kata pada bagian berdurasi hingga 600 detik. Jika segmen seg_000.m4a dan seterusnya masih ada dan WHISPER_PYTHON dikonfigurasi, pilih Buat penanda waktu lokal. Proses ini menjalankan faster-whisper lokal pada segmen yang belum memiliki penanda, tanpa mengganti transkrip, PDF atau ringkasan. Model lokal mungkin perlu diunduh pada pemakaian pertama. Worker processing dipakai selama proses, batas job 3300 detik. Bila gagal, ulangi untuk meneruskan segmen yang tersisa. Jika memakai OpenAI untuk transkripsi tanpa Whisper lokal, gunakan perkiraan dan tanda manual.
4. Rekaman baru yang memakai skrip Whisper lokal versi ini menyimpan waktu otomatis di file .time-*.json di samping segmen. File tersebut mengandung teks rapat. Jaga direktori tetap privat, ikuti retensi yang sama dengan audio, dan gunakan akun worker yang sama. Waktu segmen Whisper juga merupakan estimasi.
5. Pemilik atau admin dapat memilih Koreksi. Putar terlebih dahulu dan gunakan Tandai awal, Tandai akhir, lalu Uji rentang. Waktu diisi sebagai detik dari awal rekaman. Kosongkan kedua kotak untuk melepas tanda manual. Perbarui isi poin dan simpan. Perubahan teks membuat PDF lokal baru. PDF sebelumnya dapat diunduh. Tidak ada pengiriman email atau sinkronisasi Drive otomatis.
6. Ingat istilah bersifat opsional. Masukkan ejaan lama yang memang muncul pada poin atau transkrip dan ejaan baru yang ada dalam hasil koreksi. Hindari kata umum dan perubahan nominal. Maksimal 100 aturan aktif terbaru milik pemilik rapat diterapkan pada salinan transkrip sebelum peringkasan, termasuk rapat lain dari akun tersebut. Tidak ada perubahan pada audio, transkrip sumber atau bobot model. Gunakan Nonaktifkan untuk menghentikan aturan. Menghapus rapat sumber juga menghapus aturan dari rapat itu.
7. Riwayat menampilkan 50 perubahan terbaru. Ringkas Ulang AI akan mengganti poin dan tanda manual setelah konfirmasi. Riwayat dan kamus tetap ada. Untuk memperbaiki satu poin cukup pilih Koreksi.

## Uji setelah instalasi

- Periksa versi lama masih bisa dibuka, lalu coba pemutaran, pemindahan posisi, dan penghentian cuplikan pada meeting uji.
- Simpan satu koreksi, periksa PDF baru serta sebelumnya. Buka dua tab, pastikan perubahan dari tab kedaluwarsa ditolak. Periksa akun baca saja tidak dapat mengedit.
- Periksa akses worker dan log bila antrean berhenti. Gunakan tail -n 40 storage/logs/worker-processing.log dan tail -n 40 storage/logs/laravel.log. Jangan bagikan isi rapat atau kredensial.
- Pemulihan aplikasi dilakukan dengan mengembalikan file cadangan dan me-restart worker. Pertahankan tabel meeting_point_reviews untuk menjaga riwayat.
