<?php

namespace App\Services;

use App\Models\AuditChecklist;
use Carbon\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditChecklistExcelExportService
{
    public const SHEET_TITLE = 'FORM CEKLIS AUDIT';

    private const DARK = '111827';
    private const SECTION_BG = 'F3F4F6';
    private const ZEBRA_BG = 'F9FAFB';
    private const BORDER_DARK = '111827';
    private const BORDER_GRID = 'D1D5DB';
    private const TEXT_DARK = '111827';
    private const TEXT_MUTED = '4B5563';

    public function export(AuditChecklist $checklist): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_TITLE);
        $sheet->setShowGridLines(true);

        $this->configurePage($sheet);

        $row = 1;

        // Title Banner
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'FORM CEKLIS AUDIT — ' . strtoupper($checklist->template_name));
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(28);
        $row++;

        // Subtitle
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'No. Ceklis: ' . $checklist->checklist_number . '  |  Status: ' . $checklist->statusLabel() . '  |  Dicetak: ' . Carbon::now()->format('d/m/Y H:i'));
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row += 2;

        // Metadata Grid
        $metaRows = [
            ['Unit / Toko / Gudang', trim($checklist->store_name . ($checklist->store_code ? " ({$checklist->store_code})" : '')), 'Tanggal Pemeriksaan', $checklist->check_date ? $checklist->check_date->format('d/m/Y') : '-'],
            ['Badan Usaha', $checklist->business_entity ?: '-', 'Auditor', $checklist->auditor_name ?: '-'],
            ['Template Ceklis', $checklist->template_name, 'PIC Unit / Auditee', $checklist->auditee_pic ?: '-'],
        ];

        foreach ($metaRows as $mr) {
            $sheet->setCellValue("A{$row}", $mr[0]);
            $sheet->setCellValue("B{$row}", $mr[1]);
            $sheet->setCellValue("C{$row}", $mr[2]);
            $sheet->setCellValue("D{$row}", $mr[3]);

            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]],
            ]);
            $sheet->getStyle("C{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        $row++;

        // Summary Strip
        $scoreDisplay = number_format((float) $checklist->compliance_score, 1, ',', '.') . '%';
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue(
            "A{$row}",
            "RINGKASAN HASIL  |  Skor Kepatuhan: {$scoreDisplay}  |  Sesuai: {$checklist->verified_count}  |  Tidak Sesuai: {$checklist->not_verified_count}  |  N/A: {$checklist->na_count}  |  Terisi: {$checklist->answered_items}/{$checklist->total_items}"
        );
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(22);
        $row += 2;

        // Table Header
        $headerRow = $row;
        $sheet->setCellValue("A{$headerRow}", 'NO');
        $sheet->setCellValue("B{$headerRow}", 'ASPEK / KRITERIA PEMERIKSAAN');
        $sheet->setCellValue("C{$headerRow}", 'STATUS');
        $sheet->setCellValue("D{$headerRow}", 'CATATAN');

        $sheet->getStyle("A{$headerRow}:D{$headerRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(24);
        $row++;

        // Sections & Items
        $sections = is_array($checklist->responses) ? $checklist->responses : [];
        $itemNo = 1;

        foreach ($sections as $sIdx => $section) {
            $letter = chr(65 + ($sIdx % 26));
            $secTitle = trim((string) ($section['title'] ?? 'Bagian ' . $letter));

            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", "{$letter}. {$secTitle}");
            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;

            foreach (($section['items'] ?? []) as $item) {
                $answer = $item['answer'] ?? null;
                $statusText = match ($answer) {
                    AuditChecklist::ANSWER_VERIFIED     => '✓ Sesuai',
                    AuditChecklist::ANSWER_NOT_VERIFIED => '✗ Tidak Sesuai',
                    AuditChecklist::ANSWER_NA           => 'N/A',
                    default                             => '-',
                };

                $sheet->setCellValue("A{$row}", $itemNo);
                $sheet->setCellValue("B{$row}", (string) ($item['label'] ?? '-'));
                $sheet->setCellValue("C{$row}", $statusText);
                $sheet->setCellValue("D{$row}", filled($item['note'] ?? null) ? (string) $item['note'] : '-');

                $rowStyle = [
                    'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    ],
                ];
                if ($answer === AuditChecklist::ANSWER_NOT_VERIFIED) {
                    $rowStyle['font']['bold'] = true;
                }
                $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($rowStyle);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($row)->setRowHeight(-1);

                $itemNo++;
                $row++;
            }
        }

        // General Notes
        if (filled($checklist->general_notes)) {
            $row++;
            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", 'CATATAN UMUM / KESIMPULAN');
            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", $checklist->general_notes);
            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(42);
            $row++;
        }

        // Signature Block
        $row += 2;
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->mergeCells("C{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'Diperiksa Oleh (Auditor)');
        $sheet->setCellValue("C{$row}", 'Diketahui Oleh (PIC Unit / Auditee)');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row += 4;

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->mergeCells("C{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", '( ' . ($checklist->auditor_name ?: '........................') . ' )');
        $sheet->setCellValue("C{$row}", '( ' . ($checklist->auditee_pic ?: '........................') . ' )');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->freezePane('A' . ($headerRow + 1));

        $safeStore = Str::upper(Str::slug($checklist->store_code ?: $checklist->store_name, '_'));
        $safeDate = $checklist->check_date ? $checklist->check_date->format('Y-m-d') : date('Y-m-d');
        $filename = "FORM_CEKLIS_{$safeStore}_{$safeDate}.xlsx";

        $path = tempnam(sys_get_temp_dir(), 'iams_chk_');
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
        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(52);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(36);

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
    }
}
