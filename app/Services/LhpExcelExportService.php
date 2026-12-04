<?php

namespace App\Services;

use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LhpExcelExportService
{
    private const NAVY = '111827';
    private const SLATE_BG = 'F9FAFB';
    private const TOPIC_BG = 'F3F4F6';
    private const TOPIC_TEXT = '111827';
    private const BORDER_GRID = '9CA3AF';
    private const BORDER_LIGHT = 'D1D5DB';
    private const TEXT_DARK = '111827';
    private const TEXT_MUTED = '4B5563';

    private const COL_COUNT = 13; // A..M

    public function __construct(
        private readonly LhpCompilerService $compiler,
    ) {}

    public function export(array $compiled, array $overrides = []): BinaryFileResponse
    {
        $meta = $compiled['meta'];
        $summary = $compiled['summary'];
        $groups = $compiled['groups'] ?? [];
        $resolved = $this->compiler->resolveExportData($compiled, $overrides);

        $docNumber = $resolved['document_number'];
        $conclusion = $resolved['conclusion'];
        $auditorSign = $resolved['auditor_sign'];
        $reviewerSign = $resolved['reviewer_sign'];
        $auditeeSigns = $resolved['auditee_signs'] ?? [['role' => 'Pimpinan Unit', 'name' => $resolved['auditee_sign']]];
        $entity = $resolved['entity'] ?? ($meta['entity'] ?? null);
        $logoPath = $resolved['entity_model']?->localLogoPath() ?? PublicAssetHelper::localPath($entity['logo_path'] ?? null);
        $tempLogoPath = null;
        if (!$logoPath && !empty($entity['logo_path'])) {
            $logoBytes = PublicAssetHelper::readBytes($entity['logo_path']);
            if ($logoBytes !== null) {
                $ext = strtolower(pathinfo((string) $entity['logo_path'], PATHINFO_EXTENSION)) ?: 'png';
                $tmp = tempnam(sys_get_temp_dir(), 'iams_logo_');
                $tempLogoPath = $tmp . '.' . $ext;
                @unlink($tmp);
                file_put_contents($tempLogoPath, $logoBytes);
                $logoPath = $tempLogoPath;
            }
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('LHP');
        $sheet->setShowGridLines(true);

        $this->configurePage($sheet);
        $row = 1;

        $row = $this->writeHeader($sheet, $row, $meta, $docNumber, $entity, $logoPath);
        $row = $this->writeSummarySection($sheet, $row, $summary);
        $row = $this->writeFindingsMatrix($sheet, $row, $groups);
        $row = $this->writeConclusionSection($sheet, $row, $conclusion);
        $this->writeSignatureSection($sheet, $row, $auditorSign, $reviewerSign, $auditeeSigns);

        $filename = $this->compiler->exportFilename($meta['store']['name'] ?? 'Unit', $docNumber, 'xlsx');

        $path = tempnam(sys_get_temp_dir(), 'iams_lhp_');
        $xlsxPath = $path . '.xlsx';
        @unlink($path);

        $writer = new Xlsx($spreadsheet);
        $writer->save($xlsxPath);
        if ($tempLogoPath) {
            @unlink($tempLogoPath);
        }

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
            'C' => 20,
            'D' => 36,
            'E' => 18,
            'F' => 15,
            'G' => 15,
            'H' => 26,
            'I' => 28,
            'J' => 13,
            'K' => 28,
            'L' => 20,
            'M' => 15,
        ];

        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
    }

    private function writeHeader(Worksheet $sheet, int $row, array $meta, string $docNumber, ?array $entity = null, ?string $logoPath = null): int
    {
        $lastCol = Coordinate::stringFromColumnIndex(self::COL_COUNT);

        // Kop Surat Badan Usaha
        if ($entity) {
            $entityName = strtoupper((string) ($entity['legal_name'] ?? $entity['name'] ?? 'INTERNAL AUDIT MANAGEMENT SYSTEM'));
            $entityAddress = trim((string) ($entity['address'] ?? ''));
            $entityPhone = trim((string) ($entity['phone'] ?? ''));

            $startKopRow = $row;
            $hasLogo = $logoPath && is_file($logoPath);
            $textStartCol = $hasLogo ? 'C' : 'A';
            $textEndCol = $hasLogo ? 'K' : $lastCol;

            $sheet->mergeCells("{$textStartCol}{$row}:{$textEndCol}{$row}");
            $sheet->setCellValue("{$textStartCol}{$row}", $entityName);
            $sheet->getStyle("{$textStartCol}{$row}:{$textEndCol}{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_BOTTOM],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            if ($entityAddress !== '') {
                $sheet->mergeCells("{$textStartCol}{$row}:{$textEndCol}{$row}");
                $sheet->setCellValue("{$textStartCol}{$row}", $entityAddress);
                $sheet->getStyle("{$textStartCol}{$row}:{$textEndCol}{$row}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'size' => 8.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(16);
                $row++;
            }

            if ($entityPhone !== '') {
                $sheet->mergeCells("{$textStartCol}{$row}:{$textEndCol}{$row}");
                $sheet->setCellValue("{$textStartCol}{$row}", "No. Telp. {$entityPhone}");
                $sheet->getStyle("{$textStartCol}{$row}:{$textEndCol}{$row}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'size' => 8.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_TOP],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(15);
                $row++;
            }

            $endKopRow = max($startKopRow, $row - 1);
            if ($hasLogo) {
                $rowCount = ($endKopRow - $startKopRow) + 1;
                if ($rowCount === 1) {
                    $sheet->getRowDimension($startKopRow)->setRowHeight(42);
                } elseif ($rowCount === 2) {
                    $sheet->getRowDimension($startKopRow)->setRowHeight(24);
                    $sheet->getRowDimension($endKopRow)->setRowHeight(22);
                }

                $sheet->mergeCells("A{$startKopRow}:B{$endKopRow}");
                $drawing = new Drawing();
                $drawing->setName($entityName);
                $drawing->setPath($logoPath);
                $drawing->setCoordinates("A{$startKopRow}");
                $drawing->setOffsetX(8);
                $drawing->setOffsetY(4);
                $drawing->setHeight(42);
                $drawing->setWorksheet($sheet);
            }

            $sheet->getStyle("A{$endKopRow}:{$lastCol}{$endKopRow}")->applyFromArray([
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['argb' => 'FF' . self::NAVY]]],
            ]);
            $row++;
        }

        // Title bar
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", 'LAPORAN HASIL PEMERIKSAAN (LHP)');
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 14, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(28);
        $row++;

        // Subtitle bar
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $meta['subtitle']);
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TOPIC_TEXT]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::TOPIC_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(20);
        $row += 2;

        // Metadata pairs
        $storeLabel = trim(($meta['store']['name'] ?? '—') . (($meta['store']['code'] ?? '—') !== '—' ? " ({$meta['store']['code']})" : ''));
        $areaRegional = implode(' / ', array_filter([
            ($meta['store']['area'] ?? '—') !== '—' ? $meta['store']['area'] : null,
            ($meta['store']['regional'] ?? '—') !== '—' ? $meta['store']['regional'] : null,
        ])) ?: '—';

        $pairs = [
            ['No. LHP', $docNumber, 'Divisi / Kategori', $meta['categories_label']],
            ['Toko / Unit', $storeLabel, 'Jenis Audit', $meta['audit_types_label']],
            ['Badan Usaha', $meta['store']['business_entity'] ?? '—', 'Tim Auditor', $meta['auditors_label']],
            ['Area / Regional', $areaRegional, 'Periode Pemeriksaan', $meta['period_label']],
        ];

        foreach ($pairs as [$k1, $v1, $k2, $v2]) {
            $sheet->mergeCells("A{$row}:B{$row}");
            $sheet->mergeCells("C{$row}:F{$row}");
            $sheet->mergeCells("G{$row}:H{$row}");
            $sheet->mergeCells("I{$row}:{$lastCol}{$row}");

            $sheet->setCellValue("A{$row}", $k1);
            $sheet->setCellValue("C{$row}", $v1);
            $sheet->setCellValue("G{$row}", $k2);
            $sheet->setCellValue("I{$row}", $v2);

            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            foreach (["A{$row}:B{$row}", "G{$row}:H{$row}"] as $labelRange) {
                $sheet->getStyle($labelRange)->applyFromArray([
                    'font' => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SLATE_BG]],
                ]);
            }
            $sheet->getRowDimension($row)->setRowHeight(19);
            $row++;
        }

        return $row + 1;
    }

    private function writeSummarySection(Worksheet $sheet, int $row, array $summary): int
    {
        $row = $this->writeSectionHeading($sheet, $row, 'I. RINGKASAN EKSEKUTIF & CAPAIAN');

        $blocks = [
            ['A', 'C', 'TOTAL AUDIT / AREA', "{$summary['audits_count']} Audit  |  {$summary['scopes_count']} Ruang Lingkup"],
            ['D', 'F', 'TOTAL TEMUAN & PROGRES', "{$summary['total_findings']} Temuan  ({$summary['completion_rate']}% Closed)"],
            ['G', 'I', 'STATUS TEMUAN', "Open: {$summary['by_status']['open']} | Progres: {$summary['by_status']['in_progress']} | Review: {$summary['by_status']['waiting_verification']} | Closed: {$summary['by_status']['closed']}"],
            ['J', 'K', 'SEVERITY', "Major: {$summary['by_severity']['major']} | Med: {$summary['by_severity']['medium']} | Min: {$summary['by_severity']['minor']} | Cont: {$summary['by_severity']['continuous']} | Sesuai: " . ($summary['by_severity']['kesesuaian'] ?? 0)],
            ['L', 'M', 'TOTAL NBH / NBL', 'NBH Rp ' . number_format($summary['total_loss'], 0, ',', '.') . "\nNBL Rp " . number_format($summary['total_surplus'], 0, ',', '.')],
        ];

        $labelRow = $row;
        $valueRow = $row + 1;

        foreach ($blocks as [$c1, $c2, $label, $value]) {
            $sheet->mergeCells("{$c1}{$labelRow}:{$c2}{$labelRow}");
            $sheet->mergeCells("{$c1}{$valueRow}:{$c2}{$valueRow}");

            $sheet->setCellValue("{$c1}{$labelRow}", $label);
            $sheet->setCellValue("{$c1}{$valueRow}", $value);

            $sheet->getStyle("{$c1}{$labelRow}:{$c2}{$labelRow}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 8, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SLATE_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]]],
            ]);
            $sheet->getStyle("{$c1}{$valueRow}:{$c2}{$valueRow}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]]],
            ]);
        }

        $sheet->getRowDimension($labelRow)->setRowHeight(18);
        $sheet->getRowDimension($valueRow)->setRowHeight(30);

        return $valueRow + 2;
    }

    private function writeFindingsMatrix(Worksheet $sheet, int $row, array $groups): int
    {
        $row = $this->writeSectionHeading($sheet, $row, 'II. MATRIKS TEMUAN PER RUANG LINGKUP');
        $lastCol = Coordinate::stringFromColumnIndex(self::COL_COUNT);

        $headers = [
            'NO',
            'TANGGAL',
            'NO. SURAT TUGAS',
            'URAIAN TEMUAN',
            'SOP TERKAIT',
            'NBH (Rp)',
            'NBL (Rp)',
            'OPINI AUDITOR',
            'REKOMENDASI PERBAIKAN',
            'SEVERITY',
            'ACTION PLAN',
            'PIC & DEADLINE',
            'STATUS',
        ];

        foreach ($headers as $idx => $heading) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}{$row}", $heading);
        }

        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        if (empty($groups)) {
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", 'Tidak ada temuan tercatat sesuai filter yang dipilih.');
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'italic' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(24);

            return $row + 2;
        }

        foreach ($groups as $group) {
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $scopeText = strtoupper($group['scope_name'])
                . "  ({$group['findings_count']} Temuan  |  Open/Progres: {$group['open_count']}  |  Closed: {$group['closed_count']})";
            $sheet->setCellValue("A{$row}", "{$group['index']}. {$scopeText}");
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TOPIC_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::TOPIC_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            foreach ($group['items'] as $item) {
                $sopText = $item['sop_code']
                    ? trim($item['sop_code'] . ($item['sop_title'] ? " — {$item['sop_title']}" : ''))
                    : '-';

                $picDeadlineParts = array_filter([
                    $item['pic'] ? 'PIC: ' . $item['pic'] : null,
                    $item['deadline_label'] ? 'Target: ' . $item['deadline_label'] : null,
                ]);
                $picDeadlineText = !empty($picDeadlineParts) ? implode("\n", $picDeadlineParts) : '-';

                $dateStr = $item['audit_date']
                    ? Carbon::parse($item['audit_date'])->format('d/m/Y')
                    : '-';

                $sheet->setCellValue("A{$row}", $item['no']);
                $sheet->setCellValue("B{$row}", $dateStr);
                $sheet->setCellValue("C{$row}", $item['audit_number']);
                $sheet->setCellValue("D{$row}", $item['finding_text']);
                $sheet->setCellValue("E{$row}", $sopText);
                $sheet->setCellValue("F{$row}", $item['loss_amount'] > 0 ? $item['loss_amount'] : null);
                $sheet->setCellValue("G{$row}", $item['surplus_amount'] > 0 ? $item['surplus_amount'] : null);
                $sheet->setCellValue("H{$row}", $item['auditor_opinion'] ?: '-');
                $sheet->setCellValue("I{$row}", $item['recommendation'] ?: '-');
                $sheet->setCellValue("J{$row}", $item['severity_label']);
                $sheet->setCellValue("K{$row}", $item['action_plan'] ?: 'Belum diisi');
                $sheet->setCellValue("L{$row}", $picDeadlineText);
                $sheet->setCellValue("M{$row}", $item['status_label']);

                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);

                $sheet->getStyle("A{$row}:C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("M{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(
                    \App\Models\Finding::hasDecimalCents($item['loss_amount'] ?? 0) ? '#,##0.00' : '#,##0'
                );
                $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode(
                    \App\Models\Finding::hasDecimalCents($item['surplus_amount'] ?? 0) ? '#,##0.00' : '#,##0'
                );

                if (in_array(strtoupper((string) $item['severity']), ['MAJOR', 'CRITICAL'], true)) {
                    $sheet->getStyle("J{$row}")->getFont()->setBold(true);
                }

                $maxLines = max(
                    $this->estimateLines((string) $item['finding_text'], 32),
                    $this->estimateLines((string) ($item['auditor_opinion'] ?: '-'), 24),
                    $this->estimateLines((string) ($item['recommendation'] ?: '-'), 26),
                    $this->estimateLines((string) ($item['action_plan'] ?: '-'), 26),
                    $this->estimateLines($picDeadlineText, 18),
                );
                $sheet->getRowDimension($row)->setRowHeight(max(22, $maxLines * 14 + 6));
                $row++;
            }
        }

        return $row + 1;
    }

    private function writeConclusionSection(Worksheet $sheet, int $row, string $conclusion): int
    {
        $row = $this->writeSectionHeading($sheet, $row, 'III. CATATAN & KESIMPULAN AUDIT');
        $lastCol = Coordinate::stringFromColumnIndex(self::COL_COUNT);

        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $conclusion);
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SLATE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
        ]);

        $lines = $this->estimateLines($conclusion, 145);
        $sheet->getRowDimension($row)->setRowHeight(max(36, $lines * 15 + 10));

        return $row + 2;
    }

    private function writeSignatureSection(
        Worksheet $sheet,
        int $row,
        string $auditorSign,
        string $reviewerSign,
        array $auditeeSigns
    ): void {
        $row = $this->writeSectionHeading($sheet, $row, 'IV. LEMBAR PENGESAHAN');

        $allBoxes = [
            ['Disusun Oleh (Tim Auditor)', $auditorSign],
            ['Diperiksa Oleh (Koordinator Audit)', $reviewerSign],
        ];
        foreach ($auditeeSigns as $entry) {
            $role = trim((string) ($entry['role'] ?? 'Pimpinan Unit')) ?: 'Pimpinan Unit';
            $roleLabel = (stripos($role, 'diketahui') === 0 || stripos($role, 'diterima') === 0)
                ? $role
                : "Diketahui / Diterima ({$role})";
            $allBoxes[] = [$roleLabel, (string) ($entry['name'] ?? '')];
        }

        $spanMap = [
            1 => [['A', 'M']],
            2 => [['A', 'F'], ['G', 'M']],
            3 => [['A', 'D'], ['E', 'I'], ['J', 'M']],
            4 => [['A', 'C'], ['D', 'F'], ['G', 'I'], ['J', 'M']],
        ];

        foreach (array_chunk($allBoxes, 4) as $chunk) {
            $spans = $spanMap[count($chunk)];
            $roleRow = $row;
            $spaceRow = $row + 1;
            $nameRow = $row + 2;

            foreach ($chunk as $i => [$roleLabel, $name]) {
                [$c1, $c2] = $spans[$i];
                $sheet->mergeCells("{$c1}{$roleRow}:{$c2}{$roleRow}");
                $sheet->mergeCells("{$c1}{$spaceRow}:{$c2}{$spaceRow}");
                $sheet->mergeCells("{$c1}{$nameRow}:{$c2}{$nameRow}");

                $sheet->setCellValue("{$c1}{$roleRow}", $roleLabel);
                $sheet->setCellValue("{$c1}{$nameRow}", $name);

                $sheet->getStyle("{$c1}{$roleRow}:{$c2}{$roleRow}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SLATE_BG]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]]],
                ]);
                $sheet->getStyle("{$c1}{$spaceRow}:{$c2}{$spaceRow}")->applyFromArray([
                    'borders' => [
                        'left'  => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]],
                        'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]],
                    ],
                ]);
                $sheet->getStyle("{$c1}{$nameRow}:{$c2}{$nameRow}")->applyFromArray([
                    'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]]],
                ]);
            }

            $sheet->getRowDimension($roleRow)->setRowHeight(20);
            $sheet->getRowDimension($spaceRow)->setRowHeight(44);
            $sheet->getRowDimension($nameRow)->setRowHeight(22);

            $row += 4;
        }
    }

    private function writeSectionHeading(Worksheet $sheet, int $row, string $title): int
    {
        $lastCol = Coordinate::stringFromColumnIndex(self::COL_COUNT);
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $title);
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
            'font'      => ['name' => 'Arial', 'bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(22);

        return $row + 1;
    }

    private function estimateLines(string $text, int $charsPerLine): int
    {
        $lines = 0;
        foreach (explode("\n", $text) as $part) {
            $lines += max(1, (int) ceil(mb_strlen($part) / max(1, $charsPerLine)));
        }

        return $lines;
    }
}
