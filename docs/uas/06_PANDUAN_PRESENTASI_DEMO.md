# Panduan presentasi dan demonstrasi (sekitar 15 menit)

Sebelum mulai: jalankan langkah 1-4 di `03_PANDUAN_MENJALANKAN_DAN_PEMULIHAN.md`, login ADMIN di satu tab dan PETUGAS di jendela privat. Jangan menghentikan Laragon. Sebutkan sejak awal bahwa **data analisis adalah data sintetis**.

| Menit | Materi | Yang ditunjukkan | File untuk ditunjuk bila ditanya |
|---|---|---|---|
| 0-2 | Masalah bisnis dan KPI | dokumen utama Bab 1 dan 3 | `docs/uas/01_DOKUMEN_UTAMA_UTS_KE_UAS.md` |
| 2-4 | Aplikasi UTS + G2 | registrasi dengan domisili (R01), CRUD jadwal (R03), persediaan (R02) | `database/migrations/2026_11_29_*`, `resources/views/auth/register.blade.php` |
| 4-6 | Desain dimensional | star schema 3 fakta, grain, dimensi bersama | `database/warehouse/01_ddl_dw_demo.sql` |
| 6-8 | ETL Pentaho | buka job dan `tr_fact_pelayanan` di Spoon, Execution Results | `etl/pentaho/` |
| 8-10 | Mondrian | Schema Workbench: cube, dimensi, hierarki, measure, MDX | `olap/mondrian/udd_dw_demo.xml` |
| 10-12 | OLAP di JPivot | drill-down Cakupan > Kota > Kecamatan, roll-up, slice 2025, pivot | `olap/mondrian/jpivot/` |
| 12-14 | Dashboard Laravel | "Analisis Donor": KPI, filter tahun/golongan, rincian wilayah, persediaan | `app/Support/Dw/AnalitikDw.php` |
| 14-15 | Akurasi dan pengujian | angka sama di dashboard, SQL, MDX (mis. 1.266 pendaftaran, 389 pada 2025, stok FFP 49) | `docs/uas/04_HASIL_PENGUJIAN_FINAL.md` |

Pembagian peran yang disarankan: satu orang bisnis + desain, satu orang ETL + Mondrian, satu orang Laravel + pengujian. Setiap orang membaca `02_ALUR_SISTEM_DAN_TEKNOLOGI.md` bagian tanya jawab.
