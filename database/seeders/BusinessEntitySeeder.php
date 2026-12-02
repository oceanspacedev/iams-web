<?php

namespace Database\Seeders;

use App\Models\BusinessEntity;
use Illuminate\Database\Seeder;

class BusinessEntitySeeder extends Seeder
{
    public function run(): void
    {
        $entities = [
            [
                'name'        => 'PT COMPLETE SOLUSI NUSANTARA',
                'legal_name'  => 'PT COMPLETE SOLUSI NUSANTARA',
                'letter_code' => 'CSN',
                'address'     => 'Jl. Tuparev No. 109F, Kertawinangun, Kedawung – Cirebon',
                'phone'       => '0231-8332833',
                'logo_path'   => 'images/letterheads/csn.png',
                'is_active'   => true,
                'sort_order'  => 1,
            ],
            [
                'name'        => 'TOKO MAS / AFILIASI',
                'legal_name'  => 'TOKO MAS AN AN',
                'letter_code' => 'TM',
                'address'     => 'Jl. Lapang Bola No. 57 – Ciledug, Kab. Cirebon',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/tm.png',
                'is_active'   => true,
                'sort_order'  => 2,
            ],
            [
                'name'        => 'PT. SATU MEDIA INDONESIA',
                'legal_name'  => 'PT SATU MEDIA INDONESIA',
                'letter_code' => 'SMI',
                'address'     => 'Jl. Petratean No. 11 RT 004 RW 005, Pekalipan, Kota Cirebon, Jawa Barat',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/smi.png',
                'is_active'   => true,
                'sort_order'  => 3,
            ],
            [
                'name'        => 'CV. TOP SELULAR',
                'legal_name'  => 'CV. TOP SELULAR',
                'letter_code' => 'TOP',
                'address'     => 'Jl. Petratean No. 11, RT 001 RW 005, Pekalipan, Kota Cirebon, Jawa Barat 45117',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/top.png',
                'is_active'   => true,
                'sort_order'  => 4,
            ],
            [
                'name'        => 'PT. MEDIA SELULAR INDONESIA',
                'legal_name'  => 'PT. MEDIA SELULAR INDONESIA',
                'letter_code' => 'MSI',
                'address'     => 'Jl. Tuparev No. 109F, Kertawinangun, Kedawung – Cirebon 45153',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/msi.png',
                'is_active'   => true,
                'sort_order'  => 5,
            ],
            [
                'name'        => 'MAJU TECNOLOGI',
                'legal_name'  => 'CV. MAJU TECNOLOGI',
                'letter_code' => 'MT',
                'address'     => 'Rukan Mangga Dua Square Blok H No. 18, Jl. Gunung Sahari Raya No. 1, Kel. Ancol, Kec. Pademangan, Kota Jakarta Utara, DKI Jakarta 14430',
                'phone'       => null,
                'logo_path'   => null,
                'is_active'   => true,
                'sort_order'  => 6,
            ],
            [
                'name'        => 'PT. RETAIL INDONESIA SELALU MAJU',
                'legal_name'  => 'PT. RETAIL INDONESIA SELALU MAJU',
                'letter_code' => 'RISM',
                'address'     => 'Rukan Mangga Dua Square H-18, Ancol, Pademangan Barat, Kota Adm. Jakarta Utara, DKI Jakarta (NPWP: 61.186.183.2-044.000)',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/rism.png',
                'is_active'   => true,
                'sort_order'  => 7,
            ],
            [
                'name'        => 'CV. COMPLETE SELULAR',
                'legal_name'  => 'CV. COMPLETE SELULAR',
                'letter_code' => 'CS',
                'address'     => 'Jl. Tuparev No. 109F, Kertawinangun – Cirebon 45153 Jawa Barat',
                'phone'       => '0231-8332833',
                'logo_path'   => 'images/letterheads/cs.png',
                'is_active'   => true,
                'sort_order'  => 8,
            ],
            [
                'name'        => 'AUTOEV',
                'legal_name'  => null,
                'letter_code' => 'AEV',
                'address'     => null,
                'phone'       => null,
                'logo_path'   => null,
                'is_active'   => true,
                'sort_order'  => 9,
            ],
            [
                'name'        => 'ONLINE',
                'legal_name'  => 'ONLINE',
                'letter_code' => 'ONL',
                'address'     => 'Jl. Tuparev No. 109F - Cirebon 45153 Jawa Barat',
                'phone'       => '0231-2232833',
                'logo_path'   => null,
                'is_active'   => true,
                'sort_order'  => 10,
            ],
            [
                'name'        => 'LAINNYA',
                'legal_name'  => null,
                'letter_code' => 'LN',
                'address'     => null,
                'phone'       => null,
                'logo_path'   => null,
                'is_active'   => true,
                'sort_order'  => 11,
            ],
            [
                'name'        => 'PT. MAJU KENDARAAN LISTRIK INDONESIA',
                'legal_name'  => 'PT. MAJU KENDARAAN LISTRIK INDONESIA',
                'letter_code' => 'MKLI',
                'address'     => 'Jl. Tuparev No. 109F - Cirebon 45153 Jawa Barat (NPWP: 61.764.851.4-455.000)',
                'phone'       => '0231-8332833',
                'logo_path'   => 'images/letterheads/mkli.png',
                'is_active'   => true,
                'sort_order'  => 12,
            ],
            [
                'name'        => 'AUDIT FINANCE',
                'legal_name'  => 'AUDIT FINANCE',
                'letter_code' => 'AF',
                'address'     => null,
                'phone'       => null,
                'logo_path'   => null,
                'is_active'   => true,
                'sort_order'  => 13,
            ],
            [
                'name'        => 'CV. MITRA COMPLETE SELULAR',
                'legal_name'  => 'CV. MITRA COMPLETE SELULAR',
                'letter_code' => 'MCS',
                'address'     => 'Jl. Merdeka Barat No. 66 RT 001 RW 001, Ciledug Kulon, Kab. Cirebon',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/mcs.png',
                'is_active'   => true,
                'sort_order'  => 14,
            ],
            [
                'name'        => 'CV. DISTRIBUSI SEJAHTERA SELALU',
                'legal_name'  => 'CV. DISTRIBUSI SEJAHTERA SELALU',
                'letter_code' => 'DSS',
                'address'     => 'Jl. Mangga No. 33 RT/RW 004/008, Cihapit, Bandung Wetan, Kota Bandung, Jawa Barat',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/dss.png',
                'is_active'   => true,
                'sort_order'  => 15,
            ],
            [
                'name'        => 'PT. DATA SELULAR TEKNOLOGI',
                'legal_name'  => 'PT. DATA SELULAR TEKNOLOGI',
                'letter_code' => 'DST',
                'address'     => 'Rukan Mangga Dua Square Nomor 18-21, Jl. Gunung Sahari Raya Blok H No. 1, Kel. Ancol, Kec. Pademangan, Jakarta Utara, DKI Jakarta',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/dst.png',
                'is_active'   => true,
                'sort_order'  => 16,
            ],
            [
                'name'        => 'PT. MARI SUKSES GEMILANG',
                'legal_name'  => 'PT. MARI SUKSES GEMILANG',
                'letter_code' => 'MSG',
                'address'     => 'Jl. Fatahillah No. 203, Blok Lemahabang RT 018 RW 004, Megu Gede, Weru, Kab. Cirebon, Jawa Barat',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/msg.png',
                'is_active'   => true,
                'sort_order'  => 17,
            ],
            [
                'name'        => 'COMPLETE MULIA',
                'legal_name'  => 'COMPLETE MULIA',
                'letter_code' => 'CM',
                'address'     => 'Jl. Pahlawan No. 230, Kec. Arjawinangun, Kab. Cirebon',
                'phone'       => '0811-2110-0111',
                'logo_path'   => 'images/letterheads/cm.png',
                'is_active'   => true,
                'sort_order'  => 18,
            ],
            [
                'name'        => 'COMPLETE KULINARI',
                'legal_name'  => 'COMPLETE KULINARI',
                'letter_code' => 'CK',
                'address'     => 'Jl. Merdeka Barat No. 36, Ciledug, Cirebon',
                'phone'       => '(0231) 6650888 / +62 811-2000-7275',
                'logo_path'   => 'images/letterheads/ck.png',
                'is_active'   => true,
                'sort_order'  => 19,
            ],
            [
                'name'        => 'RESTO AMAZY CHICKEN',
                'legal_name'  => 'RESTO AMAZY CHICKEN',
                'letter_code' => 'AMZ',
                'address'     => 'Jl. Merdeka Barat No. 100B, Jatiseeng, Ciledug - Cirebon',
                'phone'       => '0231-661599',
                'logo_path'   => 'images/letterheads/amz.png',
                'is_active'   => true,
                'sort_order'  => 20,
            ],
            [
                'name'        => 'PT. MAJU MART INDONESIA',
                'legal_name'  => 'PT. MAJU MART INDONESIA',
                'letter_code' => 'MMI',
                'address'     => 'Rukan Mangga Dua Square Blok H 18-19, Jl. Gn. Sahari Raya, Kel. Ancol, Kec. Pademangan, Jakarta Utara, DKI Jakarta',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/mmi.png',
                'is_active'   => true,
                'sort_order'  => 21,
            ],
            [
                'name'        => 'CV. BERSAMA CS',
                'legal_name'  => 'CV. BERSAMA CS',
                'letter_code' => 'BCS',
                'address'     => 'Jl. MT. Haryono No. 45 RT 01 RW 03, Cipeujeuh Wetan, Lemahabang, Cirebon (NPWP: 82.464.920.6-426.000)',
                'phone'       => null,
                'logo_path'   => 'images/letterheads/bcs.png',
                'is_active'   => true,
                'sort_order'  => 22,
            ],
        ];

        foreach ($entities as $data) {
            $existing = BusinessEntity::where('name', $data['name'])->first();

            if ($existing) {
                $updates = [];

                foreach (['legal_name', 'letter_code', 'address', 'phone', 'logo_path'] as $field) {
                    if (blank($existing->{$field}) && filled($data[$field])) {
                        $updates[$field] = $data[$field];
                    }
                }

                if (!empty($updates)) {
                    $existing->update($updates);
                }
            } else {
                BusinessEntity::create($data);
            }
        }
    }
}
