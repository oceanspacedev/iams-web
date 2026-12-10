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
