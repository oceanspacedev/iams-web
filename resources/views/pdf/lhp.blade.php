<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>LHP - {{ $docNumber }}</title>
    <style>
        @if(file_exists(storage_path('fonts/arial.ttf')))
        @font-face {
            font-family: 'ArialCustom';
            font-weight: normal;
            font-style: normal;
            src: url("{{ str_replace('\\', '/', storage_path('fonts/arial.ttf')) }}") format('truetype');
        }
        @font-face {
            font-family: 'ArialCustom';
            font-weight: bold;
            font-style: normal;
            src: url("{{ str_replace('\\', '/', storage_path('fonts/arialbd.ttf')) }}") format('truetype');
        }
        @font-face {
            font-family: 'ArialCustom';
            font-weight: normal;
            font-style: italic;
            src: url("{{ str_replace('\\', '/', storage_path('fonts/ariali.ttf')) }}") format('truetype');
        }
        @font-face {
            font-family: 'ArialCustom';
            font-weight: bold;
            font-style: italic;
            src: url("{{ str_replace('\\', '/', storage_path('fonts/arialbi.ttf')) }}") format('truetype');
        }
        @endif

        @page {
            size: A4 landscape;
            margin: 12mm 12mm 14mm 12mm;
        }

        body {
            font-family: 'ArialCustom', Arial, Helvetica, sans-serif;
            font-size: 9.5px;
            line-height: 1.45;
            color: #111827;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        /* Kop Surat Badan Usaha */
        .kop-wrap {
            border-bottom: 2.5px solid #111827;
            padding-bottom: 2px;
            margin-bottom: 8px;
        }

        .kop-inner {
            border-bottom: 0.75px solid #111827;
            padding-bottom: 6px;
        }

        .kop-table td {
            vertical-align: middle;
            padding: 0;
        }

        .kop-logo {
            max-height: 44px;
            max-width: 124px;
            display: block;
        }

        .kop-name {
            font-size: 13pt;
            font-weight: bold;
            color: #111827;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            line-height: 1.2;
        }

        .kop-detail {
            font-size: 8.5pt;
            color: #374151;
            margin-top: 2px;
            line-height: 1.3;
        }

        .title-block {
            text-align: center;
            margin: 4px 0 10px 0;
            padding-bottom: 6px;
            border-bottom: 1px solid #d1d5db;
        }

        .title-main {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #111827;
            margin: 0;
        }

        .title-meta {
            font-size: 8.5pt;
            color: #374151;
            margin-top: 2px;
        }

        .identity-table {
            border-bottom: 1px solid #d1d5db;
            margin-bottom: 14px;
        }

        .identity-table td {
            padding: 2px 4px 2px 0;
            vertical-align: top;
            font-size: 9px;
        }

        .id-label {
            width: 13%;
            color: #6b7280;
        }

        .id-sep {
            width: 1.5%;
            color: #9ca3af;
            text-align: center;
        }

        .id-val {
            width: 35.5%;
            color: #111827;
        }

        .section-heading {
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #111827;
            border-bottom: 1px solid #9ca3af;
            padding-bottom: 4px;
            margin: 14px 0 8px 0;
        }

        .summary-table {
            border: 1px solid #d1d5db;
            margin-bottom: 12px;
        }

        .summary-table td {
            width: 25%;
            border-right: 1px solid #d1d5db;
            padding: 8px 10px;
            vertical-align: top;
        }

        .summary-table td:last-child {
            border-right: none;
        }

        .sum-label {
            font-size: 8px;
            color: #6b7280;
            margin-bottom: 2px;
        }

        .sum-main {
            font-size: 10.5px;
            font-weight: bold;
            color: #111827;
        }

        .sum-sub {
            font-size: 8px;
            color: #4b5563;
            margin-top: 2px;
        }

        .matrix-table {
            table-layout: fixed;
            border: 1px solid #9ca3af;
        }

        .matrix-table thead {
            display: table-header-group;
        }

        .matrix-table th {
            background-color: #f3f4f6;
            color: #1f2937;
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 7px 6px;
            border: 1px solid #9ca3af;
            text-align: left;
        }

        .matrix-table td {
            padding: 6px;
            border: 1px solid #d1d5db;
            vertical-align: top;
            font-size: 8.5px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .matrix-table tr {
            page-break-inside: avoid;
        }

        .group-row td {
            background-color: #f9fafb;
            border-top: 1px solid #9ca3af;
            border-bottom: 1px solid #9ca3af;
            font-size: 8.5px;
            font-weight: bold;
            color: #111827;
            padding: 5px 7px;
        }

        .group-count {
            float: right;
            font-weight: normal;
            color: #6b7280;
        }

        .text-center {
            text-align: center;
        }

        .muted {
            color: #6b7280;
            font-size: 8px;
        }

        .bold {
            font-weight: bold;
            color: #111827;
        }

        .keep-together {
            page-break-inside: avoid;
        }

        .conclusion-box {
            border-left: 2px solid #9ca3af;
            padding: 3px 0 3px 10px;
            font-size: 9px;
            color: #1f2937;
            white-space: pre-line;
        }

        .sig-table {
            margin-top: 8px;
        }

        .sig-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 4px 12px 0 12px;
        }

        .sig-role {
            font-size: 8.5px;
            color: #4b5563;
        }

        .sig-space {
            height: 54px;
        }

        .sig-line {
            width: 78%;
            margin: 0 auto 5px auto;
            border-bottom: 1px solid #6b7280;
        }

        .sig-name {
            font-size: 9px;
            font-weight: bold;
            color: #111827;
        }

        .footer-note {
            position: fixed;
            bottom: -8mm;
            left: 0;
            right: 0;
            font-size: 7.5px;
            color: #6b7280;
            text-align: left;
        }
    </style>
</head>
<body>
    @php
        $store = $meta['store'];
        $storeTypeMap = [
            'toko'          => 'Toko Retail',
            'gudang'        => 'Gudang',
            'head_office'   => 'Head Office',
            'gudang_salles' => 'Gudang Sales',
            'instansi'      => 'Instansi',
            'afiliasi'      => 'Afiliasi',
            'lainnya'       => 'Lainnya',
            'hub'           => 'Hub',
        ];
        $typeLabel = $storeTypeMap[$store['type'] ?? ''] ?? ($store['type'] ?? 'Unit');
        $auditNumbersLabel = collect($auditsIncluded)->pluck('audit_number')->implode(', ');
        $formatRp = fn ($amount) => \App\Models\Finding::formatRupiah($amount);
    @endphp

    <div class="footer-note">
        {{ $docNumber }} &bull; {{ $store['name'] ?? '—' }} &bull; Dicetak pada {{ $meta['generated_at'] }}
    </div>

    <!-- Kop Surat Badan Usaha -->
    @include('pdf.partials.kop_surat', [
        'entityName'    => $entityName ?? 'INTERNAL AUDIT MANAGEMENT SYSTEM',
        'entityAddress' => $entityAddress ?? null,
        'entityPhone'   => $entityPhone ?? null,
        'logoDataUri'   => $logoDataUri ?? null,
    ])

    <!-- Judul Laporan -->
    <div class="title-block">
        <div class="title-main">{{ $meta['title'] }}</div>
        <div class="title-meta">
            Nomor: <strong>{{ $docNumber }}</strong>
            &nbsp;|&nbsp;
            Periode: <strong>{{ $meta['period_label'] }}</strong>
            &nbsp;|&nbsp;
            Tanggal Cetak: {{ $meta['generated_at'] }}
        </div>
    </div>

    <!-- Identitas Pemeriksaan -->
    <table class="identity-table">
        <tr>
            <td class="id-label">Toko / Unit</td>
            <td class="id-sep">:</td>
            <td class="id-val"><strong>{{ $store['name'] }}</strong> ({{ $store['code'] }})</td>
            <td class="id-label">Divisi / Kategori</td>
            <td class="id-sep">:</td>
            <td class="id-val"><strong>{{ $meta['categories_label'] }}</strong></td>
        </tr>
        <tr>
            <td class="id-label">Tipe Unit</td>
            <td class="id-sep">:</td>
            <td class="id-val">{{ $typeLabel }}</td>
            <td class="id-label">Jenis Audit</td>
            <td class="id-sep">:</td>
            <td class="id-val">{{ $meta['audit_types_label'] }}</td>
        </tr>
        <tr>
            <td class="id-label">Area / Regional</td>
            <td class="id-sep">:</td>
            <td class="id-val">{{ $store['area'] }} / {{ $store['regional'] }}</td>
            <td class="id-label">Tim Auditor</td>
            <td class="id-sep">:</td>
            <td class="id-val">{{ $meta['auditors_label'] }}</td>
        </tr>
        <tr>
            <td class="id-label">Periode Audit</td>
            <td class="id-sep">:</td>
            <td class="id-val"><strong>{{ $meta['period_label'] }}</strong></td>
            <td class="id-label">No. Surat Tugas</td>
            <td class="id-sep">:</td>
            <td class="id-val">{{ $auditNumbersLabel }}</td>
        </tr>
    </table>

    <!-- I. Ringkasan Hasil Pemeriksaan -->
    <div class="keep-together">
        <div class="section-heading">I. Ringkasan Hasil Pemeriksaan</div>
        <table class="summary-table">
            <tr>
                <td>
                    <div class="sum-label">Cakupan Pemeriksaan</div>
                    <div class="sum-main">{{ $summary['scopes_count'] }} Ruang Lingkup</div>
                    <div class="sum-sub">{{ $summary['audits_count'] }} surat tugas audit</div>
                </td>
                <td>
                    <div class="sum-label">Total Temuan &amp; Status</div>
                    <div class="sum-main">{{ $summary['total_findings'] }} Temuan ({{ $summary['completion_rate'] }}% Closed)</div>
                    <div class="sum-sub">
                        Closed: {{ $summary['by_status']['closed'] }} &bull; Open/Progres: {{ max(0, $summary['total_findings'] - $summary['by_status']['closed']) }}
                    </div>
                </td>
                <td>
                    <div class="sum-label">Tingkat Risiko (Severity)</div>
                    <div class="sum-main" style="font-size: 9px;">
                        Major: {{ $summary['by_severity']['major'] }} &bull; Medium: {{ $summary['by_severity']['medium'] }}
                    </div>
                    <div class="sum-sub">
                        Minor: {{ $summary['by_severity']['minor'] }} &bull; Continuous: {{ $summary['by_severity']['continuous'] }} &bull; Kesesuaian: {{ $summary['by_severity']['kesesuaian'] ?? 0 }}
                    </div>
                </td>
                <td>
                    <div class="sum-label">Dampak Finansial</div>
                    <div class="sum-main" style="font-size: 9px;">NBH: {{ $formatRp($summary['total_loss']) }}</div>
                    <div class="sum-sub">NBL: {{ $formatRp($summary['total_surplus']) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- II. Rincian Temuan Pemeriksaan -->
    <div class="section-heading">II. Rincian Temuan Pemeriksaan</div>

    @if(empty($groups))
        <table class="matrix-table">
            <tr>
                <td class="text-center muted" style="padding: 16px;">
                    Tidak ada temuan tercatat sesuai filter saat ini.
                </td>
            </tr>
        </table>
    @else
        <table class="matrix-table">
            <thead>
                <tr>
                    <th style="width: 5%;" class="text-center">No</th>
                    <th style="width: 10%;" class="text-center">Tanggal</th>
                    <th style="width: 27%;">Uraian Temuan</th>
                    <th style="width: 24%;">Opini &amp; Rekomendasi</th>
                    <th style="width: 8%;" class="text-center">Severity</th>
                    <th style="width: 18%;">Tindak Lanjut</th>
                    <th style="width: 8%;" class="text-center">Status</th>
                </tr>
            </thead>
            @foreach($groups as $group)
                @php
                    $firstItem = $group['items'][0] ?? null;
                    $remainingItems = array_slice($group['items'], 1);
                @endphp
                <tbody class="keep-together">
                    <tr class="group-row">
                        <td colspan="7">
                            <span class="group-count">{{ $group['findings_count'] }} temuan ({{ $group['closed_count'] }} closed)</span>
                            {{ $group['index'] }}. {{ strtoupper($group['scope_name']) }}
                        </td>
                    </tr>
                    @if($firstItem)
                        @include('pdf.partials.lhp_row', ['item' => $firstItem, 'summary' => $summary, 'formatRp' => $formatRp])
                    @endif
                </tbody>
                @if(!empty($remainingItems))
                    <tbody>
                        @foreach($remainingItems as $item)
                            @include('pdf.partials.lhp_row', ['item' => $item, 'summary' => $summary, 'formatRp' => $formatRp])
                        @endforeach
                    </tbody>
                @endif
            @endforeach
        </table>
    @endif

    <!-- III. Kesimpulan Audit & IV. Pengesahan -->
    <div class="keep-together">
        <div class="section-heading">III. Catatan &amp; Kesimpulan Audit</div>
        <div class="conclusion-box">{{ $conclusion }}</div>

        <div class="section-heading">IV. Lembar Pengesahan</div>
        @php
            $sigEntries = [
                ['role' => 'Disusun Oleh (Tim Auditor),', 'name' => $auditorSign],
                ['role' => 'Diperiksa Oleh (Koordinator Audit),', 'name' => $reviewerSign],
            ];
            foreach (($auditeeSigns ?? [['role' => 'Pimpinan Unit', 'name' => $auditeeSign]]) as $auditeeEntry) {
                $rLabel = trim((string) ($auditeeEntry['role'] ?? 'Pimpinan Unit')) ?: 'Pimpinan Unit';
                $formattedRole = (stripos($rLabel, 'diketahui') === 0 || stripos($rLabel, 'diterima') === 0)
                    ? $rLabel
                    : "Diketahui / Diterima Oleh ({$rLabel}),";
                $sigEntries[] = [
                    'role' => $formattedRole,
                    'name' => (string) ($auditeeEntry['name'] ?? ''),
                ];
            }
            $sigChunks = array_chunk($sigEntries, 4);
        @endphp
        @foreach($sigChunks as $chunk)
            <table class="sig-table" style="margin-bottom: {{ !$loop->last ? '10px' : '0' }};">
                <tr>
                    @php $colPct = round(100 / count($chunk), 2); @endphp
                    @foreach($chunk as $entry)
                        <td style="width: {{ $colPct }}%;">
                            <div class="sig-role">{{ $entry['role'] }}</div>
                            <div class="sig-space"></div>
                            <div class="sig-line"></div>
                            <div class="sig-name">{{ $entry['name'] }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>
        @endforeach
    </div>
</body>
</html>
