# KosAudit — P8F-03: Foto > 3 MB

Tes ini menggunakan fixture baru di database `kosaudit_test`, dalam transaksi yang di-rollback, dengan `Storage::fake('local')`. Tidak mengubah database development. Menggunakan `UploadedFile::fake()->image('foto-terlalu-besar.png', 800, 600)->size(3500)` untuk mengisolasi aturan ukuran dari aturan resolusi.

1. Pastikan environment PHPUnit mengarah ke **MySQL database `kosaudit_test`**, bukan dev, dan migration tabel inspeksi sudah tersedia.
2. Salin `tests/Feature/InspectionEvidenceSizeTest.php` ke lokasi yang sama di proyek `C:\Projects\KosAudit`.
3. Jalankan:
   ```powershell
   php -l tests\Feature\InspectionEvidenceSizeTest.php
   php artisan test --filter=InspectionEvidenceSizeTest
   ```
4. Hasil yang diharapkan: satu PASS. Jika gagal, kirim stack trace pertama tanpa rahasia.

Catatan: Penolakan karena resolusi 6000x6000 tidak membuktikan aturan 3 MB. Tes ini menguji hanya pembatasan ukuran dan bahwa hasil inspeksi final tetap utuh.
