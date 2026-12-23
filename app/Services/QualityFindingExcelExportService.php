<?php

namespace App\Services;

use App\Models\QualityFinding;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QualityFindingExcelExportService
{
    private const HEADER_BG = '111827';
    private const SUBHEADER_BG = 'F3F4F6';
    private const ZEBRA_BG = 'F9FAFB';
    private const BORDER_GRID = 'D1D5DB';
    private const BORDER_DARK = '374151';
    private const TEXT_DARK = '111827';
    private const TEXT_MUTED = '4B5563';

    public const INDONESIAN_MONTHS = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Export filtered Finding Quality records into a clean, formatted Excel workbook.
     *
     * @param  Collection<int, QualityFinding>  $records
     * @param  array{search?: string, month?: string, year?: string, category?: string}  $filters
     */
    public function export(Collection $records, array $filters = []): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('IAMS - Internal Audit Management System')
            ->setTitle('Laporan Finding Quality')
            ->setSubject('Laporan Finding Quality');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('FINDING QUALITY');

        $this->buildSheet($sheet, $records, $filters);

        $filename = $this->buildFilename($filters);

        return new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'max-age=0',
        ]);
    }

    /**
     * @param  Collection<int, QualityFinding>  $records
     * @param  array{search?: string, month?: string, year?: string, category?: string}  $filters
     */
    private function buildSheet(Worksheet $sheet, Collection $records, array $filters): void
    {
        $sheet->setShowGridLines(true);

        $widths = [
            'A' => 6,
            'B' => 18,
            'C' => 26,
            'D' => 14,
            'E' => 24,
            'F' => 12,
            'G' => 30,
            'H' => 34,
            'I' => 40,
            'J' => 13,
            'K' => 14,
            'L' => 22,
            'M' => 34,
            'N' => 28,
            'O' => 34,
            'P' => 26,
            'Q' => 20,
        ];

        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $row = 1;

        // Title Row
        $sheet->mergeCells("A{$row}:Q{$row}");
        $sheet->setCellValue("A{$row}", 'LAPORAN FINDING QUALITY (HIGH-IMPACT AUDIT FINDINGS)');
        $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        // Filter & Timestamp Subtitle
        $categories = QualityFinding::categories();
        $subtitleParts = [
            'Periode: ' . $this->resolvePeriodDisplay($filters),
        ];
        if (!empty($filters['category'])) {
            $catLabel = $categories[$filters['category']]['label'] ?? $filters['category'];
            $subtitleParts[] = 'Kategori: ' . $catLabel;
        } else {
            $subtitleParts[] = 'Kategori: Semua Kategori';
        }
        if (!empty($filters['search'])) {
            $subtitleParts[] = 'Pencarian: "' . $filters['search'] . '"';
        }
        $subtitleParts[] = 'Dicetak: ' . Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

        $sheet->mergeCells("A{$row}:Q{$row}");
        $sheet->setCellValue("A{$row}", implode('  |  ', $subtitleParts));
        $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $row++;

        // Compact Summary Row
        $countImpact50m = $records->filter(fn (QualityFinding $r) => in_array(QualityFinding::CATEGORY_IMPACT_50M, $r->quality_categories, true))->count();
        $countFraud = $records->filter(fn (QualityFinding $r) => in_array(QualityFinding::CATEGORY_FRAUD_RISK, $r->quality_categories, true))->count();
        $countSystem = $records->filter(fn (QualityFinding $r) => in_array(QualityFinding::CATEGORY_SYSTEM_CONTROL, $r->quality_categories, true))->count();
        $countOrg = $records->filter(fn (QualityFinding $r) => in_array(QualityFinding::CATEGORY_ORG_STRUCTURE, $r->quality_categories, true))->count();
        $totalImpact = $records->sum(fn (QualityFinding $r) => $this->resolveImpactAmount($r));

        $summaryText = sprintf(
            'Total: %d temuan   |   Impact >= 50 Jt: %d   |   Risiko Fraud: %d   |   Sistem/Kontrol: %d   |   Struktur Org: %d   |   Total Dampak: Rp %s',
            $records->count(),
            $countImpact50m,
            $countFraud,
            $countSystem,
            $countOrg,
            number_format($totalImpact, 0, ',', '.')
        );
        $sheet->mergeCells("A{$row}:Q{$row}");
        $sheet->setCellValue("A{$row}", $summaryText);
        $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBHEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
            ],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(22);
        $row += 2;

        // Table Header
        $headerRow = $row;
        $headers = [
            'A' => 'NO',
            'B' => 'TANGGAL LAPOR',
            'C' => 'NO. AUDIT',
            'D' => 'TANGGAL AUDIT',
            'E' => 'TOKO / UNIT',
            'F' => 'KODE',
            'G' => 'KATEGORI FINDING QUALITY',
            'H' => 'JUDUL TEMUAN KRITIS',
            'I' => 'URAIAN TEMUAN',
            'J' => 'SEVERITY',
            'K' => 'STATUS TEMUAN',
            'L' => 'NILAI DAMPAK / KERUGIAN (Rp)',
            'M' => 'ROOT CAUSE',
            'N' => 'MASALAH SISTEMIK',
            'O' => 'REKOMENDASI',
            'P' => 'CATATAN AUDITOR',
            'Q' => 'PELAPOR',
        ];

        foreach ($headers as $col => $label) {
            $sheet->setCellValue("{$col}{$headerRow}", $label);
        }

        $sheet->getStyle("A{$headerRow}:Q{$headerRow}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::HEADER_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_DARK]],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(30);
        $row++;

        $dataStartRow = $row;

        foreach ($records->values() as $idx => $qf) {
            $catLabels = collect($qf->quality_categories)
                ->map(fn (string $key) => $categories[$key]['label'] ?? $key)
                ->filter()
                ->implode(', ');

            $reportedDate = $qf->created_at
                ? $qf->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i')
                : '-';
            $auditDate = $qf->audit?->audit_date
                ? $qf->audit->audit_date->format('d/m/Y')
                : '-';
            $storeName = $qf->audit?->store?->name ?? ($qf->audit?->location ?: '-');
            $storeCode = $qf->audit?->store?->code ?? '-';
            $impactVal = $this->resolveImpactAmount($qf);

            $sheet->setCellValue("A{$row}", $idx + 1);
            $sheet->setCellValue("B{$row}", $reportedDate);
            $sheet->setCellValue("C{$row}", $qf->audit?->audit_number ?? '-');
            $sheet->setCellValue("D{$row}", $auditDate);
            $sheet->setCellValue("E{$row}", $storeName);
            $sheet->setCellValue("F{$row}", $storeCode);
            $sheet->setCellValue("G{$row}", $catLabels ?: '-');
            $sheet->setCellValue("H{$row}", $qf->title ?: '-');
            $sheet->setCellValue("I{$row}", $qf->finding?->finding ?? '-');
            $sheet->setCellValue("J{$row}", strtoupper((string) ($qf->finding?->severity ?? 'MINOR')));
            $sheet->setCellValue("K{$row}", strtoupper((string) ($qf->finding?->status ?? 'OPEN')));
            $sheet->setCellValue("L{$row}", $impactVal);
            $sheet->setCellValue("M{$row}", $qf->root_cause ?: '-');
            $sheet->setCellValue("N{$row}", $qf->systemic_issue ?: '-');
            $sheet->setCellValue("O{$row}", $qf->recommendation ?: '-');
            $sheet->setCellValue("P{$row}", $qf->auditor_notes ?: '-');
            $sheet->setCellValue("Q{$row}", $qf->reporter?->name ?? 'System');

            $rowStyle = [
                'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ];
            if ($idx % 2 === 1) {
                $rowStyle['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ZEBRA_BG]];
            }
            $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray($rowStyle);

            foreach (['A', 'B', 'D', 'F', 'J', 'K'] as $centerCol) {
                $sheet->getStyle("{$centerCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle("L{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L{$row}")->getNumberFormat()->setFormatCode('#,##0');

            // Auto-estimate comfortable row height for long root cause / finding text
            $maxLines = max(
                1,
                (int) ceil(mb_strlen((string) ($qf->finding?->finding ?? '')) / 38),
                (int) ceil(mb_strlen((string) ($qf->root_cause ?? '')) / 32),
                (int) ceil(mb_strlen((string) ($qf->recommendation ?? '')) / 32),
                (int) ceil(mb_strlen((string) ($qf->title ?? '')) / 32)
            );
            $sheet->getRowDimension($row)->setRowHeight(min(120, max(24, $maxLines * 14 + 8)));

            $row++;
        }

        if ($records->isEmpty()) {
            $sheet->mergeCells("A{$row}:Q{$row}");
            $sheet->setCellValue("A{$row}", 'Tidak ada data Finding Quality pada periode / filter yang dipilih.');
            $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(26);
        } else {
            $lastDataRow = $row - 1;
            $sheet->mergeCells("A{$row}:K{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL (' . $records->count() . ' TEMUAN)');
            $sheet->setCellValue("L{$row}", "=SUM(L{$dataStartRow}:L{$lastDataRow})");
            $sheet->mergeCells("M{$row}:Q{$row}");
            $sheet->setCellValue("M{$row}", '');

            $sheet->getStyle("A{$row}:Q{$row}")->applyFromArray([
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
            $sheet->getRowDimension($row)->setRowHeight(24);

            $sheet->setAutoFilter("A{$headerRow}:Q{$lastDataRow}");
        }

        $sheet->freezePane('A' . ($headerRow + 1));

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
    }

    private function resolveImpactAmount(QualityFinding $qf): float
    {
        $impact = (float) ($qf->impact_amount ?? 0);
        if ($impact > 0) {
            return $impact;
        }

        return (float) ($qf->finding?->loss_amount ?? 0);
    }

    /**
     * @param  array{search?: string, month?: string, year?: string, category?: string}  $filters
     */
    private function resolvePeriodDisplay(array $filters): string
    {
        $monthNum = !empty($filters['month']) && is_numeric($filters['month']) ? (int) $filters['month'] : null;
        $yearNum = !empty($filters['year']) && is_numeric($filters['year']) ? (int) $filters['year'] : null;

        $monthName = $monthNum && isset(self::INDONESIAN_MONTHS[$monthNum])
            ? self::INDONESIAN_MONTHS[$monthNum]
            : null;

        if ($monthName && $yearNum) {
            return "{$monthName} {$yearNum}";
        }
        if ($monthName) {
            return "Bulan {$monthName} (Semua Tahun)";
        }
        if ($yearNum) {
            return "Tahun {$yearNum}";
        }

        return 'Semua Periode';
    }

    /**
     * @param  array{search?: string, month?: string, year?: string, category?: string}  $filters
     */
    private function buildFilename(array $filters): string
    {
        $parts = ['Laporan_Finding_Quality'];

        $monthNum = !empty($filters['month']) && is_numeric($filters['month']) ? (int) $filters['month'] : null;
        $yearNum = !empty($filters['year']) && is_numeric($filters['year']) ? (int) $filters['year'] : null;

        if ($monthNum && isset(self::INDONESIAN_MONTHS[$monthNum])) {
            $parts[] = strtoupper(self::INDONESIAN_MONTHS[$monthNum]);
        }
        if ($yearNum) {
            $parts[] = (string) $yearNum;
        }
        if (!$monthNum && !$yearNum) {
            $parts[] = 'Semua_Periode';
        }
        if (!empty($filters['category'])) {
            $parts[] = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $filters['category']) ?? '');
        }

        $parts[] = Carbon::now('Asia/Jakarta')->format('Y-m-d');

        return implode('_', array_filter($parts)) . '.xlsx';
    }
}
