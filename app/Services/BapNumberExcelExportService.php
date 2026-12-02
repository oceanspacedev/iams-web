<?php

namespace App\Services;

use App\Models\BapNumber;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BapNumberExcelExportService
{
    public const SHEET_TITLE = 'NOMER BAP AUDIT';

    private const HEADER_BG = '111827';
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
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_TITLE);
        $sheet->setShowGridLines(true);

        $this->configurePage($sheet);

        $row = 1;

        // Title Row
        $sheet->mergeCells("A{$row}:L{$row}");
        $sheet->setCellValue("A{$row}", 'REGISTER NOMER BAP AUDIT');
        $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        // Subtitle / Metadata Row
        $filterParts = [];
        if (!empty($filters['business_entity'])) {
            $filterParts[] = 'Badan Usaha: ' . $filters['business_entity'];
        } else {
            $filterParts[] = 'Badan Usaha: Semua (Diurutkan per Badan Usaha)';
        }
        if (!empty($filters['status'])) {
            $filterParts[] = 'Status: ' . ($filters['status'] === BapNumber::STATUS_SELESAI ? 'Selesai' : 'Pending');
        }
        if (!empty($filters['so_result_type'])) {
            $filterParts[] = 'Jenis Hasil SO: ' . $filters['so_result_type'];
        }
        $filterParts[] = 'Dicetak: ' . Carbon::now()->format('d/m/Y H:i');

        $sheet->mergeCells("A{$row}:L{$row}");
        $sheet->setCellValue("A{$row}", implode('  |  ', $filterParts));
        $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row += 2; // blank spacing row before table

        // Table Header Row
        $headerRow = $row;
        $headers = [
            'A' => 'NO',
            'B' => 'TANGGAL',
            'C' => 'BADAN USAHA',
            'D' => 'NOMER BAP',
            'E' => 'FORMAT PENULISAN BAP',
            'F' => 'PIC',
            'G' => 'KODE GUDANG',
            'H' => 'KEPERLUAN',
            'I' => 'JENIS HASIL SO',
            'J' => 'NOMINAL (Rp)',
            'K' => 'STATUS',
            'L' => 'LAMPIRAN',
        ];

        foreach ($headers as $col => $label) {
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }

        $sheet->getStyle("A{$headerRow}:L{$headerRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::HEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $row++;

        $dataStartRow = $row;
        $totalNominal = 0.0;

        foreach ($records->values() as $idx => $item) {
            $entities = is_array($item->business_entities) ? $item->business_entities : [];
            $entitiesText = implode(', ', $entities);
            $soTypes = is_array($item->so_result_types) ? $item->so_result_types : [];
            $soTypesText = count($soTypes) > 0 ? implode(', ', $soTypes) : '-';
            $nominal = (float) ($item->nominal ?? 0);
            $totalNominal += $nominal;

            $attachmentLabel = $item->attachment_name ?: '-';
            $attachmentUrl = $item->attachmentUrl();

            $sheet->setCellValue("A{$row}", $idx + 1);
            $sheet->setCellValue("B{$row}", $item->bap_date ? $item->bap_date->format('d/m/Y') : '-');
            $sheet->setCellValue("C{$row}", $entitiesText !== '' ? $entitiesText : $item->primary_business_entity);
            $sheet->setCellValue("D{$row}", (int) $item->bap_number);
            $sheet->setCellValue("E{$row}", $item->formatted_bap_number);
            $sheet->setCellValue("F{$row}", $item->pic);
            $sheet->setCellValue("G{$row}", $item->store_code ?: '-');
            $sheet->setCellValue("H{$row}", $item->purpose);
            $sheet->setCellValue("I{$row}", $soTypesText);
            $sheet->setCellValue("J{$row}", $nominal);
            $sheet->setCellValue("K{$row}", $item->statusLabel());
            $sheet->setCellValue("L{$row}", $attachmentLabel);

            if ($attachmentUrl && $attachmentLabel !== '-') {
                $fullUrl = str_starts_with($attachmentUrl, 'http')
                    ? $attachmentUrl
                    : url($attachmentUrl);
                $sheet->getCell("L{$row}")->getHyperlink()->setUrl($fullUrl);
            }

            $isZebra = ($idx % 2) === 1;
            $rowStyle = [
                'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ];
            if ($isZebra) {
                $rowStyle['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]];
            }
            $sheet->getStyle("A{$row}:L{$row}")->applyFromArray($rowStyle);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("K{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            if ($attachmentUrl && $attachmentLabel !== '-') {
                $sheet->getStyle("L{$row}")->getFont()->setUnderline(true);
            }

            $sheet->getRowDimension($row)->setRowHeight(-1);
            $row++;
        }

        if ($records->isEmpty()) {
            $sheet->mergeCells("A{$row}:L{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada data Nomor BAP Audit.');
            $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(24);
            $row++;
        } else {
            // Total Row
            $lastDataRow = $row - 1;
            $sheet->mergeCells("A{$row}:I{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL (' . $records->count() . ' Data)');
            $sheet->setCellValue("J{$row}", "=SUM(J{$dataStartRow}:J{$lastDataRow})");
            $sheet->setCellValue("K{$row}", '');
            $sheet->setCellValue("L{$row}", '');

            $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBHEADER_BG]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    'top'        => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
                ],
            ]);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getRowDimension($row)->setRowHeight(22);

            $sheet->setAutoFilter("A{$headerRow}:L{$lastDataRow}");
        }

        $sheet->freezePane('A' . ($headerRow + 1));

        $entitySlug = !empty($filters['business_entity'])
            ? '_' . Str::upper(Str::slug((string) $filters['business_entity'], '_'))
            : '';
        $filename = 'NOMER_BAP_AUDIT' . $entitySlug . '_' . Carbon::now()->format('Y-m-d') . '.xlsx';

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

    private function configurePage(Worksheet $sheet): void
    {
        $widths = [
            'A' => 6,
            'B' => 13,
            'C' => 28,
            'D' => 12,
            'E' => 30,
            'F' => 18,
            'G' => 15,
            'H' => 32,
            'I' => 24,
            'J' => 18,
            'K' => 12,
            'L' => 28,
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
