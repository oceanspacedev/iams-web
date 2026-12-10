<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Form Ceklis Audit - {{ $checklist->checklist_number }}</title>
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
            margin: 12mm 14mm 15mm 14mm;
        }

        body {
            font-family: 'ArialCustom', Arial, Helvetica, sans-serif;
            font-size: 9pt;
            line-height: 1.4;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-wrap {
            border-bottom: 2px solid #000000;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .doc-title {
            font-size: 13pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            letter-spacing: 0.3px;
        }

        .doc-sub {
            font-size: 8.5pt;
            color: #374151;
            margin-top: 2px;
        }

        .meta-table {
            margin-bottom: 10px;
            border: 1px solid #d1d5db;
        }

        .meta-table td {
            padding: 4px 7px;
            font-size: 8.5pt;
            border: 1px solid #d1d5db;
            vertical-align: top;
        }

        .meta-label {
            width: 18%;
            background: #f9fafb;
            font-weight: bold;
            color: #374151;
        }

        .meta-val {
            width: 32%;
        }

        .summary-table {
            margin-bottom: 12px;
            border: 1px solid #000000;
        }

        .summary-table td {
            padding: 6px 8px;
            text-align: center;
            border-right: 1px solid #d1d5db;
            width: 20%;
        }

        .summary-table td:last-child {
            border-right: none;
        }

        .sum-label {
            font-size: 7.5pt;
            text-transform: uppercase;
            color: #4b5563;
            margin-bottom: 2px;
        }

        .sum-val {
            font-size: 11pt;
            font-weight: bold;
            color: #000000;
        }

        .chk-table th {
            background: #f3f4f6;
            color: #000000;
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px 6px;
            border: 1px solid #000000;
            text-align: left;
        }

        .chk-table td {
            padding: 5px 6px;
            font-size: 8.5pt;
            border: 1px solid #000000;
            vertical-align: top;
        }

        .chk-section td {
            background: #e5e7eb;
            font-weight: bold;
            font-size: 8.8pt;
            padding: 5px 7px;
        }

        .text-center {
            text-align: center;
        }

        .status-not {
            font-weight: bold;
        }

        .notes-box {
            margin-top: 12px;
            border: 1px solid #000000;
            padding: 8px 10px;
            page-break-inside: avoid;
        }

        .notes-title {
            font-size: 8.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .sig-table {
            margin-top: 22px;
            page-break-inside: avoid;
        }

        .sig-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 8.8pt;
        }

        .sig-space {
            height: 52px;
        }

        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="header-wrap">
        <table>
            <tr>
                <td style="vertical-align: bottom;">
                    <div class="doc-title">Form Ceklis Audit</div>
                    <div class="doc-sub">Template: <strong>{{ $checklist->template_name }}</strong> &bull; Internal Audit Management System</div>
                </td>
                <td style="text-align: right; vertical-align: bottom;">
                    <div style="font-size: 9.5pt; font-weight: bold;">{{ $checklist->checklist_number }}</div>
                    <div class="doc-sub">Status: {{ $checklist->statusLabel() }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">{{ $checklist->target_type === \App\Models\AuditChecklist::TARGET_BUSINESS_ENTITY ? 'Badan Usaha' : 'Unit / Lokasi' }}</td>
            <td class="meta-val">
                <strong>{{ $checklist->store_name }}</strong>
                @if($checklist->store_code)
                    ({{ $checklist->store_code }})
                @endif
            </td>
            <td class="meta-label">Tanggal Ceklis</td>
            <td class="meta-val">
                {{ $checklist->check_date ? $checklist->check_date->format('d/m/Y') : '-' }}
                @if($checklist->audit_mode)
                    &bull; {{ $checklist->audit_mode }}
                @endif
            </td>
        </tr>
        <tr>
            <td class="meta-label">Badan Usaha</td>
            <td class="meta-val">{{ $checklist->business_entity ?: '-' }}</td>
            <td class="meta-label">Auditor</td>
            <td class="meta-val">{{ $checklist->auditor_name }}</td>
        </tr>
        <tr>
            <td class="meta-label">PIC Unit</td>
            <td class="meta-val">{{ $checklist->auditee_pic ?: '-' }}</td>
            <td class="meta-label">Tautan Audit</td>
            <td class="meta-val">{{ $checklist->audit?->audit_number ?: '-' }}</td>
        </tr>
    </table>

    <table class="summary-table">
        <tr>
            <td>
                <div class="sum-label">Skor Kepatuhan</div>
                <div class="sum-val">{{ number_format((float) $checklist->compliance_score, 1, ',', '.') }}%</div>
            </td>
            <td>
                <div class="sum-label">Terisi</div>
                <div class="sum-val">{{ $checklist->answered_items }} / {{ $checklist->total_items }}</div>
            </td>
            <td>
                <div class="sum-label">Sesuai</div>
                <div class="sum-val">{{ $checklist->verified_count }}</div>
            </td>
            <td>
                <div class="sum-label">Tidak Sesuai</div>
                <div class="sum-val">{{ $checklist->not_verified_count }}</div>
            </td>
            <td>
                <div class="sum-label">N/A</div>
                <div class="sum-val">{{ $checklist->na_count }}</div>
            </td>
        </tr>
    </table>

    <table class="chk-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">No</th>
                <th style="width: 52%;">Aspek / Kriteria Pemeriksaan</th>
                <th style="width: 15%;" class="text-center">Status</th>
                <th style="width: 27%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @php $no = 1; @endphp
            @foreach($sections as $sIdx => $section)
                @php $letter = chr(65 + ($sIdx % 26)); @endphp
                <tr class="chk-section">
                    <td colspan="4">{{ $letter }}. {{ $section['title'] ?? 'Bagian ' . $letter }}</td>
                </tr>
                @foreach(($section['items'] ?? []) as $item)
                    @php
                        $ans = $item['answer'] ?? null;
                        $statusLabel = \App\Models\AuditChecklist::answerLabel($ans);
                    @endphp
                    <tr>
                        <td class="text-center">{{ $no++ }}</td>
                        <td>{{ $item['label'] ?? '-' }}</td>
                        <td class="text-center {{ $ans === \App\Models\AuditChecklist::ANSWER_NOT_VERIFIED ? 'status-not' : '' }}">
                            {{ $statusLabel }}
                        </td>
                        <td>{{ !empty($item['note']) ? $item['note'] : '-' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    @if(!empty($checklist->general_notes))
        <div class="notes-box">
            <div class="notes-title">Catatan Umum / Kesimpulan</div>
            <div style="white-space: pre-line; font-size: 8.5pt;">{{ $checklist->general_notes }}</div>
        </div>
    @endif

    <table class="sig-table">
        <tr>
            <td>
                <div>Diperiksa Oleh,</div>
                <div style="font-size: 8pt; color: #4b5563;">Internal Audit</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $checklist->auditor_name }}</div>
            </td>
            <td>
                <div>Diketahui Oleh,</div>
                <div style="font-size: 8pt; color: #4b5563;">PIC Unit / Auditee</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $checklist->auditee_pic ?: '________________________' }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
