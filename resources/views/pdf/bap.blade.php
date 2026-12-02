<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>BAP - {{ $bap->number }}</title>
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
            size: A4 portrait;
            margin: 12mm 16mm 12mm 16mm;
        }

        body {
            font-family: 'ArialCustom', Arial, Helvetica, sans-serif;
            font-size: 9.5pt;
            line-height: 1.42;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        /* Kop Surat — 3-column symmetric layout so title sits dead-center */
        .kop-wrap {
            border-bottom: 2.5px solid #111827;
            padding-bottom: 2px;
            margin-bottom: 12px;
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
            max-width: 118px;
            display: block;
        }

        .kop-name {
            font-size: 13pt;
            font-weight: bold;
            color: #111827;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            line-height: 1.2;
        }

        .kop-detail {
            font-size: 8.5pt;
            color: #374151;
            margin-top: 2px;
            line-height: 1.3;
        }

        /* Judul Surat */
        .title-block {
            text-align: center;
            margin: 4px 0 13px 0;
        }

        .title-main {
            font-size: 11pt;
            font-weight: bold;
            text-decoration: underline;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .title-sub {
            font-size: 9.8pt;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 2px;
            color: #111827;
        }

        .title-number {
            font-size: 9pt;
            color: #374151;
            margin-top: 3px;
        }

        .paragraph {
            text-align: justify;
            margin: 0 0 8px 0;
            white-space: pre-line;
        }

        /* Rincian Tabel Item — Hitam Putih Clean seperti Word */
        .group-label {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 9px 0 4px 0;
            color: #000000;
        }

        .items-table {
            table-layout: fixed;
            border: 1px solid #000000;
            background-color: #ffffff;
            margin-bottom: 10px;
        }

        .items-table th {
            background-color: #ffffff;
            color: #000000;
            font-size: 7.6pt;
            font-weight: bold;
            padding: 4.5px 4px;
            border: 1px solid #000000;
            text-align: left;
            vertical-align: middle;
        }

        .items-table td {
            background-color: #ffffff;
            color: #000000;
            font-size: 7.6pt;
            padding: 4px 5px;
            border: 1px solid #000000;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            line-height: 1.3;
        }

        .items-table tr {
            page-break-inside: avoid;
        }

        .items-total-row td {
            background-color: #ffffff;
            font-weight: bold;
            border: 1px solid #000000;
            padding: 4.5px 5px;
            color: #000000;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .bold { font-weight: bold; }

        /* Daftar Penanggung Jawab */
        .resp-heading {
            margin: 6px 0 3px 0;
        }

        .resp-table {
            width: auto;
            margin: 0 0 9px 14px;
        }

        .resp-table td {
            padding: 1.5px 6px 1.5px 0;
            font-size: 9.3pt;
            vertical-align: top;
        }

        /* Blok Tanda Tangan */
        .sign-section {
            margin-top: 15px;
            page-break-inside: avoid;
        }

        .sign-date {
            margin-bottom: 10px;
            font-size: 9.3pt;
        }

        .sign-table td {
            vertical-align: top;
            text-align: center;
            padding: 0 10px;
        }

        .sign-group-title {
            font-size: 9pt;
            color: #1f2937;
            padding-bottom: 3px;
            vertical-align: bottom;
        }

        .sign-space {
            height: 52px;
            vertical-align: bottom;
            text-align: center;
            padding-bottom: 3px;
        }

        .sign-img {
            max-height: 48px;
            max-width: 130px;
        }

        .sign-name-wrap {
            width: 82%;
            margin: 0 auto;
            border-bottom: 1px solid #1f2937;
            padding-bottom: 2px;
            font-weight: bold;
            font-size: 9pt;
            color: #111827;
        }

        .sign-pos {
            font-size: 8.4pt;
            color: #4b5563;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    @php
        $formatRp = fn ($val) => 'Rp. ' . number_format(abs((float) $val), 0, ',', '.') . ',-';
        $formatTableRp = fn ($val) => ((float) $val < 0 ? '-Rp ' : 'Rp ') . number_format(abs((float) $val), 0, ',', '.');
        $respCount = count($responsibles);
        $leftCols = max(1, $respCount);
        $totalSignCols = $leftCols + 1;
        $colWidth = round(100 / $totalSignCols, 2);
    @endphp

    <!-- Kop Surat Badan Usaha -->
    <div class="kop-wrap">
        <div class="kop-inner">
            <table class="kop-table">
                <tr>
                    @if($logoDataUri)
                        <td style="width: 22%; text-align: left;">
                            <img src="{{ $logoDataUri }}" class="kop-logo" alt="Logo">
                        </td>
                        <td style="width: 56%; text-align: center;">
                            <div class="kop-name">{{ $entityName }}</div>
                            @if($entityAddress)
                                <div class="kop-detail">{{ $entityAddress }}</div>
                            @endif
                            @if($entityPhone)
                                <div class="kop-detail">No. Telp. {{ $entityPhone }}</div>
                            @endif
                        </td>
                        <td style="width: 22%;"></td>
                    @else
                        <td style="text-align: center;">
                            <div class="kop-name">{{ $entityName }}</div>
                            @if($entityAddress)
                                <div class="kop-detail">{{ $entityAddress }}</div>
                            @endif
                            @if($entityPhone)
                                <div class="kop-detail">No. Telp. {{ $entityPhone }}</div>
                            @endif
                        </td>
                    @endif
                </tr>
            </table>
        </div>
    </div>

    <!-- Judul & Nomor Surat -->
    <div class="title-block">
        <div class="title-main">BERITA ACARA PEMERIKSAAN</div>
        <div class="title-sub">{{ $bap->subject }}</div>
        <div class="title-sub">{{ $bap->location_label }}</div>
        <div class="title-number">Nomor : {{ $bap->number }}</div>
    </div>

    <!-- Narasi Pembuka & Temuan -->
    <p class="paragraph">{{ $bap->intro_text }}</p>
    @if($bap->finding_text)
        <p class="paragraph">{{ $bap->finding_text }}</p>
    @endif

    <!-- Rincian Tabel Barang Selisih -->
    @foreach($itemGroups as $group)
        @php
            $rows = $group['rows'] ?? [];
            $sumDiff = collect($rows)->sum('diff');
            $sumTotal = collect($rows)->sum('total');
        @endphp
        @if(!empty($rows))
            <div class="group-label">{{ $group['label'] ?? 'RINCIAN ITEM' }}</div>
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 10%;" class="nowrap">Kode Item</th>
                        <th style="width: 28%;">Nama Barang</th>
                        <th style="width: 5%;" class="text-center">Imei</th>
                        <th style="width: 10%;" class="nowrap">Tgl Create</th>
                        <th style="width: 8%;" class="text-right">Saldo<br>Akhir</th>
                        <th style="width: 7%;" class="text-right">Saldo<br>Real</th>
                        <th style="width: 9%;" class="text-right">Selisih /<br>Koreksi</th>
                        <th style="width: 9%;" class="text-right">Harga</th>
                        <th style="width: 14%;" class="text-right">TOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="nowrap">{{ $row['item_code'] ?? '-' }}</td>
                            <td>{{ $row['item_name'] ?? '-' }}</td>
                            <td class="text-center">{{ $row['imei'] ?? '-' }}</td>
                            <td class="text-right nowrap">{{ $row['created_date'] ?? '-' }}</td>
                            <td class="text-right">{{ $row['system_stock'] ?? 0 }}</td>
                            <td class="text-right">{{ $row['real_stock'] ?? 0 }}</td>
                            <td class="text-right bold">{{ $row['diff'] ?? 0 }}</td>
                            <td class="text-right nowrap">{{ number_format((float) ($row['price'] ?? 0), 0, ',', '.') }}</td>
                            <td class="text-right bold nowrap">{{ $formatTableRp($row['total'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                    <tr class="items-total-row">
                        <td colspan="6" class="text-center">TOTAL NBH</td>
                        <td class="text-right">{{ $sumDiff }}</td>
                        <td></td>
                        <td class="text-right nowrap">{{ $formatTableRp($sumTotal) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif
    @endforeach

    <!-- Klarifikasi NBH & Tanggung Jawab -->
    @if((float) $bap->total_loss > 0)
        <p class="paragraph">Berdasarkan hasil klarifikasi tersebut internal audit melakukan pengolahan data dan terdapat selisih Nilai Barang Hilang sebesar&nbsp;<strong>{{ $formatRp($bap->total_loss) }}</strong>.</p>
    @endif

    @if(!empty($responsibles))
        <div class="resp-heading">Yang akan bertanggung jawab :</div>
        <table class="resp-table">
            @foreach($responsibles as $idx => $person)
                <tr>
                    <td style="width: 18px;">{{ $idx + 1 }}.</td>
                    <td class="bold" style="padding-right: 10px;">{{ $person['name'] }}</td>
                    <td style="padding-right: 10px;">({{ rtrim(rtrim(number_format((float) ($person['percentage'] ?? 0), 2, '.', ''), '0'), '.') }}%)</td>
                    <td class="bold">{{ $formatRp($person['amount'] ?? 0) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <p class="paragraph">Demikian berita acara ini dibuat dengan yang sebenarnya.</p>

    <!-- Blok Tanda Tangan -->
    <div class="sign-section">
        <div class="sign-date">{{ $bap->city }}, {{ $formattedDate }}</div>
        <table class="sign-table">
            <tr>
                <td colspan="{{ $leftCols }}" class="sign-group-title">
                    Disetujui Oleh,
                </td>
                <td class="sign-group-title" style="width: {{ $colWidth }}%;">
                    Mengetahui,<br>
                    <strong>{{ $entityName }}</strong>
                </td>
            </tr>
            <tr>
                @if($respCount > 0)
                    @foreach($responsibles as $person)
                        <td style="width: {{ $colWidth }}%;">
                            <div class="sign-space"></div>
                            <div class="sign-name-wrap">{{ $person['name'] }}</div>
                            <div class="sign-pos">{{ $person['position'] ?? '' }}</div>
                        </td>
                    @endforeach
                @else
                    <td style="width: 50%;">
                        <div class="sign-space"></div>
                        <div class="sign-name-wrap">&nbsp;</div>
                        <div class="sign-pos">Pimpinan Unit / Kepala Toko</div>
                    </td>
                @endif

                <td style="width: {{ $respCount > 0 ? $colWidth : 50 }}%;">
                    <div class="sign-space">
                        @if($auditorSignatureUri)
                            <img src="{{ $auditorSignatureUri }}" class="sign-img" alt="TTD Auditor">
                        @endif
                    </div>
                    <div class="sign-name-wrap">{{ $bap->auditor_name }}</div>
                    <div class="sign-pos">{{ $bap->auditor_position }}</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
