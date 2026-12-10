<?php

namespace Database\Seeders;

use App\Models\ChecklistItem;
use App\Models\ChecklistSection;
use App\Models\ChecklistTemplate;
use Illuminate\Database\Seeder;

class ChecklistTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            [
                'slug'            => 'audit-finance',
                'name'            => 'Audit Finance',
                'description'     => 'Checklist audit Finance, AR, Purchasing, HRD, GA & Legal, dan IT per Badan Usaha (CS, MSI, TOP, SMI, dll).',
                'store_type_code' => 'head_office',
                'sections'        => [
                    'AR' => [
                        'Setiap orderan sudah dikonfirmasi kebenarannya',
                        'Wewenang rilis order sudah sesuai dengan pihak yang berwenang',
                        'Konfirmasi pembayaran jatuh tempo',
                        'Monitoring OD (Outstanding)',
                        'Monitoring faktur karena retur/klaim program',
                        'Penanganan outlet bad debt (perubahan limit, JB, perilisan SP)',
                        'Validasi kesesuaian nilai pembayaran piutang dengan mutasi rekening',
                        'Kelengkapan PKS outlet',
                        'Pengarsipan berkas SJ outlet tempo',
                    ],
                    'Purchasing' => [
                        'Kesesuaian PO, Invoice dan Faktur Pajak',
                        'Kesesuaian barang datang vs pesanan dan delivery ontime',
                        'Monitoring utang atas transaksi retur / PO open',
                        'Monitoring DOS, Penanganan overstock, Product Slow, non moving dan discontinue',
                        'Approval transaksi pembelian',
                    ],
                    'Finance' => [
                        'Rekonsiliasi kas (kesesuaian saldo, kesesuaian penjualan vs setoran serta memastikan setor setiap hari)',
                        'Rekonsiliasi bank',
                        'Kesesuaian transaksi non tunai (EDC, QRIS dan transfer vs mutasi bank)',
                        'Pencatatan mutasi kas dan bank',
                        'Closing cash harian dan cash opname',
                        'Penyimpanan bukti transaksi',
                        'Approval pengajuan (realisasi kas dan kesesuaian nota transaksi)',
                        'Approval pembayaran ke vendor/supplier kesesuaian dengan invoice tagihan',
                        'Approval backdate',
                        'Kelengkapan dokumen Faktur Pajak, Bukti Potong, dan Pelaporan Pajak',
                        'Monitoring gaji promotor (butab/BA dan ATM lengkap, gaji tercatat dan sesuai)',
                        'Monitoring nota gantung (BCPF)',
                    ],
                    'HRD' => [
                        'Monitoring lembur, cuti dan absensi',
                        'Pengarsipan PKWT dan Pakta Integritas',
                        'Laporan BPJS Ketenagakerjaan & Kesehatan',
                        'Pengarsipan Jaminan kerja dan surat pernyataan penjamin',
                        'Monitoring surat peringatan',
                        'Monitoring exit clearance',
                        'Data karyawan aktif dan non aktif',
                    ],
                    'GA & Legal' => [
                        'Monitoring aset perusahaan',
                        'Ceklis kondisi kebersihan gedung dan kantor',
                        'Transaksi pembelian vendor (minimal 3 pembanding offline / online rating minimal 4,5 harga termurah & transaksi terbanyak)',
                        'Monitoring BAST',
                        'Monitoring MyPertamina',
                        'Monitoring berkas (Asuransi Bangunan & Kendaraan, Perjanjian Sewa, BPKB, KIR, Akta Pendirian, Perjanjian Kerjasama)',
                        'Monitoring outlet bad debt yang sudah masuk SP 2 atau lebih',
                    ],
                    'IT' => [
                        'Proses backdate sesuai otorisasi (persetujuan)',
                        'Proses setting harga sesuai otorisasi (persetujuan)',
                        'Proses pembuatan akun/bank/gudang/jurnal sistem sesuai otorisasi (persetujuan)',
                        'Monitoring CCTV',
                        'Monitoring user CSA',
                        'Backup data',
                        'Monitoring maintenance software dan hardware',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-retail-toko-hp',
                'name'            => 'Audit Retail — Toko HP',
                'description'     => 'Checklist operasional toko retail HP (transaksi, EDC, leasing/instansi, kas, SO daily, TO, COD, gudang & display).',
                'store_type_code' => 'toko',
                'sections'        => [
                    'Transaksi dan Penyetrukan' => [
                        'Setiap transaksi customer wajib distruk saat itu juga (H+0)',
                        'Harga sesuai dengan SRP',
                        'Realisasi & bundling diajukan di WA Grup "Realisasi dan Bundling New"',
                        'Setiap transaksi yang terjadi di toko wajib dicatat di "Buku Customer" yang telah disediakan',
                    ],
                    'Pembayaran Non Tunai' => [
                        'Pembayaran EDC dan Transfer Konfirmasi ke Finance',
                        'Pembayaran via EDC wajib cetak bukti transaksi dari EDC 2 rangkap (masing-masing untuk toko dan customer)',
                        'Pembayaran via Transfer wajib konfirmasi ke finance secara realtime',
                        'Sebelum tutup toko cetak settlement setiap EDC yang ada di toko',
                    ],
                    'Transaksi Leasing dan Instansi' => [
                        'Setiap transaksi Leasing wajib Check SJ',
                        'Proses transaksi Leasing harus sesuai dengan tanggal transaksi serta melampirkan bukti transaksi dari Aplikasi',
                        'Setiap transaksi Instansi wajib Check SJ',
                        'Proses pengajuan instansi wajib otorisasi & konfirmasi serta lampirkan di WA Grup "Proses SJ Instansi"',
                    ],
                    'Uang Penjualan dan Uang Modal' => [
                        'Kesesuaian uang penjualan dan uang modal - Memastikan uang penjualan telah sesuai dengan uang fisik, dan tidak menggunakan uang modal untuk kepentingan pribadi',
                        'Setor uang penjualan maksimal H+1 jam 12:00, lakukan pencatatan pembukuan dan kirim ke finance Checker',
                    ],
                    'Stock Opname (SO) Daily Toko Retail' => [
                        'Daily SO HP, IOT & KP',
                        'SO aksesoris 2 hari sekali dijalankan',
                        'Tertib pencatatan stok HP DC yang sudah distruk',
                        'Tertib display dan penempatan barang (HP & ACC) yang rapih di gudang maupun display',
                        'Daily report SO di grup WA dijalankan - (Wajib Photo "Berkas SO dan Tampak Imei")',
                    ],
                    'Transfer Order (TO) Antar Toko' => [
                        'Setiap perpindahan stok barang antar toko atau retur wajib dicatat di Buku TO yang telah disediakan',
                        'Approval pengajuan TO sesuai SOP',
                        'Proses TO maksimal H+1 - (Wajib Photo "Tampak Imei, Petugas yang membawa, dan Buku TO")',
                        'Input TO stok barang di "Gform TO & COD"',
                        'Pengajuan dilampirkan ke WA Grup "TO Antar Toko ke Toko"',
                    ],
                    'Transaksi Cash On Delivery (COD) & Cash By Delivery (CBD)' => [
                        'Kesesuaian approval penjualan COD',
                        'Tertib pencatatan COD di "Buku COD" sesuai limit otorisasi (< 5jt RSC, 5-10jt RSC & RSM, > 10jt RSM, > 20jt wajib persetujuan COO)',
                        'COD tidak diperbolehkan menginap, wajib ada approval',
                        'Transaksi iPhone di luar toko wajib CBD',
                    ],
                    'Penyimpanan Barang di Gudang dan Display' => [
                        'Kesesuaian penyimpanan barang HP & ACC di Etalase Display',
                        'Kesesuaian Body Checking',
                        'Restricted area gudang/brankas, selain RSH dan FL tidak diizinkan masuk ke area gudang tanpa sepengetahuan RSH dan FL',
                        'CCTV mengarah pada area Penjualan, Meja Kasir, Area Gudang, serta Pintu Masuk Keluar',
                        'Kunci dan Keamanan Toko',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-retail-auto-ev',
                'name'            => 'Audit Retail — Auto EV',
                'description'     => 'Checklist operasional toko retail Auto EV (sepeda listrik, sparepart, leasing, SO, TO, COD, display).',
                'store_type_code' => null,
                'sections'        => [
                    'Transaksi dan Penyetrukan' => [
                        'Setiap transaksi customer wajib distruk saat itu juga (H+0)',
                        'Setiap transaksi yang terjadi di toko wajib dicatat di "Buku Customer" yang telah disediakan',
                    ],
                    'Pembayaran Non Tunai' => [
                        'Pembayaran EDC dan Transfer Konfirmasi ke Finance',
                        'Pembayaran via EDC wajib cetak bukti transaksi dari EDC 2 rangkap (masing-masing untuk toko dan customer)',
                        'Pembayaran via Transfer wajib konfirmasi ke finance secara realtime',
                        'Sebelum tutup toko cetak settlement setiap EDC yang ada di toko',
                    ],
                    'Transaksi Leasing' => [
                        'Setiap transaksi Leasing wajib Check SJ',
                        'Proses transaksi Leasing harus sesuai dengan tanggal transaksi serta melampirkan bukti transaksi dari Aplikasi',
                    ],
                    'Uang Penjualan dan Uang Modal' => [
                        'Kesesuaian uang penjualan dan uang modal - Memastikan uang penjualan telah sesuai dengan uang fisik, dan tidak menggunakan uang modal untuk kepentingan pribadi',
                    ],
                    'Stock Opname (SO) Daily Toko Auto EV' => [
                        'Daily SO Unit Sepeda Listrik',
                        'SO sparepart 2 hari sekali dijalankan',
                        'Pencatatan Unit Aging dan kendala / kerusakan yang belum diselesaikan',
                        'Pencatatan Unit Servis dari customer kendala / kerusakan yang belum diselesaikan',
                        'Daily report SO di grup WA dijalankan',
                    ],
                    'Transfer Order (TO) Antar Toko' => [
                        'Setiap perpindahan stok barang antar toko atau retur wajib dicatat di Buku TO yang telah disediakan',
                        'Approval pengajuan TO sesuai SOP',
                        'Proses TO maksimal H+1 - (Wajib Photo "Tampak Imei, Petugas yang membawa, dan Buku TO")',
                        'Pengajuan dilampirkan ke WA Grup "TO ANTAR TOKO AUTO EV"',
                    ],
                    'Transaksi Cash On Delivery (COD)' => [
                        'Kesesuaian approval penjualan COD, dengan membayar DP terlebih dahulu',
                        'COD tidak diperbolehkan menginap, wajib ada approval',
                    ],
                    'Penyimpanan Barang di Gudang dan Display' => [
                        'Tertib penempatan unit sepeda listrik yang rapih di gudang maupun display',
                        'CCTV mengarah pada area Penjualan, Meja Kasir, Area Gudang, serta Pintu Masuk Keluar',
                        'Kunci dan Keamanan Toko',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-distribusi-gudang',
                'name'            => 'Audit Distribusi (Gudang)',
                'description'     => 'Checklist tim gudang distribusi (Operational/Visit maupun Virtual), termasuk bagian khusus Gudang Online dan RMA.',
                'store_type_code' => 'gudang',
                'sections'        => [
                    'Penerimaan Barang' => [
                        'Memeriksa kesesuaian alamat pada resi dengan alamat pada sistem',
                        'Memeriksa jumlah unit sesuai Surat Jalan/Resi',
                        'Memeriksa kondisi fisik packing barang',
                        'Menginformasikan barang datang di WhatsApp Group',
                        'Melakukan input penerimaan PO pada sistem',
                        'Membuat Berita Acara apabila terdapat selisih/kerusakan',
                    ],
                    'Penyimpanan Barang' => [
                        'Barang ditempatkan sesuai lokasi penyimpanan (bin/rack)',
                        'Barang diberi label dengan benar',
                        'Tidak ada barang berada di luar lokasi penyimpanan',
                    ],
                    'Proses Order — Picking' => [
                        'Picking List dibuat sesuai order',
                        'Barang dipicking sesuai Picking List',
                        'Kode barang, varian, dan jumlah telah diverifikasi',
                        'Barang diserahkan ke tim packing beserta Surat Jalan',
                    ],
                    'Proses Order — Packing' => [
                        'Packing dilakukan sesuai dengan packing list',
                        'Kode barang, varian, dan Quantity telah diverifikasi sebelum packing',
                        'Kondisi barang dipastikan tidak adanya kerusakan sebelum dikemas',
                        'Jenis packing sesuai dengan standar perusahaan (dus, bubble wrap, segel lakban)',
                        'Label pengiriman ditempel dengan benar',
                        'Pengumpulan barang ke tempat yang sudah disediakan',
                    ],
                    'Proses Order — Pengiriman Barang' => [
                        'Barang dikirim sesuai alamat tujuan',
                        'Jumlah barang sesuai Surat Jalan',
                        'Bukti serah terima telah ditandatangani penerima',
                        'Update pengiriman dikirim ke WhatsApp Group',
                    ],
                    'Transfer Order (TO)' => [
                        'TO dibuat sesuai kebutuhan operasional',
                        'Issue TO telah diproses pada gudang asal',
                        'Receive TO telah diproses pada gudang tujuan',
                        'Tidak terdapat TO yang masih outstanding',
                    ],
                    'Retur' => [
                        'Barang retur diterima dan diverifikasi',
                        'Input retur dilakukan di sistem',
                    ],
                    'Persediaan' => [
                        'Stock opname harian dilakukan',
                        'Selisih stok telah dilaporkan',
                        'Tidak ada barang tanpa identitas/barcode',
                    ],
                    'Kebersihan & Keselamatan Gudang' => [
                        'Area gudang bersih dan rapi',
                        'Jalur evakuasi tidak terhalang barang',
                        'APAR dalam kondisi baik dan mudah diakses',
                        'Lampu dan CCTV area gudang berfungsi',
                    ],
                    'Penutupan Operasional' => [
                        'Seluruh transaksi hari ini telah selesai diinput',
                        'Tidak ada order yang tertinggal tanpa tindak lanjut',
                        'Gudang dikunci sesuai prosedur',
                    ],
                    'Body Checking' => [
                        'Seluruh karyawan yang keluar gudang dilakukan body checking',
                        'Barang bawaan diperiksa',
                        'Tidak adanya pilih kasih / random check',
                        'CCTV area body checking berfungsi',
                        'Area body checking memiliki pencahayaan yang memadai',
                    ],
                    'Gudang Online — Outbound' => [
                        'Jumlah order sesuai dengan dokumen pengiriman',
                        'Memastikan kembali packingan sudah sesuai dengan standar',
                        'Tidak ada barang keluar tanpa verifikasi',
                    ],
                    'Gudang Online — Penanganan Cancel' => [
                        'Data cancel diperiksa pada Seller Center',
                        'Forecast cancel diperbarui',
                        'Final Statement cancel diperbarui',
                        'Barang cancel dipindahkan sesuai alur gudang',
                    ],
                    'Gudang Online — Retur' => [
                        'Forecast dan Final Statement retur diperbarui',
                    ],
                    'RMA — Penerimaan Fisik dan Budget VS Sell In' => [
                        'Unit lengkap dengan packaging (Dustbox) di gudang SMI',
                        'Budget 3,4% di Audit Finance SMI dan Gudang SMI',
                        'Proses TO sistem, pengiriman dan penerimaan fisik di HO Cirebon sesuai',
                        'Penerimaan dokumen, klaim dan kondisi barang klaim sesuai',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-kospin-kspps',
                'name'            => 'Audit Kospin — KSPPS',
                'description'     => 'Checklist audit cabang KSPPS (Gadai Emas & HP, Teller, Cash Opname, Rekonsiliasi, Tabungan, Admin, IT, Barang Cetakan).',
                'store_type_code' => null,
                'sections'        => [
                    'Berkas Gadai Emas dan HP' => [
                        'Ceklist kelengkapan berkas (Form aplikasi gadai/HP, perincian taksiran & admin, form hasil uji taksir, FC KTP, nota debit/kredit, FC surat bukti gadai, TT surat bukti, persetujuan pembiayaan, PO, foto jaminan, jadwal & riwayat angsuran, foto akad, LTV, deviasi LTV)',
                        'Kerapihan filing',
                        'Ceklist kelengkapan berkas gadai HP',
                    ],
                    'Stock Jaminan Gadai' => [
                        'Kesesuaian fisik emas dan HP vs data sistem',
                        'Kesesuaian bilyet vs data sistem',
                        'Kesesuaian nama anggota vs data sistem',
                        'Penyimpanan jaminan di brankas sesuai dengan no rekening anggota',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                    ],
                    'Taksiran Gadai' => [
                        'Kesesuaian fisik emas vs data sistem',
                        'Kesesuaian (Gramasi, karatase)',
                        'Kesesuaian merk dan type HP',
                        'Penyimpanan jaminan di brankas sesuai dengan no rekening anggota',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                    ],
                    'Audit Biaya Operasional dan Transaksi Teller' => [
                        'Kesesuaian nota/kwitansi dengan form pengajuan biaya, quantity, nominal, akun biaya/kas/bank/rekening koran, jurnal, kelengkapan dokumen & tanda tangan',
                        'Kesesuaian slip setor, slip tarik, slip transfer (TTD anggota & teller lengkap), nominal sesuai, penarikan > 5jt wajib FC KTP, maksimal 50jt per 1x transaksi',
                    ],
                    'Cash Opname' => [
                        'Kesesuaian nominal uang dengan laporan kas teller dan khasanah, laporan verbal, neraca akhir/awal hari, buku besar, cek AKA AKP',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                        'Kerapihan dan kebersihan ruangan brankas',
                    ],
                    'Rekonsiliasi Bank dan SMS Pay' => [
                        'Kesesuaian data laporan rekening simpanan pada bank di IBS dengan rekening koran (Mandiri, BCA dll)',
                        'Kesesuaian pada excel (HARGA_JUAL, QTY, SALDO_AKHIR_TOKO, MODUL, SALDO_AKHIR_SUPPLIER) dengan rekening',
                    ],
                    'Tabungan' => [
                        'Kesesuaian data tabungan dengan sistem IBS',
                    ],
                    'Administratif dan System' => [
                        'Data nominatif sesuai dengan fisik',
                        'Ketersediaan SOP dan Approval dari pemberi wewenang',
                        'Ketersediaan surat kuasa',
                        'Ketersediaan Approval deviasi',
                    ],
                    'IT' => [
                        'Checklist server',
                        'Monitoring user',
                        'Backup data',
                        'Monitoring maintenance software dan hardware',
                        'Monitoring CCTV',
                    ],
                    'Barang Cetakan' => [
                        'Slip transfer',
                        'Buku Tabunganku dan tabungan gold',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-kospin-kospin',
                'name'            => 'Audit Kospin — KOSPIN',
                'description'     => 'Checklist audit cabang KOSPIN (SHM, SMILE, SIMKA, Fiducia, BPKB, Teller, Cash Cabang, NPL, Notaris, HR GA, Legal, IT).',
                'store_type_code' => null,
                'sections'        => [
                    'Berkas SHM' => [
                        'Ceklist kelengkapan berkas SHM (Provisi, deviasi, PK, KTP, KK, Surat Nikah, NPWP, FC PBB, FC SHM, IMB, Suket beda lokasi, LPJ appraisal, SLIK OJK, addendum SPK, HT vs plafon, analisis kredit, foto akad/jaminan/usaha, jadwal angsuran)',
                        'Kerapihan filing',
                    ],
                    'Berkas SMILE' => [
                        'Ceklist kelengkapan berkas (Form aplikasi Smile, perincian taksiran & admin, uji taksir, FC KTP, nota debit/kredit, FC surat bukti Smile, TT, persetujuan, PO, foto jaminan/akad, jadwal & riwayat angsuran, LTV & deviasi)',
                        'Kerapihan filing',
                    ],
                    'Penempatan & Pencairan SIMKA' => [
                        'Ceklist kelengkapan berkas (TT Pengurus, TT Kacab, form aplikasi, nota debit/kredit, surat deviasi, FC KTP, bilyet = nota sistem, rate, jangka waktu)',
                        'Kerapihan filing',
                        'Kelengkapan bilyet',
                        'Pemeriksaan Pajak SIMKA (kesesuaian total SIMKA kena pajak vs pembayaran pajak SIMKA)',
                    ],
                    'Stock Jaminan SMILE' => [
                        'Kesesuaian fisik emas vs data sistem',
                        'Kesesuaian bilyet vs data sistem',
                        'Kesesuaian nama anggota vs data sistem',
                        'Penyimpanan jaminan di brankas sesuai dengan no rekening anggota',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                    ],
                    'Penyimpanan Jaminan SHM' => [
                        'Kesesuaian fisik SHM vs data sistem (SKMHT, APHT, SHT, HT1-HT3, total HT vs pinjaman, nilai pasar, nilai likuidasi)',
                        'Kesesuaian nama anggota vs data sistem',
                        'Penyimpanan jaminan di brankas sesuai dengan no rekening anggota',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                        'Cek asuransi kebakaran jaminan (polis aktif, nilai pertanggungan, banker clause, perpanjangan, atau deviasi)',
                        'Cek APHT mencukupi (125% dari plafon pinjaman) / covernote notaris bila belum selesai',
                        'Untuk jaminan SHGB, cek jatuh temponya apakah sudah dekat',
                        'Berkas tersusun berurut, copy dokumen jelas dan lengkap',
                    ],
                    'Berkas Fiducia' => [
                        'Ceklist kelengkapan berkas (Surat Pernyataan, FC KK, Buku Nikah/Cerai, PK, SKMA, Nota D/K, Persetujuan, NAP, Ket. Karyawan/Slip Gaji/SKU, Foto Usaha/Jaminan/Akad, Form Pengajuan, Jadwal & Riwayat Angsuran, TT Fiducia)',
                        'Kerapihan filing',
                        'Cek pengikatan fiducianya apakah notarial atau unnotarial sesuai persetujuan kredit',
                    ],
                    'Berkas dan Fisik BPKB' => [
                        'Kesesuaian fisik BPKB vs data sistem',
                        'Kesesuaian nama anggota vs data sistem',
                        'Penyimpanan BPKB di brankas sesuai dengan no rekening anggota',
                        'Kesesuaian deskripsi BPKB dengan data sistem',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                        'Pemblokiran BPKB ke kantor polisi sudah dilakukan dan ada surat blokir',
                    ],
                    'Taksiran SMILE' => [
                        'Kesesuaian fisik emas vs data sistem',
                        'Kesesuaian (Gramasi, karatase)',
                        'Penyimpanan jaminan di brankas sesuai dengan no rekening anggota',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Dual custody & log book',
                    ],
                    'Biaya Operasional dan Transaksi Teller' => [
                        'Kesesuaian nota/kwitansi dengan form pengajuan biaya, quantity, nominal, akun biaya/kas/bank/rekening koran, jurnal, kelengkapan dokumen & tanda tangan',
                        'Kesesuaian slip setor, slip tarik, slip transfer (TTD anggota & teller lengkap), nominal sesuai, penarikan > 5jt wajib FC KTP, maksimal 50jt per 1x transaksi',
                    ],
                    'Cash Cabang' => [
                        'Kesesuaian nominal uang dengan laporan kas teller dan khasanah, laporan verbal, neraca akhir/awal hari, buku besar, cek AKA AKP',
                        'Kesesuaian keluar masuk uang vs bukti transaksi',
                        'Keamanan brankas (kunci, no kombinasi)',
                        'Ceklist pemegang kunci/kombinasi & surat pernyataan masing-masing pemegang',
                        'Dual custody & log book',
                        'Sampling cek CCTV kesesuaian catatan pada log book',
                        'Audit fisik dahulu sebelum cek rekaman CCTV',
                        'Kerapihan dan kebersihan ruangan brankas',
                    ],
                    'Rekonsiliasi Bank' => [
                        'Kesesuaian data laporan rekening simpanan pada bank di IBS dengan rekening koran (Mandiri, BCA dll)',
                    ],
                    'Visit Anggota Mikro' => [
                        'Kesesuaian nama anggota, jaminan, pinjaman, tenor, angsuran dengan sistem',
                        'Anggota yang terlambat (masuk NPL) sudah dikoordinasikan dengan cabang',
                    ],
                    'Penanganan NPL' => [
                        'Monitoring NPL, pemburukan dan macet',
                        'Monitoring Surat Peringatan ke anggota bermasalah',
                        'Monitoring pendaftaran, proses, pelaksanaan & realisasi lelang',
                    ],
                    'Jaminan Dalam Proses Notaris' => [
                        'Kesesuaian surat bukti dari notaris dengan jaminan yang dibiayai',
                        'Dokumen berada di notaris tanpa update progress (keterlambatan < 30 hari)',
                    ],
                    'Tabungan' => [
                        'Kesesuaian data tabungan dengan sistem IBS',
                    ],
                    'HR & GA' => [
                        'Monitoring lembur, cuti dan absensi',
                        'Pengarsipan PKWT',
                        'Laporan BPJS Ketenagakerjaan & Kesehatan',
                        'Pengarsipan Jaminan kerja dan surat penjamin',
                        'Monitoring surat peringatan',
                        'Monitoring exit clearance',
                        'Data karyawan aktif dan non aktif',
                        'Monitoring aset perusahaan',
                        'Ceklis kondisi kebersihan gedung dan kantor',
                    ],
                    'Legal' => [
                        'Monitoring lending pemburukan & macet',
                        'Perilisan & monitoring surat peringatan ke anggota',
                        'Pendaftaran, proses & realisasi pelaksanaan lelang',
                    ],
                    'IT' => [
                        'Checklist server',
                        'Monitoring user',
                        'Backup data',
                        'Monitoring maintenance software dan hardware',
                        'Monitoring CCTV',
                    ],
                    'Barang Cetakan' => [
                        'Slip transfer',
                        'Buku Tabunganku dan tabungan gold',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-lifestyle-fnb',
                'name'            => 'Audit Life Style — F&B',
                'description'     => 'Checklist audit outlet F&B (Ulon, Penta, J Chicken, Momoyo, Luuca, Grand Monde).',
                'store_type_code' => null,
                'sections'        => [
                    'Fasad & Entrance' => [
                        'Papan nama / signage — jelas, nyala, tidak rusak',
                        'Pintu masuk — bersih, mudah dibuka',
                        'Area parkir/drop-off — rapih, pencahayaan cukup',
                        'Etalase / menu display — bersih, menu terlihat, tidak pudar',
                    ],
                    'Lobby & Dining Area' => [
                        'Meja & kursi — stabil, bersih, tidak berdebu',
                        'Lantai — bersih, tidak licin, tidak ada noda',
                        'Lampu — semua nyala, warna konsisten',
                        'AC/ventilasi — suhu nyaman (22-25°C), tidak bocor',
                        'Musik/audio — volume wajar, tidak noise',
                        'Dekorasi — rapih, tidak usang, sesuai branding',
                        'Toilet tamu — bersih, kloset berfungsi, tisu & sabun terisi',
                        'Wastafel — air mengalir, sabun antiseptik ada, tisu kering',
                    ],
                    'Dapur (Back of House)' => [
                        'Kebersihan overall — lantai kering, exhaust hood berfungsi',
                        'Pisahan area mentah vs matang (cross-contamination dicegah)',
                        'Kulkas/chiller — suhu ≤ 5°C (dengan log record)',
                        'Freezer — suhu ≤ -18°C',
                        'Label tanggal — semua bahan baku berlabel FEFO',
                        'Minyak goreng — tidak hitam/tengik, jadwal ganti tercatat',
                        'APAR & P3K — lokasi terlihat, segel utuh, obat tidak kadaluarsa',
                        'Limbah — tempat sampah tertutup, tidak penuh',
                        'Seragam staff — apron bersih, topi/hairnet, sarung tangan',
                        'Sertifikat hygiene (PIRT/SLH) — terpajang atau siap tunjuk',
                    ],
                    'Kasir & Service Counter' => [
                        'POS/kasir — bersih, kertas printer cukup, koneksi stabil',
                        'Menu fisik & digital — cocok, harga terupdate',
                        'Display makanan/minuman (showcase) — lampu nyala, suhu sesuai',
                        'Staff frontliner — seragam rapih, nametag, attitude ramah',
                    ],
                    'Dokumen & Admin' => [
                        'Sertifikat Halal (jika relevan) — berlaku, terpampang',
                        'Checklist kebersihan harian — tercatat, tidak bolong',
                        'Waste - form pengajuan dengan foto di group',
                        'Nota/SJ - nota pembelian dan PO SJ tersusun rapih',
                    ],
                    'Gudang' => [
                        'Gudang selalu terkunci',
                        'Hak akses gudang sesuai otorisasi',
                        'Penempatan barang - kesesuaian penyimpanan barang, FIFO dan FEFO',
                        'Stock Opname - daily SO/weekly',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-lifestyle-padel',
                'name'            => 'Audit Life Style — Padel',
                'description'     => 'Checklist audit outlet Padel (PadelNis).',
                'store_type_code' => null,
                'sections'        => [
                    'Fasad & Resepsionis' => [
                        'Signage — jelas, terlihat dari jalan',
                        'Resepsionis — staff siaga, sistem booking terlihat',
                    ],
                    'Lapangan / Court Padel' => [
                        'Lantai lapangan — bersih, tidak licin, tidak retak',
                        'Dinding kaca/pagar — bersih, tidak pecah, pantulan normal',
                        'Jaring/net — tinggi standar, tidak kendor',
                        'Lampu lapangan — semua nyala, terang merata',
                        'Garis lapangan — masih jelas, tidak pudar',
                        'Drainase (outdoor/semi) — lancar, tidak becek',
                        'Keamanan pinggir lapangan — tidak ada benda tajam',
                        'Scoreboard — berfungsi',
                    ],
                    'Peralatan (Sewa)' => [
                        'Raket — senar tegang wajar, frame tidak retak',
                        'Bola padel — tekanan sesuai, stok cukup',
                        'Loker penyewaan — bersih, kunci aman',
                    ],
                    'Ruang Ganti & Toilet' => [
                        'Ruang ganti — bersih, lantai kering',
                        'Shower — air panas/dingin berfungsi, sabun terisi',
                        'Toilet — bersih, tisu & sabun ada',
                        'Kunci loker — tersedia, aman',
                    ],
                    'Cafe / Mini Bar' => [
                        'Minuman kemasan/Snack — masih berlaku, suhu sesuai',
                        'Meja & kursi — bersih, stabil',
                        'Tempat sampah — terpilah, tidak penuh',
                    ],
                    'Keamanan & Keselamatan' => [
                        'APAR — lokasi terlihat, tekanan OK',
                        'P3K — kotak lengkap, obat tidak kadaluarsa',
                        'CCTV — area lapangan & parkir terpantau',
                        'Jalur evakuasi — jelas, tidak terhalang',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-lifestyle-playground',
                'name'            => 'Audit Life Style — Playground',
                'description'     => 'Checklist audit arena Playground (Joyzaria).',
                'store_type_code' => null,
                'sections'        => [
                    'Keselamatan Umum' => [
                        'Pagar/perimeter utuh, tidak ada lubang/kerusakan',
                        'Pintu masuk keluar berfungsi, kunci aman, mudah dibuka darurat',
                        'Tanda peringatan & aturan main terpampang jelas (bahasa Indonesia + gambar)',
                        'Petugas/penjaga area playground hadir & alert',
                        'First aid kit (P3K) lengkap, terjangkau, tidak kadaluarsa',
                        'Nomor darurat terpampang (RS, pemadam, polisi, manajemen)',
                    ],
                    'Permukaan & Lantai' => [
                        'Permukaan peluncuran/landing (karet, pasir, dll) tebal & merata',
                        'Tidak ada lubang, batu tajam, kaca, sampah berbahaya',
                        'Drainase baik, tidak tergenang air',
                        'Permukaan tidak licin saat basah',
                        'Batas area permainan jelas (border)',
                    ],
                    'Peralatan Mainan' => [
                        'Perosotan (slide) — struktur kokoh, tidak retak, ujung melengkung aman',
                        'Ayunan — rantai/tali kuat, dudukan utuh, jarak aman antar ayunan',
                        'Jungle gym/monkey bar — baut ketat, tidak goyang, pegangan tidak licin',
                        'Merry-go-round/putaran — berputar halus, tidak bergesek, stopper jalan',
                        'Seesaw — fulcrum stabil, dudukan tidak pecah, handle aman',
                        'Trambolin (jika ada) — per utuh, safety net utuh, frame tidak bengkok',
                        'Sand pit — pasir bersih, tidak lumpur, kedalaman cukup (≥ 30cm)',
                        'Playhouse/tenda — struktur stabil, tidak ada paku/baut menonjol',
                        'Semua baut/mur ketat, tidak ada yang longgar/rusak',
                        'Tidak ada sudut tajam atau celah terjepit jari',
                        'Warna cat tidak mengelupas dan non-toksik (standar SNI)',
                    ],
                    'Kebersihan & Higiene' => [
                        'Tempat sampah cukup, tertutup, tidak penuh',
                        'Tidak ada genangan air / sarang nyamuk',
                        'Toilet/wastafel terdekat bersih, air & sabun tersedia',
                        'Tisu/pembersih tersedia di area bermain',
                    ],
                    'Dokumentasi & SOP' => [
                        'Checklist harian terisi & ditandatangani petugas',
                        'Log insiden/cedera tercatat & di-follow up',
                        'Jadwal maintenance berkala (mingguan/bulanan) ada & dieksekusi',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-lifestyle-billiard',
                'name'            => 'Audit Life Style — Billiard',
                'description'     => 'Checklist audit outlet Billiard (Maxi Cirebon & Maxi Ciledug).',
                'store_type_code' => null,
                'sections'        => [
                    'Fasad & Entrance' => [
                        'Signage — nyala, huruf lengkap',
                        'Pintu & security gate — berfungsi',
                        'Parkir — cukup terang, ada petugas jaga',
                        'Rambu — dilarang merokok, kapasitas, jalur evakuasi',
                    ],
                    'Billiard Area (Main Hall)' => [
                        'Meja billiard — kain rata, bedak cukup, kantong tidak aus',
                        'Lampu meja — semua nyala, terang merata',
                        'Stik cue — lurus, tip bagus, jumlah sesuai standar',
                        'Segitiga rack — rapih, tidak renggang',
                        'Kapur/chalk — terisi, tidak kering',
                        'Lantai — bersih, tidak licin',
                        'AC & sirkulasi — adem, tidak pengap',
                        'Tempat duduk penonton — bersih, stabil',
                    ],
                    'Area Bar / Minuman' => [
                        'Meja bar — bersih, tidak lengket',
                        'Lemari pendingin — suhu dingin, pintu rapat',
                        'Peralatan minum — gelas bersih, tidak pecah',
                        'Wastafel/sink — bersih, air mengalir',
                    ],
                    'Toilet & Area Service' => [
                        'Toilet — bersih, tisu & sabun terisi',
                        'Loker/penitipan barang — berfungsi, kunci terjamin',
                        'Smoking area (jika ada) — ventilasi baik',
                    ],
                    'Keamanan & Keselamatan' => [
                        'APAR — terlihat, segel utuh, tekanan hijau',
                        'CCTV — semua kamera nyala, rekaman tersimpan',
                        'Satpam/petugas keamanan — standby, seragam',
                        'Sound system — volume wajar, tidak noise',
                    ],
                    'Dokumen' => [
                        'Izin usaha (SIUP/NIB/SKP-KL) — berlaku',
                        'Izin tempat hiburan / izin jam operasional malam',
                        'Sertifikat laik fungsi (SLF) gedung',
                        'Surat izin keramaian (jika ada event)',
                    ],
                ],
            ],
            [
                'slug'            => 'audit-lifestyle-back-office',
                'name'            => 'Audit Life Style — Back Office',
                'description'     => 'Checklist audit Back Office Life Style / MSG (Purchasing, IT, Finance, GA).',
                'store_type_code' => null,
                'sections'        => [
                    'Purchasing' => [
                        'Kesesuaian input PO dengan Invoice/nota',
                        'Kesesuaian barang datang vs pesanan dan delivery ontime',
                        'Penanganan overstock, Product Slow, non moving dan discontinue',
                    ],
                    'IT' => [
                        'Proses setting harga sesuai otorisasi (persetujuan)',
                        'Monitoring CCTV',
                        'Monitoring user CSA',
                        'Backup data',
                        'Monitoring maintenance software dan hardware',
                        'Upload Penjualan dan waste H+1',
                    ],
                    'Finance' => [
                        'Rekonsiliasi kas (penjualan vs setoran, kesesuaian saldo)',
                        'Kesesuaian transaksi non tunai (EDC dan transfer vs mutasi bank)',
                        'Pencatatan mutasi kas',
                        'Closing cash harian dan cash opname',
                        'Penyimpanan bukti transaksi',
                        'Approval pengajuan (realisasi kas dan kesesuaian nota transaksi)',
                        'Approval pembayaran ke vendor/supplier kesesuaian dengan invoice tagihan',
                    ],
                    'GA' => [
                        'Monitoring aset perusahaan',
                        'Ceklis kondisi kebersihan gedung dan kantor',
                        'Transaksi pembelian vendor (minimal 3 pembanding offline / online rating minimal 4,5 harga termurah & transaksi terbanyak)',
                        'Monitoring BAST',
                        'Monitoring MyPertamina',
                    ],
                ],
            ],
        ];

        $templateOrder = 1;
        foreach ($definitions as $def) {
            $template = ChecklistTemplate::updateOrCreate(
                ['slug' => $def['slug']],
                [
                    'name'            => $def['name'],
                    'description'     => $def['description'],
                    'store_type_code' => $def['store_type_code'],
                    'is_active'       => true,
                    'sort_order'      => $templateOrder++,
                ]
            );

            $secOrder = 1;
            foreach ($def['sections'] as $sectionTitle => $items) {
                $section = $template->sections()->firstOrCreate(
                    ['title' => $sectionTitle],
                    [
                        'sort_order' => $secOrder,
                        'is_active'  => true,
                    ]
                );
                $secOrder++;

                $itemOrder = 1;
                foreach ($items as $label) {
                    $section->items()->firstOrCreate(
                        ['label' => mb_substr($label, 0, 500)],
                        [
                            'sort_order' => $itemOrder,
                            'is_active'  => true,
                        ]
                    );
                    $itemOrder++;
                }
            }
        }
    }
}
