<?php

namespace App\Services;

use App\Models\AuditCategory;
use App\Models\BapNumber;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BapNumberExcelExportService
{
    public const NBH_SHEET_TITLE = 'REKAP NBH';
    public const REGISTER_SHEET_TITLE = 'NOMER BAP AUDIT';
    public const SEQUENCE_SHEET_TITLE = 'NOMOR URUT BAP';

    private const HEADER_BG = '111827';
    private const NBH_HEADER_BG = '93C47D';
    private const SUBHEADER_BG = 'F3F4F6';
    private const ZEBRA_BG = 'F9FAFB';
    private const BORDER_DARK = '111827';
    private const BORDER_GRID = 'D1D5DB';
    private const TEXT_DARK = '111827';
    private const TEXT_MUTED = '4B5563';

    /**
     * @param  Collection<int, BapNumber>  $records
     * @param  array<string, mixed>  $filters
     */
    public function export(Collection $records, array $filters = []): BinaryFileResponse
    {
        $registry = app(BapCheckerRegistryService::class);
        $auditsByNumber = $registry->loadAuditsByNumber($records);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9.5);

        // Sheet 1: REKAP NBH (Rekap Checker & Beban Gaji)
        $nbhSheet = $spreadsheet->getActiveSheet();
        $nbhSheet->setTitle(self::NBH_SHEET_TITLE);
        $this->buildNbhSheet($nbhSheet, $records, $auditsByNumber);

        // Sheet 2: NOMER BAP AUDIT (Register)
        $regSheet = $spreadsheet->createSheet();
        $regSheet->setTitle(self::REGISTER_SHEET_TITLE);
        $this->buildRegisterSheet($regSheet, $records, $filters, $auditsByNumber);

        $spreadsheet->setActiveSheetIndex(0);

        $filename = $this->buildFilename('REKAP_NBH_BAP', $filters);

        return $this->downloadSpreadsheet($spreadsheet, $filename);
    }

    /**
     * Export a clean, filter-ready Nomor Urut BAP spreadsheet for quick sequence sorting.
     *
     * @param  Collection<int, BapNumber>  $records
     * @param  array<string, mixed>  $filters
     */
    public function exportSequence(Collection $records, array $filters = []): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9.5);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SEQUENCE_SHEET_TITLE);
        $this->buildSequenceSheet($sheet, $records, $filters);

        $filename = $this->buildFilename('NOMOR_URUT_BAP', $filters);

        return $this->downloadSpreadsheet($spreadsheet, $filename);
    }

    /**
     * Resolve audit division / category name from linked audit or formatted BAP number fallback.
     *
     * @param  Collection<string, \App\Models\Audit>  $auditsByNumber
     */
    private function resolveDivisionName(BapNumber $record, Collection $auditsByNumber): string
    {
        $categoryName = $record->auditDocument?->audit?->category?->name
            ?? $record->bap?->audit?->category?->name
            ?? (filled($record->formatted_bap_number)
                ? $auditsByNumber->get($record->formatted_bap_number)?->category?->name
                : null);

        if (filled($categoryName)) {
            return trim((string) $categoryName);
        }

        $formattedUpper = strtoupper((string) ($record->formatted_bap_number ?? ''));
        if (str_contains($formattedUpper, '/VIRTUAL/')) {
            return 'Audit Virtual';
        }
        if (preg_match('#/INTERNAL\s*AUDIT/AF/#', $formattedUpper)) {
            return 'Audit Finance';
        }
        if (str_contains($formattedUpper, '/OPERATIONAL/')) {
            return 'Audit Operational Retail';
        }

        return '-';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveDivisionFilterLabel(array $filters): ?string
    {
        if (empty($filters['audit_category_id']) || !is_numeric($filters['audit_category_id'])) {
            return null;
        }

        $name = AuditCategory::whereKey((int) $filters['audit_category_id'])->value('name');

        return filled($name) ? trim((string) $name) : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function formatEntityFilterDisplay(?string $raw): string
    {
        $parts = array_values(array_filter(array_map('trim', explode('||', (string) $raw))));

        return !empty($parts) ? implode(', ', $parts) : 'Semua';
    }

    private function buildFilename(string $prefix, array $filters): string
    {
        $divisionName = $this->resolveDivisionFilterLabel($filters);
        $divisionSlug = $divisionName ? '_' . Str::upper(Str::slug($divisionName, '_')) : '';
        $entityParts = array_values(array_filter(array_map('trim', explode('||', (string) ($filters['business_entity'] ?? '')))));
        $entitySlug = '';
        if (count($entityParts) === 1) {
            $entitySlug = '_' . Str::upper(Str::slug($entityParts[0], '_'));
        } elseif (count($entityParts) === 2) {
            $entitySlug = '_' . Str::upper(Str::slug($entityParts[0] . '_' . $entityParts[1], '_'));
        } elseif (count($entityParts) > 2) {
            $entitySlug = '_' . count($entityParts) . '_BADAN_USAHA';
        }
        $periodSlug = !empty($filters['period_label'])
            ? '_' . Str::upper(Str::slug((string) $filters['period_label'], '_'))
            : '';
        $dateSlug = match ($filters['date_range'] ?? '') {
            '7d'     => '_7_HARI',
            '30d'    => '_30_HARI',
            '45d'    => '_45_HARI',
            '90d'    => '_90_HARI',
            'custom' => (!empty($filters['date_from']) || !empty($filters['date_to']))
                ? '_' . ($filters['date_from'] ?: 'AWAL') . '_SD_' . ($filters['date_to'] ?: 'AKHIR')
                : '',
            default  => '',
        };

        return $prefix . $divisionSlug . $entitySlug . $periodSlug . $dateSlug . '_' . Carbon::now()->format('Y-m-d') . '.xlsx';
    }

    private function downloadSpreadsheet(Spreadsheet $spreadsheet, string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'iams_bap_num_');
        $xlsxPath = $path . '.xlsx';
        @unlink($path);

        $writer = new Xlsx($spreadsheet);
        $writer->save($xlsxPath);

        return response()
            ->download($xlsxPath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  Collection<int, BapNumber>  $records
     * @param  Collection<string, \App\Models\Audit>  $auditsByNumber
     */
    private function buildNbhSheet(Worksheet $sheet, Collection $records, Collection $auditsByNumber): void
    {
        $sheet->setShowGridLines(true);

        $headers = [
            'A' => 'No.',
            'B' => 'NO. URUT BAP',
            'C' => 'DIVISI',
            'D' => 'TANGGAL',
            'E' => 'INPUTAN BEBAN BANK NBH',
            'F' => 'BEBAN GAJI',
            'G' => 'JENIS NBH/ NBL',
            'H' => 'NAMA TOKO/ GUDANG',
            'I' => 'PIC AUDIT',
            'J' => 'REFNOTE',
            'K' => 'NOMER BAP',
            'L' => 'BUKTI PENYETRUKAN',
            'M' => 'WRITE OFF & KOREKSI',
            'N' => 'NBL',
            'O' => 'NBH TAMBAHAN',
            'P' => 'NBH PEMERIKSAAN',
            'Q' => 'NIK',
            'R' => 'PEMBAGIAN TIM',
            'S' => 'NOMINAL',
            'T' => 'KETERANGAN',
            'U' => 'CEK',
            'V' => 'LAMPIRAN BAP',
            'W' => 'INSTRUKSI',
            'X' => 'PIC HRD',
            'Y' => 'PERIODE',
        ];

        $widths = [
            'A' => 6,  'B' => 17, 'C' => 25, 'D' => 14, 'E' => 26,
            'F' => 26, 'G' => 18, 'H' => 24, 'I' => 18, 'J' => 24,
            'K' => 28, 'L' => 36, 'M' => 18, 'N' => 14, 'O' => 14,
            'P' => 16, 'Q' => 16, 'R' => 26, 'S' => 16, 'T' => 22,
            'U' => 11, 'V' => 28, 'W' => 24, 'X' => 14, 'Y' => 13,
        ];

        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        foreach ($headers as $col => $label) {
            $sheet->setCellValue("{$col}1", $label);
        }

        $sheet->getStyle('A1:Y1')->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF111827']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NBH_HEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $row = 2;
        $lineNo = 1;
        $salaryEntitiesMeta = []; // entity => ['hrd' => [...], 'instruction' => '', 'bap_url' => '']

        foreach ($records as $record) {
            $divisionName = $this->resolveDivisionName($record, $auditsByNumber);
            $bankEntity = $record->resolvedBankEntity();
            $defaultSalaryEntity = $record->resolvedSalaryEntity();
            $soTypes = is_array($record->so_result_types) ? $record->so_result_types : [];
            $jenisText = count($soTypes) > 0 ? implode(', ', $soTypes) : '-';
            $storeLabel = $record->resolvedLocationLabel();
            $refnote = trim((string) ($record->refnote ?? ''));
            $bapDateText = $record->bap_date ? $record->bap_date->format('d M Y') : '-';
            $periodText = $record->period_label ?: BapNumber::indonesianMonthUpper($record->bap_date);
            $cekText = $record->is_checked || $record->status === BapNumber::STATUS_SELESAI ? 'OK' : 'PENDING';
            $attachLabel = $record->effectiveAttachmentLabel() ?: '-';
            $attachUrl = $record->bap_id
                ? route('bap.show', $record->bap_id)
                : $record->effectiveAttachmentUrl();
            $fullAttachUrl = $attachUrl
                ? (str_starts_with($attachUrl, 'http') ? $attachUrl : url($attachUrl))
                : null;

            $items = $record->nbhItems->isNotEmpty()
                ? $record->nbhItems->values()->all()
                : [null];

            foreach ($items as $itemIdx => $item) {
                $isFirst = $itemIdx === 0;
                $salaryEntity = $item && filled($item->salary_burden_entity)
                    ? trim((string) $item->salary_burden_entity)
                    : $defaultSalaryEntity;
                $hrdPic = $item && filled($item->hrd_pic)
                    ? strtoupper(trim((string) $item->hrd_pic))
                    : strtoupper(trim((string) ($record->hrd_pic ?? '')));

                if (!isset($salaryEntitiesMeta[$salaryEntity])) {
                    $salaryEntitiesMeta[$salaryEntity] = [
                        'hrd'         => [],
                        'instruction' => '',
                        'bap_url'     => $fullAttachUrl ?: '',
                    ];
                }
                if ($hrdPic !== '') {
                    $salaryEntitiesMeta[$salaryEntity]['hrd'][$hrdPic] = true;
                }
                if ($record->instruction && $salaryEntitiesMeta[$salaryEntity]['instruction'] === '') {
                    $salaryEntitiesMeta[$salaryEntity]['instruction'] = $record->instruction;
                }

                $sheet->setCellValue("A{$row}", $lineNo);
                $sheet->setCellValue("B{$row}", (int) $record->bap_number);
                $sheet->setCellValue("C{$row}", $divisionName);
                $sheet->setCellValue("D{$row}", $isFirst ? $bapDateText : '');
                $sheet->setCellValue("E{$row}", $bankEntity);
                $sheet->setCellValue("F{$row}", $salaryEntity);
                $sheet->setCellValue("G{$row}", $jenisText);
                $sheet->setCellValue("H{$row}", $storeLabel);
                $sheet->setCellValue("I{$row}", $record->pic);
                $sheet->setCellValue("J{$row}", $refnote);
                $sheet->setCellValue("K{$row}", $record->formatted_bap_number);
                $receiptText = $isFirst ? trim((string) ($record->receipt_proof ?? '')) : '';
                $sheet->setCellValueExplicit("L{$row}", $receiptText, DataType::TYPE_STRING);
                $sheet->setCellValue("M{$row}", $isFirst ? ($record->write_off_note ?: '') : '');
                $sheet->setCellValue("N{$row}", $isFirst && (float) $record->nbl_amount > 0 ? (float) $record->nbl_amount : null);
                $sheet->setCellValue("O{$row}", $isFirst && (float) $record->nbh_additional_amount > 0 ? (float) $record->nbh_additional_amount : null);
                $sheet->setCellValue("P{$row}", $isFirst ? (float) ($record->nominal ?? 0) : null);
                $sheet->setCellValue("Q{$row}", $item?->nik ?: '');
                $sheet->setCellValue("R{$row}", $item?->employee_name ?: ($jenisText === 'KESESUAIAN' ? 'KESESUAIAN' : ''));
                $sheet->setCellValue("S{$row}", $item ? (float) $item->amount : 0);
                $sheet->setCellValue("T{$row}", $item?->notes ?: '');
                $sheet->setCellValue("U{$row}", $cekText);
                $sheet->setCellValue("V{$row}", $attachLabel);
                $sheet->setCellValue("W{$row}", $record->instruction ?: '');
                $sheet->setCellValue("X{$row}", $hrdPic);
                $sheet->setCellValue("Y{$row}", $periodText);

                if ($fullAttachUrl && $attachLabel !== '-') {
                    $sheet->getCell("V{$row}")->getHyperlink()->setUrl($fullAttachUrl);
                }

                $rowStyle = [
                    'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    ],
                ];
                if (($lineNo % 2) === 0) {
                    $rowStyle['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]];
                }
                $sheet->getStyle("A{$row}:Y{$row}")->applyFromArray($rowStyle);

                foreach (['A', 'B', 'D', 'G', 'U', 'Y'] as $centerCol) {
                    $sheet->getStyle("{$centerCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                $sheet->getStyle("B{$row}")->getFont()->setBold(true);

                foreach (['N', 'O', 'P', 'S'] as $moneyCol) {
                    $sheet->getStyle("{$moneyCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("{$moneyCol}{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
                }

                if ($fullAttachUrl && $attachLabel !== '-') {
                    $sheet->getStyle("V{$row}")->getFont()->setUnderline(true)->getColor()->setARGB('FF1D4ED8');
                }

                if ($receiptText !== '' && str_contains($receiptText, "\n")) {
                    $sheet->getStyle("L{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
                }

                $sheet->getRowDimension($row)->setRowHeight(-1);
                $row++;
                $lineNo++;
            }
        }

        $lastDataRow = $row - 1;

        if ($lastDataRow < 2) {
            $sheet->mergeCells("A2:Y2");
            $sheet->setCellValue('A2', 'Belum ada data BAP / rekap NBH.');
            $sheet->getStyle('A2:Y2')->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension(2)->setRowHeight(24);
        } else {
            $sheet->setAutoFilter("A1:Y{$lastDataRow}");

            // Summary block matching total pengajuan beban gaji
            $row += 2;
            $sheet->mergeCells("G{$row}:R{$row}");
            $sheet->mergeCells("T{$row}:U{$row}");
            $sheet->setCellValue("G{$row}", 'TOTAL PENGAJUAN BEBAN GAJI');
            $sheet->setCellValue("S{$row}", "=SUM(S2:S{$lastDataRow})");
            $sheet->setCellValue("T{$row}", 'PIC HRD');
            $sheet->setCellValue("V{$row}", 'INSTRUKSI');
            $sheet->setCellValue("W{$row}", 'BAP');

            $sheet->getStyle("G{$row}:W{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF111827']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NBH_HEADER_BG]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
                ],
            ]);
            $sheet->getStyle("S{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("S{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("W{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            foreach ($salaryEntitiesMeta as $entityName => $meta) {
                $sheet->mergeCells("G{$row}:R{$row}");
                $sheet->mergeCells("T{$row}:U{$row}");
                $sheet->setCellValue("G{$row}", $entityName);
                $sheet->setCellValue("S{$row}", "=SUMIF(\$F\$2:\$F\${$lastDataRow}, G{$row}, \$S\$2:\$S\${$lastDataRow})");
                $sheet->setCellValue("T{$row}", implode(', ', array_keys($meta['hrd'])));
                $sheet->setCellValue("V{$row}", $meta['instruction']);

                $hasBapUrl = !empty($meta['bap_url']);
                $sheet->setCellValue("W{$row}", $hasBapUrl ? 'Buka BAP' : '-');
                if ($hasBapUrl) {
                    $sheet->getCell("W{$row}")->getHyperlink()->setUrl($meta['bap_url']);
                }

                $sheet->getStyle("G{$row}:W{$row}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF111827']],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF3F4F6']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    ],
                ]);
                $sheet->getStyle("G{$row}")->getFont()->setBold(true);
                $sheet->getStyle("S{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("S{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("S{$row}")->getFont()->setBold(true);
                $sheet->getStyle("W{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                if ($hasBapUrl) {
                    $sheet->getStyle("W{$row}")->getFont()->setUnderline(true)->getColor()->setARGB('FF1D4ED8');
                }
                $sheet->getRowDimension($row)->setRowHeight(22);
                $row++;
            }
        }

        $sheet->freezePane('A2');
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
    }

    /**
     * @param  Collection<int, BapNumber>  $records
     * @param  array<string, mixed>  $filters
     * @param  Collection<string, \App\Models\Audit>  $auditsByNumber
     */
    private function buildRegisterSheet(Worksheet $sheet, Collection $records, array $filters, Collection $auditsByNumber): void
    {
        $sheet->setShowGridLines(true);
        $this->configurePage($sheet);

        $row = 1;

        // Title Row
        $sheet->mergeCells("A{$row}:O{$row}");
        $sheet->setCellValue("A{$row}", 'REGISTER NOMER BAP AUDIT');
        $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        // Subtitle / Metadata Row
        $filterParts = [];
        $divisionLabel = $this->resolveDivisionFilterLabel($filters);
        if ($divisionLabel) {
            $filterParts[] = 'Divisi: ' . $divisionLabel;
        }
        $filterParts[] = 'Badan Usaha: ' . $this->formatEntityFilterDisplay($filters['business_entity'] ?? '');
        if (!empty($filters['salary_entity'])) {
            $filterParts[] = 'Beban Gaji: ' . $filters['salary_entity'];
        }
        if (!empty($filters['period_label'])) {
            $filterParts[] = 'Periode: ' . $filters['period_label'];
        }
        if (!empty($filters['date_range']) || !empty($filters['date_from']) || !empty($filters['date_to'])) {
            [$boundFrom, $boundTo] = app(BapCheckerRegistryService::class)->resolveDateBounds($filters);
            $presetLabel = match ($filters['date_range'] ?? '') {
                '7d'    => '7 Hari Terakhir',
                '30d'   => '30 Hari Terakhir',
                '45d'   => '45 Hari Terakhir',
                '90d'   => '90 Hari Terakhir',
                default => 'Rentang Tanggal',
            };
            $fromDisplay = $boundFrom ? Carbon::parse($boundFrom)->format('d/m/Y') : '-';
            $toDisplay = $boundTo ? Carbon::parse($boundTo)->format('d/m/Y') : '-';
            $filterParts[] = "{$presetLabel}: {$fromDisplay} s/d {$toDisplay}";
        }
        if (!empty($filters['status'])) {
            $filterParts[] = 'Status: ' . ($filters['status'] === BapNumber::STATUS_SELESAI ? 'Selesai' : 'Pending');
        }
        $filterParts[] = 'Dicetak: ' . Carbon::now()->format('d/m/Y H:i');

        $sheet->mergeCells("A{$row}:O{$row}");
        $sheet->setCellValue("A{$row}", implode('  |  ', $filterParts));
        $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row += 2;

        $headerRow = $row;
        $headers = [
            'A' => 'NO',
            'B' => 'TANGGAL',
            'C' => 'DIVISI',
            'D' => 'BEBAN BANK NBH',
            'E' => 'BEBAN GAJI',
            'F' => 'NOMER BAP',
            'G' => 'FORMAT PENULISAN BAP',
            'H' => 'PIC AUDIT',
            'I' => 'TOKO / GUDANG',
            'J' => 'KEPERLUAN',
            'K' => 'JENIS HASIL SO',
            'L' => 'NBH PEMERIKSAAN (Rp)',
            'M' => 'PEMBAGIAN TIM (Rp)',
            'N' => 'STATUS',
            'O' => 'LAMPIRAN BAP',
        ];

        foreach ($headers as $col => $label) {
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }

        $sheet->getStyle("A{$headerRow}:O{$headerRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::HEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(34);
        $row++;

        $dataStartRow = $row;

        foreach ($records->values() as $idx => $item) {
            $divisionName = $this->resolveDivisionName($item, $auditsByNumber);
            $soTypes = is_array($item->so_result_types) ? $item->so_result_types : [];
            $soTypesText = count($soTypes) > 0 ? implode(', ', $soTypes) : '-';
            $nominal = (float) ($item->nominal ?? 0);
            $allocTotal = (float) $item->nbhItems->sum(fn ($r) => (float) $r->amount);

            $attachmentLabel = $item->effectiveAttachmentLabel() ?: '-';
            $attachmentUrl = $item->bap_id
                ? route('bap.show', $item->bap_id)
                : $item->effectiveAttachmentUrl();

            $sheet->setCellValue("A{$row}", $idx + 1);
            $sheet->setCellValue("B{$row}", $item->bap_date ? $item->bap_date->format('d/m/Y') : '-');
            $sheet->setCellValue("C{$row}", $divisionName);
            $sheet->setCellValue("D{$row}", $item->resolvedBankEntity());
            $sheet->setCellValue("E{$row}", $item->resolvedSalaryEntity());
            $sheet->setCellValue("F{$row}", (int) $item->bap_number);
            $sheet->setCellValue("G{$row}", $item->formatted_bap_number);
            $sheet->setCellValue("H{$row}", $item->pic);
            $sheet->setCellValue("I{$row}", $item->resolvedLocationLabel());
            $sheet->setCellValue("J{$row}", $item->purpose);
            $sheet->setCellValue("K{$row}", $soTypesText);
            $sheet->setCellValue("L{$row}", $nominal);
            $sheet->setCellValue("M{$row}", $allocTotal);
            $sheet->setCellValue("N{$row}", $item->statusLabel());
            $sheet->setCellValue("O{$row}", $attachmentLabel);

            if ($attachmentUrl && $attachmentLabel !== '-') {
                $fullUrl = str_starts_with($attachmentUrl, 'http') ? $attachmentUrl : url($attachmentUrl);
                $sheet->getCell("O{$row}")->getHyperlink()->setUrl($fullUrl);
            }

            $isZebra = ($idx % 2) === 1;
            $rowStyle = [
                'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ];
            if ($isZebra) {
                $rowStyle['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]];
            }
            $sheet->getStyle("A{$row}:O{$row}")->applyFromArray($rowStyle);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("N{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (['L', 'M'] as $c) {
                $sheet->getStyle("{$c}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$c}{$row}")->getNumberFormat()->setFormatCode('#,##0');
            }
            if ($attachmentUrl && $attachmentLabel !== '-') {
                $sheet->getStyle("O{$row}")->getFont()->setUnderline(true)->getColor()->setARGB('FF1D4ED8');
            }

            $sheet->getRowDimension($row)->setRowHeight(-1);
            $row++;
        }

        if ($records->isEmpty()) {
            $sheet->mergeCells("A{$row}:O{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada data Nomor BAP Audit.');
            $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(24);
        } else {
            $lastDataRow = $row - 1;
            $sheet->mergeCells("A{$row}:K{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL (' . $records->count() . ' Data)');
            $sheet->setCellValue("L{$row}", "=SUM(L{$dataStartRow}:L{$lastDataRow})");
            $sheet->setCellValue("M{$row}", "=SUM(M{$dataStartRow}:M{$lastDataRow})");

            $sheet->getStyle("A{$row}:O{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBHEADER_BG]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    'top'        => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
                ],
            ]);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            foreach (['L', 'M'] as $c) {
                $sheet->getStyle("{$c}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("{$c}{$row}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $sheet->getRowDimension($row)->setRowHeight(22);

            $sheet->setAutoFilter("A{$headerRow}:O{$lastDataRow}");
        }

        $sheet->freezePane('A' . ($headerRow + 1));
    }

    /**
     * Build clean Nomor Urut BAP sheet with numeric NO URUT BAP first + AutoFilter enabled.
     *
     * @param  Collection<int, BapNumber>  $records
     * @param  array<string, mixed>  $filters
     */
    private function buildSequenceSheet(Worksheet $sheet, Collection $records, array $filters): void
    {
        $sheet->setShowGridLines(true);

        $registry = app(BapCheckerRegistryService::class);
        $auditsByNumber = $registry->loadAuditsByNumber($records);
        $coordinatorsByCategory = $registry->loadCoordinatorsByCategory();

        $widths = [
            'A' => 6,
            'B' => 13,
            'C' => 13,
            'D' => 30,
            'E' => 20,
            'F' => 24,
            'G' => 24,
            'H' => 18,
            'I' => 22,
            'J' => 22,
            'K' => 14,
            'L' => 15,
            'M' => 16,
            'N' => 20,
            'O' => 14,
            'P' => 26,
        ];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);

        $row = 1;
        $sheet->mergeCells("A{$row}:P{$row}");
        $sheet->setCellValue("A{$row}", 'DAFTAR NOMOR URUT BAP AUDIT');
        $sheet->getStyle("A{$row}:P{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        $filterParts = [];
        $divisionLabel = $this->resolveDivisionFilterLabel($filters);
        if ($divisionLabel) {
            $filterParts[] = 'Divisi: ' . $divisionLabel;
        }
        $filterParts[] = 'Badan Usaha: ' . $this->formatEntityFilterDisplay($filters['business_entity'] ?? '');
        if (!empty($filters['period_label'])) {
            $filterParts[] = 'Periode: ' . $filters['period_label'];
        }
        if (!empty($filters['date_range']) || !empty($filters['date_from']) || !empty($filters['date_to'])) {
            [$boundFrom, $boundTo] = $registry->resolveDateBounds($filters);
            $presetLabel = match ($filters['date_range'] ?? '') {
                '7d'    => '7 Hari Terakhir',
                '30d'   => '30 Hari Terakhir',
                '45d'   => '45 Hari Terakhir',
                '90d'   => '90 Hari Terakhir',
                default => 'Rentang Tanggal',
            };
            $fromDisplay = $boundFrom ? Carbon::parse($boundFrom)->format('d/m/Y') : '-';
            $toDisplay = $boundTo ? Carbon::parse($boundTo)->format('d/m/Y') : '-';
            $filterParts[] = "{$presetLabel}: {$fromDisplay} s/d {$toDisplay}";
        }
        if (!empty($filters['coordinator_status'])) {
            $coordFilterLabel = match ($filters['coordinator_status']) {
                'UNAPPROVED'    => 'Belum Approved',
                'PENDING'       => 'Menunggu Koordinator',
                'NOT_REQUESTED' => 'Belum Diajukan',
                'REJECTED'      => 'Dikembalikan',
                'APPROVED'      => 'Approved',
                default         => $filters['coordinator_status'],
            };
            $filterParts[] = 'Status Koordinator: ' . $coordFilterLabel;
        }
        if (!empty($filters['status'])) {
            $filterParts[] = 'Status Checker: ' . ($filters['status'] === BapNumber::STATUS_SELESAI ? 'Selesai' : 'Pending');
        }
        $filterParts[] = 'Dicetak: ' . Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

        $sheet->mergeCells("A{$row}:P{$row}");
        $sheet->setCellValue("A{$row}", implode('  |  ', $filterParts));
        $sheet->getStyle("A{$row}:P{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row += 2;

        $headerRow = $row;
        $headers = [
            'A' => 'NO',
            'B' => 'NO URUT BAP',
            'C' => 'TANGGAL BAP',
            'D' => 'FORMAT PENULISAN BAP',
            'E' => 'DIVISI / KATEGORI',
            'F' => 'UNIT / TOKO / GUDANG',
            'G' => 'BADAN USAHA',
            'H' => 'PIC AUDIT',
            'I' => 'PEMBAGIAN TIM',
            'J' => 'PENYETRUKAN',
            'K' => 'JENIS',
            'L' => 'NBH (Rp)',
            'M' => 'STATUS KOORDINATOR',
            'N' => 'KOORDINATOR',
            'O' => 'STATUS CHECKER',
            'P' => 'LAMPIRAN BAP',
        ];

        foreach ($headers as $col => $label) {
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }

        $sheet->getStyle("A{$headerRow}:P{$headerRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::HEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(34);
        $row++;

        $dataStartRow = $row;

        foreach ($records->values() as $idx => $item) {
            $categoryName = $this->resolveDivisionName($item, $auditsByNumber);
            $teamNames = $item->nbhItems
                ->pluck('employee_name')
                ->filter()
                ->implode(', ');
            $soTypes = is_array($item->so_result_types) ? $item->so_result_types : [];
            $jenisText = count($soTypes) > 0 ? implode(', ', $soTypes) : '-';
            $nominal = (float) ($item->nominal ?? 0);
            $coordMeta = $registry->resolveCoordinatorMeta($item, $auditsByNumber, $coordinatorsByCategory);
            $coordNamesText = !empty($coordMeta['names']) ? implode(', ', $coordMeta['names']) : '-';

            $attachmentLabel = $item->effectiveAttachmentLabel() ?: '-';
            $attachmentUrl = $item->bap_id
                ? route('bap.show', $item->bap_id)
                : $item->effectiveAttachmentUrl();

            $sheet->setCellValue("A{$row}", $idx + 1);
            $sheet->setCellValue("B{$row}", (int) $item->bap_number);
            $sheet->setCellValue("C{$row}", $item->bap_date ? $item->bap_date->format('d/m/Y') : '-');
            $sheet->setCellValue("D{$row}", $item->formatted_bap_number);
            $sheet->setCellValue("E{$row}", $categoryName);
            $sheet->setCellValue("F{$row}", $item->resolvedLocationLabel());
            $sheet->setCellValue("G{$row}", $item->resolvedBankEntity());
            $sheet->setCellValue("H{$row}", $item->pic ?: '-');
            $sheet->setCellValue("I{$row}", $teamNames !== '' ? $teamNames : '-');
            $sheet->setCellValueExplicit("J{$row}", trim((string) ($item->receipt_proof ?? '')), DataType::TYPE_STRING);
            $sheet->setCellValue("K{$row}", $jenisText);
            $sheet->setCellValue("L{$row}", $nominal);
            $sheet->setCellValue("M{$row}", $coordMeta['label']);
            $sheet->setCellValue("N{$row}", $coordNamesText);
            $sheet->setCellValue("O{$row}", $item->statusLabel());
            $sheet->setCellValue("P{$row}", $attachmentLabel);

            if ($attachmentUrl && $attachmentLabel !== '-') {
                $fullUrl = str_starts_with($attachmentUrl, 'http') ? $attachmentUrl : url($attachmentUrl);
                $sheet->getCell("P{$row}")->getHyperlink()->setUrl($fullUrl);
            }

            $isZebra = ($idx % 2) === 1;
            $rowStyle = [
                'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ];
            if ($isZebra) {
                $rowStyle['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]];
            }
            $sheet->getStyle("A{$row}:P{$row}")->applyFromArray($rowStyle);

            foreach (['A', 'B', 'C', 'K', 'M', 'O'] as $c) {
                $sheet->getStyle("{$c}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle("B{$row}")->getFont()->setBold(true);
            $sheet->getStyle("L{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L{$row}")->getNumberFormat()->setFormatCode('#,##0');

            if ($attachmentUrl && $attachmentLabel !== '-') {
                $sheet->getStyle("P{$row}")->getFont()->setColor(new Color('FF1D4ED8'))->setUnderline(true);
            }

            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;
        }

        if ($records->isEmpty()) {
            $sheet->mergeCells("A{$row}:P{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada data Nomor Urut BAP.');
            $sheet->getStyle("A{$row}:P{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(24);
        } else {
            $lastDataRow = $row - 1;
            $sheet->mergeCells("A{$row}:K{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL (' . $records->count() . ' BAP)');
            $sheet->setCellValue("L{$row}", "=SUM(L{$dataStartRow}:L{$lastDataRow})");

            $sheet->getStyle("A{$row}:P{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBHEADER_BG]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    'top'        => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
                ],
            ]);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getRowDimension($row)->setRowHeight(22);

            $sheet->setAutoFilter("A{$headerRow}:P{$lastDataRow}");
        }

        $sheet->freezePane('A' . ($headerRow + 1));
    }

    private function configurePage(Worksheet $sheet): void
    {
        $widths = [
            'A' => 6,
            'B' => 13,
            'C' => 25,
            'D' => 26,
            'E' => 26,
            'F' => 15,
            'G' => 28,
            'H' => 18,
            'I' => 22,
            'J' => 28,
            'K' => 20,
            'L' => 22,
            'M' => 20,
            'N' => 12,
            'O' => 26,
        ];

        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
    }
}
