<?php

namespace App\Services;

use App\Models\AuditChecklist;
use App\Models\ChecklistTemplate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AuditChecklistExcelExportService
{
    public const SHEET_TITLE = 'FORM CEKLIS AUDIT';

    private const NAVY = '1F4E78';
    private const NAVY_DEEP = '1F3864';
    private const BLUE_HEADER = '2F5597';
    private const NAVY_TEXT = '1E3A5F';
    private const SECTION_BG = 'D9E2F3';
    private const SECTION_ALT = 'EBF1F8';
    private const SUBTLE_BG = 'F8FAFC';
    private const SUMMARY_BG = 'F1F5F9';
    private const TAB_GOLD = 'FFC000';
    private const BORDER_STRONG = '94A3B8';
    private const BORDER_GRID = 'CBD5E1';
    private const TEXT_DARK = '1E293B';
    private const TEXT_MUTED = '475569';
    private const OK_TEXT = '15803D';
    private const ERR_TEXT = 'B91C1C';
    private const ERR_BG = 'FEF2F2';

    /**
     * Export complete 5-sheet workbook aligned with the official Excel template:
     * 10. ✓ FINANCE | 10. ✓ RETAIL | 10. ✓ DISTRIBUSI | 10. ✓ KOSPIN | 10. ✓ LIFE STYLE
     */
    public function exportFullWorkbook(?string $period = null, ?string $businessEntity = null): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9.5);

        $periodLabel = 'SEMUA PERIODE';
        if ($period && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $periodLabel = Str::upper(Carbon::createFromFormat('Y-m', $period)->locale('id')->translatedFormat('F Y'));
        }

        $templates = ChecklistTemplate::with(['sections.items'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('slug');

        $query = AuditChecklist::with('template')
            ->orderBy('check_date')
            ->orderBy('id');

        if ($period && preg_match('/^\d{4}-\d{2}$/', $period)) {
            [$year, $month] = explode('-', $period);
            $query->whereYear('check_date', (int) $year)
                ->whereMonth('check_date', (int) $month);
        }

        if ($businessEntity) {
            $matchedEntity = \App\Models\BusinessEntity::resolveForStore($businessEntity)->first();
            $query->where(function ($q) use ($businessEntity, $matchedEntity) {
                $q->where('business_entity', 'like', '%' . $businessEntity . '%');
                if ($matchedEntity) {
                    $q->orWhere('business_entity_id', $matchedEntity->id)
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->name . '%')
                        ->orWhere('business_entity', 'like', '%' . $matchedEntity->letterheadName() . '%');
                }
            });
        }

        $allChecklists = $query->get();
        $bySlug = $allChecklists->groupBy(fn (AuditChecklist $c) => $c->template?->slug ?? '');

        // Sheet 1: 10. ✓ FINANCE
        $financeSheet = $spreadsheet->getActiveSheet();
        $this->buildFinanceDivisionSheet(
            $financeSheet,
            $templates->get('audit-finance'),
            $bySlug->get('audit-finance', collect()),
            $periodLabel
        );

        // Sheet 2: 10. ✓ RETAIL
        $retailSheet = $spreadsheet->createSheet();
        $this->buildRetailDivisionSheet(
            $retailSheet,
            $templates->get('audit-retail-toko-hp'),
            $bySlug->get('audit-retail-toko-hp', collect()),
            $templates->get('audit-retail-auto-ev'),
            $bySlug->get('audit-retail-auto-ev', collect()),
            $periodLabel
        );

        // Sheet 3: 10. ✓ DISTRIBUSI
        $distribusiSheet = $spreadsheet->createSheet();
        $this->buildDistribusiDivisionSheet(
            $distribusiSheet,
            $templates->get('audit-distribusi-gudang'),
            $bySlug->get('audit-distribusi-gudang', collect()),
            $periodLabel
        );

        // Sheet 4: 10. ✓ KOSPIN
        $kospinSheet = $spreadsheet->createSheet();
        $this->buildKospinDivisionSheet(
            $kospinSheet,
            $templates->get('audit-kospin-kspps'),
            $bySlug->get('audit-kospin-kspps', collect()),
            $templates->get('audit-kospin-kospin'),
            $bySlug->get('audit-kospin-kospin', collect()),
            $periodLabel
        );

        // Sheet 5: 10. ✓ LIFE STYLE
        $lifeStyleSlugs = [
            'audit-lifestyle-fnb',
            'audit-lifestyle-padel',
            'audit-lifestyle-playground',
            'audit-lifestyle-billiard',
            'audit-lifestyle-back-office',
        ];
        $lifeStyleChecklists = collect();
        $lifeStyleTemplates = collect();
        foreach ($lifeStyleSlugs as $slug) {
            if ($t = $templates->get($slug)) {
                $lifeStyleTemplates->put($slug, $t);
            }
            $lifeStyleChecklists = $lifeStyleChecklists->merge($bySlug->get($slug, collect()));
        }
        $lifeStyleSheet = $spreadsheet->createSheet();
        $this->buildLifeStyleDivisionSheet(
            $lifeStyleSheet,
            $lifeStyleTemplates,
            $lifeStyleChecklists->sortBy('check_date')->values(),
            $periodLabel
        );

        $spreadsheet->setActiveSheetIndex(0);

        $safePeriod = $period ? Str::upper(Str::slug($period, '_')) : 'SEMUA_PERIODE';
        $suffix = $businessEntity ? '_' . Str::upper(Str::slug($businessEntity, '_')) : '';
        $filename = "REKAP_CEKLIS_AUDIT_LENGKAP{$suffix}_{$safePeriod}.xlsx";

        return $this->downloadSpreadsheet($spreadsheet, $filename);
    }

    public function export(AuditChecklist $checklist): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9.5);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_TITLE);
        $sheet->setShowGridLines(true);

        $this->configureSinglePage($sheet);

        $row = 1;

        // Clean Corporate Title Banner (White/Light with Navy accent underline)
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'FORM CEKLIS AUDIT — ' . Str::upper($checklist->template_name));
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::NAVY]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(26);
        $row++;

        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'No. Ceklis: ' . $checklist->checklist_number . '  |  Status: ' . $checklist->statusLabel() . '  |  Dicetak: ' . Carbon::now()->locale('id')->translatedFormat('d F Y H:i'));
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::NAVY]],
            ],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(19);
        $row += 2;

        // Metadata Grid
        $targetLabel = $checklist->target_type === AuditChecklist::TARGET_BUSINESS_ENTITY
            ? 'Badan Usaha'
            : 'Unit / Toko / Gudang';
        $targetVal = trim($checklist->store_name . ($checklist->store_code ? " ({$checklist->store_code})" : ''));

        $metaRows = [
            [$targetLabel, $targetVal, 'Tanggal Pemeriksaan', $checklist->check_date ? $checklist->check_date->format('d/m/Y') : '-'],
            ['Badan Usaha', $checklist->business_entity ?: '-', 'Auditor', $checklist->auditor_name ?: '-'],
            ['Template Ceklis', $checklist->template_name . ($checklist->audit_mode ? " ({$checklist->audit_mode})" : ''), 'PIC Unit / Auditee', $checklist->auditee_pic ?: '-'],
        ];

        foreach ($metaRows as $mr) {
            $sheet->setCellValue("A{$row}", $mr[0]);
            $sheet->setCellValue("B{$row}", $mr[1]);
            $sheet->setCellValue("C{$row}", $mr[2]);
            $sheet->setCellValue("D{$row}", $mr[3]);

            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            foreach (['A', 'C'] as $lblCol) {
                $sheet->getStyle("{$lblCol}{$row}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                ]);
            }
            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;
        }

        $row++;

        // Summary Strip
        $scoreDisplay = number_format((float) $checklist->compliance_score, 1, ',', '.') . '%';
        $sheet->mergeCells("A{$row}:D{$row}");
        $sheet->setCellValue(
            "A{$row}",
            "RINGKASAN HASIL  |  Skor Kepatuhan: {$scoreDisplay}  |  Sesuai (✓): {$checklist->verified_count}  |  Tidak Sesuai (✗): {$checklist->not_verified_count}  |  N/A: {$checklist->na_count}  |  Terisi: {$checklist->answered_items}/{$checklist->total_items}"
        );
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]],
            ],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(23);
        $row += 2;

        // Table Header
        $headerRow = $row;
        $sheet->setCellValue("A{$headerRow}", 'NO');
        $sheet->setCellValue("B{$headerRow}", 'ASPEK / KRITERIA PEMERIKSAAN');
        $sheet->setCellValue("C{$headerRow}", 'STATUS');
        $sheet->setCellValue("D{$headerRow}", 'CATATAN');

        $sheet->getStyle("A{$headerRow}:D{$headerRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]],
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
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                ],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            foreach (($section['items'] ?? []) as $item) {
                $answer = $item['answer'] ?? null;
                $label = (string) ($item['label'] ?? '-');
                $note = filled($item['note'] ?? null) ? (string) $item['note'] : '-';

                $statusText = match ($answer) {
                    AuditChecklist::ANSWER_VERIFIED     => '✓ Sesuai',
                    AuditChecklist::ANSWER_NOT_VERIFIED => '✗ Tidak Sesuai',
                    AuditChecklist::ANSWER_NA           => 'N/A',
                    default                             => '-',
                };

                $sheet->setCellValue("A{$row}", $itemNo);
                $sheet->setCellValue("B{$row}", $label);
                $sheet->setCellValue("C{$row}", $statusText);
                $sheet->setCellValue("D{$row}", $note);

                $rowStyle = [
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]],
                    ],
                ];
                $sheet->getStyle("A{$row}:D{$row}")->applyFromArray($rowStyle);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                if ($answer === AuditChecklist::ANSWER_VERIFIED) {
                    $sheet->getStyle("C{$row}")->getFont()->getColor()->setARGB('FF' . self::OK_TEXT);
                } elseif ($answer === AuditChecklist::ANSWER_NOT_VERIFIED) {
                    $sheet->getStyle("C{$row}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::ERR_TEXT]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ERR_BG]],
                    ]);
                } elseif ($answer === AuditChecklist::ANSWER_NA) {
                    $sheet->getStyle("C{$row}")->getFont()->getColor()->setARGB('FF' . self::TEXT_MUTED);
                }

                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$label => 50, $note => 34]));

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
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;

            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", $checklist->general_notes);
            $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
                'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(max(36, $this->estimateRowHeight([$checklist->general_notes => 100])));
            $row++;
        }

        // Signature Block
        $row += 2;
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->mergeCells("C{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", 'Diperiksa Oleh (Auditor)');
        $sheet->setCellValue("C{$row}", 'Diketahui Oleh (PIC Unit / Auditee)');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row += 4;

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->mergeCells("C{$row}:D{$row}");
        $sheet->setCellValue("A{$row}", '( ' . ($checklist->auditor_name ?: '........................') . ' )');
        $sheet->setCellValue("C{$row}", '( ' . ($checklist->auditee_pic ?: '........................') . ' )');
        $sheet->getStyle("A{$row}:D{$row}")->applyFromArray([
            'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $sheet->freezePane('A' . ($headerRow + 1));

        $safeStore = Str::upper(Str::slug($checklist->store_code ?: $checklist->store_name, '_'));
        $safeDate = $checklist->check_date ? $checklist->check_date->format('Y-m-d') : date('Y-m-d');
        $filename = "FORM_CEKLIS_{$safeStore}_{$safeDate}.xlsx";

        return $this->downloadSpreadsheet($spreadsheet, $filename);
    }

    /**
     * Export 3 balanced corporate sheets across multiple checklists of one template:
     * 1) REKAP HASIL (Executive Summary + % Compliance per unit)
     * 2) MATRIKS CEKLIS (Side-by-side comparison per question + per-section % Compliance)
     * 3) TEMUAN (X) (Action list of all failed items & notes)
     *
     * @param  Collection<int, AuditChecklist>  $checklists
     */
    public function exportMatrix(
        ChecklistTemplate $template,
        Collection $checklists,
        ?string $period = null
    ): BinaryFileResponse {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(9.5);

        $periodLabel = 'Semua Periode';
        if ($period && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $periodLabel = Carbon::createFromFormat('Y-m', $period)->locale('id')->translatedFormat('F Y');
        }

        // Canonical sections & lookup maps across all checklists
        $responseMaps = [];
        $canonicalSections = [];

        $template->loadMissing(['sections.items']);
        foreach ($template->sections as $sIdx => $sec) {
            $secTitle = trim((string) $sec->title);
            $secKey = mb_strtolower($secTitle);
            $canonicalSections[$secKey] = [
                'letter' => chr(65 + ($sIdx % 26)),
                'title'  => $secTitle,
                'items'  => [],
            ];
            foreach ($sec->items as $it) {
                $canonicalSections[$secKey]['items'][] = [
                    'id'    => (int) $it->id,
                    'label' => trim((string) $it->label),
                ];
            }
        }

        foreach ($checklists as $chkIdx => $chk) {
            $byId = [];
            $byLabel = [];
            foreach ((is_array($chk->responses) ? $chk->responses : []) as $sec) {
                $secTitle = trim((string) ($sec['title'] ?? ''));
                $secKey = mb_strtolower($secTitle);
                if (!isset($canonicalSections[$secKey])) {
                    $canonicalSections[$secKey] = [
                        'letter' => chr(65 + (count($canonicalSections) % 26)),
                        'title'  => $secTitle,
                        'items'  => [],
                    ];
                }
                foreach (($sec['items'] ?? []) as $item) {
                    $itemId = isset($item['id']) ? (int) $item['id'] : null;
                    $label = trim((string) ($item['label'] ?? ''));
                    $normLabel = mb_strtolower($label);
                    if ($itemId) {
                        $byId[$itemId] = $item;
                    }
                    if ($normLabel !== '') {
                        $byLabel[$secKey . '||' . $normLabel] = $item;
                    }
                    $existsInCanonical = collect($canonicalSections[$secKey]['items'])
                        ->contains(fn ($c) => ($itemId && $c['id'] === $itemId) || mb_strtolower($c['label']) === $normLabel);
                    if (!$existsInCanonical && $label !== '') {
                        $canonicalSections[$secKey]['items'][] = [
                            'id'    => $itemId,
                            'label' => $label,
                        ];
                    }
                }
            }
            $responseMaps[$chkIdx] = ['byId' => $byId, 'byLabel' => $byLabel];
        }

        // Create sheets in clean executive order: REKAP HASIL -> MATRIKS CEKLIS -> TEMUAN (X)
        $recapSheet = $spreadsheet->getActiveSheet();
        $recapSheet->setTitle('REKAP HASIL');
        $recapSheet->setShowGridLines(true);

        $matrixSheet = $spreadsheet->createSheet();
        $matrixSheet->setTitle('MATRIKS CEKLIS');
        $matrixSheet->setShowGridLines(true);

        $failedSheet = $spreadsheet->createSheet();
        $failedSheet->setTitle('TEMUAN (X)');
        $failedSheet->setShowGridLines(true);

        // ======================================================
        // SHEET 2: MATRIKS CEKLIS (built first to obtain exact item row bounds)
        // ======================================================
        $unitCount = $checklists->count();
        $firstUnitColIdx = 3;
        $lastUnitColIdx = $firstUnitColIdx + $unitCount - 1;
        $noteColIdx = $lastUnitColIdx + 1;
        $lastCol = Coordinate::stringFromColumnIndex($noteColIdx);

        $mRow = 1;
        $matrixSheet->mergeCells("A{$mRow}:{$lastCol}{$mRow}");
        $matrixSheet->setCellValue("A{$mRow}", 'MATRIKS CEKLIS AUDIT — ' . Str::upper($template->name));
        $matrixSheet->getStyle("A{$mRow}:{$lastCol}{$mRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 12.5, 'color' => ['argb' => 'FF' . self::NAVY]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $matrixSheet->getRowDimension($mRow)->setRowHeight(25);
        $mRow++;

        $matrixSheet->mergeCells("A{$mRow}:{$lastCol}{$mRow}");
        $matrixSheet->setCellValue(
            "A{$mRow}",
            "Periode: {$periodLabel}   |   ✓ = Sesuai   |   ✗ = Tidak Sesuai   |   N/A = Tidak Diperiksa (tidak masuk pembagi % Compliance)   |   Rumus: ✓ ÷ (✓ + ✗)"
        );
        $matrixSheet->getStyle("A{$mRow}:{$lastCol}{$mRow}")->applyFromArray([
            'font'      => ['size' => 8.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::NAVY]],
            ],
        ]);
        $matrixSheet->getRowDimension($mRow)->setRowHeight(19);
        $mRow += 2;

        // Matrix Header Row (Row 4)
        $mHeaderRow = $mRow;
        $matrixSheet->setCellValue("A{$mHeaderRow}", 'No');
        $matrixSheet->setCellValue("B{$mHeaderRow}", 'Item Pemeriksaan');
        foreach ($checklists as $idx => $chk) {
            $col = Coordinate::stringFromColumnIndex($firstUnitColIdx + $idx);
            $unitHeader = $chk->store_code ?: $chk->store_name;
            $matrixSheet->setCellValue("{$col}{$mHeaderRow}", $unitHeader);
        }
        $matrixSheet->setCellValue("{$lastCol}{$mHeaderRow}", 'Catatan Temuan / Keterangan');
        $matrixSheet->getStyle("A{$mHeaderRow}:{$lastCol}{$mHeaderRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $matrixSheet->getRowDimension($mHeaderRow)->setRowHeight(25);
        $mRow++;

        // Date Subheader Row (Row 5)
        $dateRow = $mRow;
        $matrixSheet->setCellValue("B{$dateRow}", 'Tanggal Audit');
        foreach ($checklists as $idx => $chk) {
            $col = Coordinate::stringFromColumnIndex($firstUnitColIdx + $idx);
            $matrixSheet->setCellValue("{$col}{$dateRow}", $chk->check_date ? $chk->check_date->format('d/m/Y') : '-');
        }
        $matrixSheet->getStyle("A{$dateRow}:{$lastCol}{$dateRow}")->applyFromArray([
            'font'      => ['size' => 8.5, 'bold' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
        ]);
        $matrixSheet->getStyle("B{$dateRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $matrixSheet->getRowDimension($dateRow)->setRowHeight(19);
        $mRow++;

        $itemStartRow = $mRow;
        $failedEntries = [];

        foreach ($canonicalSections as $secKey => $sec) {
            if (empty($sec['items'])) {
                continue;
            }

            $matrixSheet->mergeCells("A{$mRow}:{$lastCol}{$mRow}");
            $matrixSheet->setCellValue("A{$mRow}", $sec['letter'] . '. ' . $sec['title']);
            $matrixSheet->getStyle("A{$mRow}:{$lastCol}{$mRow}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $matrixSheet->getRowDimension($mRow)->setRowHeight(21);
            $mRow++;

            $secStartRow = $mRow;
            $secItemNo = 1;
            foreach ($sec['items'] as $cItem) {
                $normLabel = mb_strtolower($cItem['label']);
                $matrixSheet->setCellValue("A{$mRow}", $secItemNo);
                $matrixSheet->setCellValue("B{$mRow}", $cItem['label']);

                $rowNotes = [];
                foreach ($checklists as $chkIdx => $chk) {
                    $col = Coordinate::stringFromColumnIndex($firstUnitColIdx + $chkIdx);
                    $found = ($cItem['id'] && isset($responseMaps[$chkIdx]['byId'][$cItem['id']]))
                        ? $responseMaps[$chkIdx]['byId'][$cItem['id']]
                        : ($responseMaps[$chkIdx]['byLabel'][$secKey . '||' . $normLabel] ?? null);

                    $ans = $found['answer'] ?? null;
                    $symbol = match ($ans) {
                        AuditChecklist::ANSWER_VERIFIED     => '✓',
                        AuditChecklist::ANSWER_NOT_VERIFIED => '✗',
                        AuditChecklist::ANSWER_NA           => 'N/A',
                        default                             => '',
                    };
                    $matrixSheet->setCellValue("{$col}{$mRow}", $symbol);

                    if ($ans === AuditChecklist::ANSWER_VERIFIED) {
                        $matrixSheet->getStyle("{$col}{$mRow}")->getFont()->getColor()->setARGB('FF' . self::OK_TEXT);
                    } elseif ($ans === AuditChecklist::ANSWER_NOT_VERIFIED) {
                        $matrixSheet->getStyle("{$col}{$mRow}")->applyFromArray([
                            'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::ERR_TEXT]],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ERR_BG]],
                        ]);
                        $failedEntries[] = [
                            'unit'    => trim($chk->store_name . ($chk->store_code ? " ({$chk->store_code})" : '')),
                            'date'    => $chk->check_date ? $chk->check_date->format('d/m/Y') : '-',
                            'auditor' => $chk->auditor_name,
                            'section' => $sec['letter'] . '. ' . $sec['title'],
                            'label'   => $cItem['label'],
                            'note'    => trim((string) ($found['note'] ?? '')),
                        ];
                    } elseif ($ans === AuditChecklist::ANSWER_NA) {
                        $matrixSheet->getStyle("{$col}{$mRow}")->getFont()->getColor()->setARGB('FF' . self::TEXT_MUTED);
                    }

                    $noteText = trim((string) ($found['note'] ?? ''));
                    if ($noteText !== '') {
                        $unitTag = $chk->store_code ?: $chk->store_name;
                        $rowNotes[] = "[{$unitTag}] {$noteText}";
                    }
                }

                $combinedNotes = implode("\n", $rowNotes);
                $matrixSheet->setCellValue("{$lastCol}{$mRow}", $combinedNotes);

                $matrixSheet->getStyle("A{$mRow}:{$lastCol}{$mRow}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $matrixSheet->getStyle("A{$mRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $firstUnitColLetter = Coordinate::stringFromColumnIndex($firstUnitColIdx);
                $lastUnitColLetter = Coordinate::stringFromColumnIndex($lastUnitColIdx);
                $matrixSheet->getStyle("{$firstUnitColLetter}{$mRow}:{$lastUnitColLetter}{$mRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $matrixSheet->getRowDimension($mRow)->setRowHeight($this->estimateRowHeight([$cItem['label'] => 48, $combinedNotes => 44]));

                $secItemNo++;
                $mRow++;
            }

            // Section Sub-compliance row
            $secEndRow = $mRow - 1;
            $matrixSheet->setCellValue("B{$mRow}", '% Compliance ' . $sec['letter'] . '. ' . $sec['title']);
            foreach ($checklists as $chkIdx => $chk) {
                $col = Coordinate::stringFromColumnIndex($firstUnitColIdx + $chkIdx);
                $matrixSheet->setCellValue(
                    "{$col}{$mRow}",
                    "=IFERROR(COUNTIF({$col}{$secStartRow}:{$col}{$secEndRow},\"✓\")/(COUNTIF({$col}{$secStartRow}:{$col}{$secEndRow},\"✓\")+COUNTIF({$col}{$secStartRow}:{$col}{$secEndRow},\"✗\")),\"\")"
                );
                $matrixSheet->getStyle("{$col}{$mRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            }
            $matrixSheet->getStyle("A{$mRow}:{$lastCol}{$mRow}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $matrixSheet->getStyle("B{$mRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $matrixSheet->getRowDimension($mRow)->setRowHeight(20);
            $mRow++;
        }

        $itemEndRow = max($itemStartRow, $mRow - 1);

        $matrixSheet->getColumnDimension('A')->setWidth(6);
        $matrixSheet->getColumnDimension('B')->setWidth(50);
        for ($c = $firstUnitColIdx; $c <= $lastUnitColIdx; $c++) {
            $matrixSheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(14);
        }
        $matrixSheet->getColumnDimension($lastCol)->setWidth(46);
        $matrixSheet->freezePane('C' . ($dateRow + 1));

        $mSetup = $matrixSheet->getPageSetup();
        $mSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $mSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $mSetup->setFitToWidth(1);
        $mSetup->setFitToHeight(0);

        // ======================================================
        // SHEET 1: REKAP HASIL (Executive Summary referencing MATRIKS CEKLIS)
        // ======================================================
        $rRow = 1;
        $recapSheet->mergeCells("A{$rRow}:K{$rRow}");
        $recapSheet->setCellValue("A{$rRow}", 'REKAP HASIL CEKLIS AUDIT — ' . Str::upper($template->name));
        $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF' . self::NAVY]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $recapSheet->getRowDimension($rRow)->setRowHeight(26);
        $rRow++;

        $recapSheet->mergeCells("A{$rRow}:K{$rRow}");
        $recapSheet->setCellValue(
            "A{$rRow}",
            "Periode: {$periodLabel}   |   Jumlah Unit/Badan Usaha: {$unitCount}   |   Rumus % Compliance: Sesuai (✓) ÷ (Sesuai (✓) + Tidak Sesuai (✗))"
        );
        $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
            'font'      => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::NAVY]],
            ],
        ]);
        $recapSheet->getRowDimension($rRow)->setRowHeight(19);
        $rRow += 2;

        $recapHeaders = [
            'A' => 'No',
            'B' => 'Unit / Badan Usaha',
            'C' => 'Badan Usaha',
            'D' => 'Tipe Audit',
            'E' => 'Tgl Audit',
            'F' => 'Auditor',
            'G' => 'Diperiksa (✓+✗)',
            'H' => 'Sesuai (✓)',
            'I' => 'Tidak Sesuai (✗)',
            'J' => 'N/A',
            'K' => '% Compliance',
        ];
        foreach ($recapHeaders as $col => $title) {
            $recapSheet->setCellValue("{$col}{$rRow}", $title);
        }
        $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $recapSheet->getRowDimension($rRow)->setRowHeight(24);
        $rRow++;

        $recapStartRow = $rRow;
        foreach ($checklists as $idx => $chk) {
            $unitCol = Coordinate::stringFromColumnIndex($firstUnitColIdx + $idx);
            $recapSheet->setCellValue("A{$rRow}", $idx + 1);
            $recapSheet->setCellValue("B{$rRow}", trim($chk->store_name . ($chk->store_code ? " ({$chk->store_code})" : '')));
            $recapSheet->setCellValue("C{$rRow}", $chk->business_entity ?: '-');
            $recapSheet->setCellValue("D{$rRow}", $chk->audit_mode ?: '-');
            $recapSheet->setCellValue("E{$rRow}", $chk->check_date ? $chk->check_date->format('d/m/Y') : '-');
            $recapSheet->setCellValue("F{$rRow}", $chk->auditor_name);
            $recapSheet->setCellValue("G{$rRow}", "=H{$rRow}+I{$rRow}");
            $recapSheet->setCellValue("H{$rRow}", "=COUNTIF('MATRIKS CEKLIS'!{$unitCol}{$itemStartRow}:{$unitCol}{$itemEndRow},\"✓\")");
            $recapSheet->setCellValue("I{$rRow}", "=COUNTIF('MATRIKS CEKLIS'!{$unitCol}{$itemStartRow}:{$unitCol}{$itemEndRow},\"✗\")");
            $recapSheet->setCellValue("J{$rRow}", "=COUNTIF('MATRIKS CEKLIS'!{$unitCol}{$itemStartRow}:{$unitCol}{$itemEndRow},\"N/A\")");
            $recapSheet->setCellValue("K{$rRow}", "=IFERROR(H{$rRow}/G{$rRow},0)");
            $recapSheet->getStyle("K{$rRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);

            $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
                'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            foreach (['A', 'D', 'E', 'G', 'H', 'I', 'J', 'K'] as $c) {
                $recapSheet->getStyle("{$c}{$rRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $recapSheet->getStyle("K{$rRow}")->getFont()->setBold(true)->getColor()->setARGB('FF' . self::NAVY_TEXT);
            $recapSheet->getRowDimension($rRow)->setRowHeight(21);
            $rRow++;
        }
        $recapEndRow = max($recapStartRow, $rRow - 1);

        // Average Row
        $recapSheet->mergeCells("A{$rRow}:F{$rRow}");
        $recapSheet->setCellValue("A{$rRow}", 'RATA-RATA PENCAPAIAN CEKLIS AUDIT (%)');
        $recapSheet->setCellValue("K{$rRow}", "=AVERAGE(K{$recapStartRow}:K{$recapEndRow})");
        $recapSheet->getStyle("K{$rRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);
        $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
        ]);
        $recapSheet->getStyle("A{$rRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $recapSheet->getRowDimension($rRow)->setRowHeight(21);
        $rRow++;

        // Total Row
        $recapSheet->mergeCells("A{$rRow}:F{$rRow}");
        $recapSheet->setCellValue("A{$rRow}", 'TOTAL SELURUH UNIT / BADAN USAHA');
        $recapSheet->setCellValue("G{$rRow}", "=SUM(G{$recapStartRow}:G{$recapEndRow})");
        $recapSheet->setCellValue("H{$rRow}", "=SUM(H{$recapStartRow}:H{$recapEndRow})");
        $recapSheet->setCellValue("I{$rRow}", "=SUM(I{$recapStartRow}:I{$recapEndRow})");
        $recapSheet->setCellValue("J{$rRow}", "=SUM(J{$recapStartRow}:J{$recapEndRow})");
        $recapSheet->setCellValue("K{$rRow}", "=IFERROR(H{$rRow}/G{$rRow},0)");
        $recapSheet->getStyle("K{$rRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_00);
        $recapSheet->getStyle("A{$rRow}:K{$rRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
        ]);
        $recapSheet->getStyle("A{$rRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $recapSheet->getRowDimension($rRow)->setRowHeight(22);

        $recapWidths = ['A' => 6, 'B' => 30, 'C' => 26, 'D' => 18, 'E' => 13, 'F' => 18, 'G' => 15, 'H' => 12, 'I' => 15, 'J' => 10, 'K' => 15];
        foreach ($recapWidths as $col => $w) {
            $recapSheet->getColumnDimension($col)->setWidth($w);
        }
        $recapSheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $recapSheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $recapSheet->getPageSetup()->setFitToWidth(1);
        $recapSheet->getPageSetup()->setFitToHeight(0);

        // ======================================================
        // SHEET 3: TEMUAN (X)
        // ======================================================
        $fRow = 1;
        $failedSheet->mergeCells("A{$fRow}:G{$fRow}");
        $failedSheet->setCellValue("A{$fRow}", 'REKAP ITEM TIDAK SESUAI (✗) — ' . Str::upper($template->name));
        $failedSheet->getStyle("A{$fRow}:G{$fRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 12.5, 'color' => ['argb' => 'FF' . self::NAVY]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $failedSheet->getRowDimension($fRow)->setRowHeight(25);
        $fRow++;

        $failedSheet->mergeCells("A{$fRow}:G{$fRow}");
        $failedSheet->setCellValue("A{$fRow}", "Periode: {$periodLabel}   |   Total Item Tidak Sesuai: " . count($failedEntries));
        $failedSheet->getStyle("A{$fRow}:G{$fRow}")->applyFromArray([
            'font'      => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF' . self::NAVY]],
            ],
        ]);
        $failedSheet->getRowDimension($fRow)->setRowHeight(19);
        $fRow += 2;

        $fHeaders = ['A' => 'No', 'B' => 'Unit / Badan Usaha', 'C' => 'Tgl Audit', 'D' => 'Auditor', 'E' => 'Bagian', 'F' => 'Item Tidak Sesuai (✗)', 'G' => 'Catatan'];
        foreach ($fHeaders as $col => $title) {
            $failedSheet->setCellValue("{$col}{$fRow}", $title);
        }
        $failedSheet->getStyle("A{$fRow}:G{$fRow}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::NAVY]]],
        ]);
        $failedSheet->getRowDimension($fRow)->setRowHeight(24);
        $fRow++;

        if (empty($failedEntries)) {
            $failedSheet->mergeCells("A{$fRow}:G{$fRow}");
            $failedSheet->setCellValue("A{$fRow}", 'Tidak ada item Tidak Sesuai (✗) pada periode ini.');
            $failedSheet->getStyle("A{$fRow}:G{$fRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $failedSheet->getRowDimension($fRow)->setRowHeight(22);
        } else {
            foreach ($failedEntries as $fIdx => $fe) {
                $noteOut = $fe['note'] !== '' ? $fe['note'] : '-';
                $failedSheet->setCellValue("A{$fRow}", $fIdx + 1);
                $failedSheet->setCellValue("B{$fRow}", $fe['unit']);
                $failedSheet->setCellValue("C{$fRow}", $fe['date']);
                $failedSheet->setCellValue("D{$fRow}", $fe['auditor']);
                $failedSheet->setCellValue("E{$fRow}", $fe['section']);
                $failedSheet->setCellValue("F{$fRow}", $fe['label']);
                $failedSheet->setCellValue("G{$fRow}", $noteOut);

                $failedSheet->getStyle("A{$fRow}:G{$fRow}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $failedSheet->getStyle("A{$fRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $failedSheet->getStyle("C{$fRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $failedSheet->getRowDimension($fRow)->setRowHeight($this->estimateRowHeight([$fe['label'] => 42, $noteOut => 38, $fe['unit'] => 24]));
                $fRow++;
            }
        }

        $failedWidths = ['A' => 6, 'B' => 28, 'C' => 12, 'D' => 18, 'E' => 24, 'F' => 44, 'G' => 40];
        foreach ($failedWidths as $col => $w) {
            $failedSheet->getColumnDimension($col)->setWidth($w);
        }
        $failedSheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $failedSheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $failedSheet->getPageSetup()->setFitToWidth(1);
        $failedSheet->getPageSetup()->setFitToHeight(0);

        $spreadsheet->setActiveSheetIndex(0);

        $safeTpl = Str::upper(Str::slug($template->name, '_'));
        $safePeriod = $period ? Str::upper(Str::slug($period, '_')) : 'SEMUA_PERIODE';
        $filename = "REKAP_CEKLIS_{$safeTpl}_{$safePeriod}.xlsx";

        return $this->downloadSpreadsheet($spreadsheet, $filename);
    }

    /**
     * Sheet 1: 10. ✓ FINANCE
     * Matches ceklist.xlsx FINANCE sheet with unit columns, Overall Status, Catatan,
     * per-section 5-row compliance summary formulas, RINGKASAN COMPLIANCE, and Divisi table.
     */
    private function buildFinanceDivisionSheet(
        Worksheet $sheet,
        ?ChecklistTemplate $template,
        Collection $checklists,
        string $periodLabel
    ): void {
        $sheet->setTitle('10. ✓ FINANCE');
        $sheet->getTabColor()->setRGB(self::TAB_GOLD);
        $sheet->setShowGridLines(true);

        $data = $this->buildCanonicalMatrixData($template, $checklists);
        $sections = $data['sections'];
        $responseMaps = $data['responseMaps'];

        // Always keep at least 1 unit column so empty period renders clean template structure
        $unitColumns = $checklists->isNotEmpty()
            ? $checklists->map(fn (AuditChecklist $c) => $this->unitShortHeader($c))->values()->all()
            : ['Belum Ada Data'];
        $unitCount = count($unitColumns);

        $firstUnitColIdx = 3; // C
        $lastUnitColIdx = $firstUnitColIdx + $unitCount - 1;
        $statusColIdx = $lastUnitColIdx + 1;
        $noteColIdx = $statusColIdx + 1;
        $statusCol = Coordinate::stringFromColumnIndex($statusColIdx);
        $noteCol = Coordinate::stringFromColumnIndex($noteColIdx);
        $lastCol = $noteCol;

        // Row 1: Title
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->setCellValue('A1', "CHECKLIST AUDIT — FINANCE  PERIODE  {$periodLabel}");
        $this->applyHeaderStyle($sheet, "A1:{$lastCol}1", self::NAVY, 12, true);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // Row 2: Column Headers
        $sheet->setCellValue('A2', 'No');
        $sheet->setCellValue('B2', 'Item Pemeriksaan');
        foreach ($unitColumns as $i => $lbl) {
            $colL = Coordinate::stringFromColumnIndex($firstUnitColIdx + $i);
            $sheet->setCellValue("{$colL}2", $lbl);
        }
        $sheet->setCellValue("{$statusCol}2", 'Status (✓/✗/N/A)');
        $sheet->setCellValue("{$noteCol}2", 'Catatan');
        $this->applyHeaderStyle($sheet, "A2:{$lastCol}2", self::NAVY, 10, true);
        $sheet->getRowDimension(2)->setRowHeight(24);

        $row = 3;
        $sectionSummaryRows = []; // ['title' => ..., 'totalRow' => r, 'okRow' => r, 'failRow' => r, 'naRow' => r, 'pctRow' => r]

        foreach ($sections as $secKey => $sec) {
            $secHeading = $sec['letter'] . '. ' . $sec['title'];
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", $secHeading);
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;

            $itemStartRow = $row;
            foreach ($sec['items'] as $itemIdx => $canonItem) {
                $sheet->setCellValue("A{$row}", $itemIdx + 1);
                $sheet->setCellValue("B{$row}", $canonItem['label']);

                $hasOk = false;
                $hasFail = false;
                $hasNa = false;
                $notes = [];

                if ($checklists->isEmpty()) {
                    $colL = Coordinate::stringFromColumnIndex($firstUnitColIdx);
                    $sheet->setCellValue("{$colL}{$row}", '');
                } else {
                    foreach ($checklists as $chkIdx => $chk) {
                        $colL = Coordinate::stringFromColumnIndex($firstUnitColIdx + $chkIdx);
                        $res = $this->resolveAnswerAndNote($responseMaps[$chkIdx], $canonItem, $secKey, 'N/A');
                        $sym = $res['symbol'];
                        $sheet->setCellValue("{$colL}{$row}", $sym);
                        $this->applySymbolStyle($sheet, "{$colL}{$row}", $sym);

                        if ($sym === '✓') {
                            $hasOk = true;
                        } elseif ($sym === '✗') {
                            $hasFail = true;
                        } elseif ($sym === 'N/A') {
                            $hasNa = true;
                        }

                        if ($res['note'] !== '') {
                            $notes[] = $this->unitShortHeader($chk) . ': ' . $res['note'];
                        }
                    }
                }

                $overallSym = $hasFail ? '✗' : ($hasOk ? '✓' : ($hasNa ? 'N/A' : ''));
                $noteStr = implode("\n", $notes);
                $sheet->setCellValue("{$statusCol}{$row}", $overallSym);
                $sheet->setCellValue("{$noteCol}{$row}", $noteStr);

                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                if ($overallSym !== '') {
                    $this->applySymbolStyle($sheet, "{$statusCol}{$row}", $overallSym);
                }

                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([
                    $canonItem['label'] => 42,
                    $noteStr            => 38,
                ]));
                $row++;
            }
            $itemEndRow = max($itemStartRow, $row - 1);

            // 5 Section Summary Rows (exact ceklist.xlsx FINANCE layout)
            $totalRow = $row++;
            $okRow = $row++;
            $failRow = $row++;
            $naRow = $row++;
            $pctRow = $row++;

            $sumRowsMeta = [
                [$totalRow, 'Total Item Diperiksa', false, null],
                [$okRow, 'Jumlah Sesuai (✓)', false, null],
                [$failRow, 'Jumlah Tidak Sesuai (✗)', false, null],
                [$naRow, 'Jumlah N/A Belum di Periksa', false, null],
                [$pctRow, '% Compliance ' . $sec['title'], true, NumberFormat::FORMAT_PERCENTAGE_0],
            ];

            foreach ($sumRowsMeta as [$rIdx, $lbl, $isPct, $numFmt]) {
                $sheet->mergeCells("A{$rIdx}:B{$rIdx}");
                $sheet->setCellValue("A{$rIdx}", $lbl);
                $sheet->getStyle("A{$rIdx}:{$lastCol}{$rIdx}")->applyFromArray([
                    'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . ($isPct ? self::NAVY_TEXT : self::TEXT_DARK)]],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . ($isPct ? self::SECTION_BG : self::SUMMARY_BG)]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getRowDimension($rIdx)->setRowHeight(19);
            }

            // Fill formula columns (each unit col + overall status col)
            $formulaCols = [];
            for ($ci = $firstUnitColIdx; $ci <= $statusColIdx; $ci++) {
                $formulaCols[] = Coordinate::stringFromColumnIndex($ci);
            }

            foreach ($formulaCols as $cL) {
                $range = "{$cL}{$itemStartRow}:{$cL}{$itemEndRow}";
                $sheet->setCellValue("{$cL}{$totalRow}", "=COUNTIF({$range},\"✓\")+COUNTIF({$range},\"✗\")+COUNTIF({$range},\"N/A\")");
                $sheet->setCellValue("{$cL}{$okRow}", "=COUNTIF({$range},\"✓\")");
                $sheet->setCellValue("{$cL}{$failRow}", "=COUNTIF({$range},\"✗\")");
                $sheet->setCellValue("{$cL}{$naRow}", "=COUNTIF({$range},\"N/A\")");
                $sheet->setCellValue("{$cL}{$pctRow}", "=IFERROR({$cL}{$okRow}/({$cL}{$okRow}+{$cL}{$failRow}),0)");

                foreach ([$totalRow, $okRow, $failRow, $naRow, $pctRow] as $rIdx) {
                    $sheet->getStyle("{$cL}{$rIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                $sheet->getStyle("{$cL}{$pctRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            }

            $sectionSummaryRows[] = [
                'heading'  => $secHeading,
                'totalRow' => $totalRow,
                'okRow'    => $okRow,
                'failRow'  => $failRow,
                'naRow'    => $naRow,
                'pctRow'   => $pctRow,
            ];
        }

        // Bottom RINGKASAN COMPLIANCE CHECKLIST
        $row++;
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", 'RINGKASAN COMPLIANCE CHECKLIST');
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::BLUE_HEADER, 10, true);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row++;

        $ringTotal = $row++;
        $ringOk = $row++;
        $ringFail = $row++;
        $ringNa = $row++;
        $ringPct = $row++;

        $ringMeta = [
            [$ringTotal, 'Total Item Diperiksa', false],
            [$ringOk, 'Jumlah Sesuai (✓)', false],
            [$ringFail, 'Jumlah Tidak Sesuai (✗)', false],
            [$ringNa, 'Jumlah N/A Belum di Periksa', false],
            [$ringPct, '% Compliance', true],
        ];
        foreach ($ringMeta as [$rIdx, $lbl, $isPct]) {
            $sheet->mergeCells("A{$rIdx}:B{$rIdx}");
            $sheet->setCellValue("A{$rIdx}", $lbl);
            $sheet->getStyle("A{$rIdx}:{$lastCol}{$rIdx}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . ($isPct ? self::NAVY_TEXT : self::TEXT_DARK)]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . ($isPct ? self::SECTION_BG : self::SUBTLE_BG)]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getRowDimension($rIdx)->setRowHeight(20);
        }

        $formulaCols = [];
        for ($ci = $firstUnitColIdx; $ci <= $statusColIdx; $ci++) {
            $formulaCols[] = Coordinate::stringFromColumnIndex($ci);
        }

        if ($sectionSummaryRows !== []) {
            foreach ($formulaCols as $cL) {
                $tParts = array_map(fn ($s) => "{$cL}{$s['totalRow']}", $sectionSummaryRows);
                $oParts = array_map(fn ($s) => "{$cL}{$s['okRow']}", $sectionSummaryRows);
                $fParts = array_map(fn ($s) => "{$cL}{$s['failRow']}", $sectionSummaryRows);
                $nParts = array_map(fn ($s) => "{$cL}{$s['naRow']}", $sectionSummaryRows);

                $sheet->setCellValue("{$cL}{$ringTotal}", '=' . implode('+', $tParts));
                $sheet->setCellValue("{$cL}{$ringOk}", '=' . implode('+', $oParts));
                $sheet->setCellValue("{$cL}{$ringFail}", '=' . implode('+', $fParts));
                $sheet->setCellValue("{$cL}{$ringNa}", '=' . implode('+', $nParts));
                $sheet->setCellValue("{$cL}{$ringPct}", "=IFERROR({$cL}{$ringOk}/({$cL}{$ringOk}+{$cL}{$ringFail}),0)");

                foreach ([$ringTotal, $ringOk, $ringFail, $ringNa, $ringPct] as $rIdx) {
                    $sheet->getStyle("{$cL}{$rIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                $sheet->getStyle("{$cL}{$ringPct}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            }
        }

        // Divisi table at very bottom (matching R96..R103 in ceklist.xlsx)
        $row += 2;
        $sheet->setCellValue("B{$row}", 'Divisi');
        $sheet->setCellValue("C{$row}", '% Compliance Audit');
        $sheet->setCellValue("{$statusCol}{$row}", '% Compliance Divisi');
        $this->applyHeaderStyle($sheet, "B{$row}:{$statusCol}{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $divStart = $row + 1;

        foreach ($sectionSummaryRows as $sMeta) {
            $row++;
            $sheet->setCellValue("B{$row}", $sMeta['heading']);
            $unitPctParts = [];
            for ($ci = $firstUnitColIdx; $ci <= $lastUnitColIdx; $ci++) {
                $uL = Coordinate::stringFromColumnIndex($ci);
                $unitPctParts[] = "IFERROR(({$uL}{$sMeta['okRow']}+{$uL}{$sMeta['failRow']})/{$uL}{$sMeta['totalRow']},0)";
            }
            $sheet->setCellValue("C{$row}", '=AVERAGE(' . implode(',', $unitPctParts) . ')');
            $sheet->setCellValue("{$statusCol}{$row}", "={$statusCol}{$sMeta['pctRow']}");

            $sheet->getStyle("B{$row}:{$statusCol}{$row}")->applyFromArray([
                'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getStyle("{$statusCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$statusCol}{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(19);
        }

        if ($sectionSummaryRows !== []) {
            $divEnd = $row;
            $row++;
            $sheet->setCellValue("B{$row}", 'RATA-RATA COMPLIANCE');
            $sheet->setCellValue("C{$row}", "=AVERAGE(C{$divStart}:C{$divEnd})");
            $sheet->setCellValue("{$statusCol}{$row}", "=AVERAGE({$statusCol}{$divStart}:{$statusCol}{$divEnd})");
            $sheet->getStyle("B{$row}:{$statusCol}{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getStyle("{$statusCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$statusCol}{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
        }

        $widths = ['A' => 6, 'B' => 46];
        for ($ci = $firstUnitColIdx; $ci <= $lastUnitColIdx; $ci++) {
            $widths[Coordinate::stringFromColumnIndex($ci)] = 14;
        }
        $widths[$statusCol] = 16;
        $widths[$noteCol] = 44;

        $this->finalizeSheetLayout($sheet, $widths, true, 'C3');
    }

    /**
     * Sheet 2: 10. ✓ RETAIL
     * Combines A. TOKO RETAIL HP + B. TOKO RETAIL AUTO EV + REKAP HASIL + REKAP ITEM TIDAK SESUAI (X).
     */
    private function buildRetailDivisionSheet(
        Worksheet $sheet,
        ?ChecklistTemplate $hpTemplate,
        Collection $hpChecklists,
        ?ChecklistTemplate $evTemplate,
        Collection $evChecklists,
        string $periodLabel
    ): void {
        $sheet->setTitle('10. ✓ RETAIL');
        $sheet->getTabColor()->setRGB(self::TAB_GOLD);
        $sheet->setShowGridLines(true);

        $maxCols = max(8, 2 + max(1, $hpChecklists->count(), $evChecklists->count()));
        $bannerLastCol = Coordinate::stringFromColumnIndex($maxCols);

        $sheet->mergeCells("A1:{$bannerLastCol}1");
        $sheet->setCellValue('A1', "REKAP CEKLIST AUDIT RETAIL (IC BIC) – {$periodLabel}");
        $this->applyHeaderStyle($sheet, "A1:{$bannerLastCol}1", self::NAVY_DEEP, 12, true);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->mergeCells("A2:{$bannerLastCol}2");
        $sheet->setCellValue('A2', '✓ = Sesuai (nilai 1)     ✗ = Tidak Sesuai (Temuan)     - = N/A / Tidak Ada Transaksi (tidak dihitung)');
        $sheet->getStyle("A2:{$bannerLastCol}2")->applyFromArray([
            'font'      => ['size' => 9, 'italic' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);

        $row = 4;

        // Block A: TOKO RETAIL HP
        $hpBlock = $this->writeMatrixBlock(
            $sheet,
            $row,
            'A. TOKO RETAIL HP',
            'SOP / Item Pemeriksaan',
            $hpTemplate,
            $hpChecklists,
            ['naSymbol' => '-', 'numberedSections' => true, 'showTypeRow' => false]
        );
        $row = $hpBlock['nextRow'] + 1;

        // Block B: TOKO RETAIL AUTO EV
        $evBlock = $this->writeMatrixBlock(
            $sheet,
            $row,
            'B. TOKO RETAIL AUTO EV',
            'SOP / Item Pemeriksaan',
            $evTemplate,
            $evChecklists,
            ['naSymbol' => '-', 'numberedSections' => true, 'showTypeRow' => false]
        );
        $row = $evBlock['nextRow'] + 1;

        // REKAP HASIL CEKLIST AUDIT
        $sheet->mergeCells("A{$row}:H{$row}");
        $sheet->setCellValue("A{$row}", 'REKAP HASIL CEKLIST AUDIT');
        $this->applyHeaderStyle($sheet, "A{$row}:H{$row}", self::BLUE_HEADER, 10.5, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row += 2;

        $recapHeaders = ['No', 'Toko', 'Tgl Audit', 'Total Item Diperiksa', 'Jumlah Sesuai (✓)', 'Jumlah Tidak Sesuai (✗)', 'Tidak Ada Transaksi (-)', '% Compliance'];
        foreach ($recapHeaders as $i => $h) {
            $colL = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colL}{$row}", $h);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:H{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $recapStart = $row + 1;
        $row++;

        $recapRows = [];
        foreach ($hpBlock['units'] as $u) {
            $recapRows[] = ['label' => $u['name'] . ' (Retail HP)', 'col' => $u['col'], 'dateRow' => $hpBlock['dateRow'], 'itemStart' => $hpBlock['itemStartRow'], 'itemEnd' => $hpBlock['itemEndRow']];
        }
        foreach ($evBlock['units'] as $u) {
            $recapRows[] = ['label' => $u['name'] . ' (Auto EV)', 'col' => $u['col'], 'dateRow' => $evBlock['dateRow'], 'itemStart' => $evBlock['itemStartRow'], 'itemEnd' => $evBlock['itemEndRow']];
        }

        if ($recapRows === []) {
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada checklist Retail HP / Auto EV pada periode ini.');
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        } else {
            foreach ($recapRows as $idx => $rr) {
                $range = "{$rr['col']}{$rr['itemStart']}:{$rr['col']}{$rr['itemEnd']}";
                $sheet->setCellValue("A{$row}", $idx + 1);
                $sheet->setCellValue("B{$row}", $rr['label']);
                $sheet->setCellValue("C{$row}", "={$rr['col']}{$rr['dateRow']}");
                $sheet->setCellValue("D{$row}", "=E{$row}+F{$row}");
                $sheet->setCellValue("E{$row}", "=COUNTIF({$range},\"✓\")");
                $sheet->setCellValue("F{$row}", "=COUNTIF({$range},\"✗\")");
                $sheet->setCellValue("G{$row}", "=COUNTIF({$range},\"-\")");
                $sheet->setCellValue("H{$row}", "=IFERROR(E{$row}/D{$row},0)");

                $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}:H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
                $sheet->getRowDimension($row)->setRowHeight(19);
                $row++;
            }
            $recapEnd = $row - 1;

            // Average & Total
            $sheet->mergeCells("A{$row}:C{$row}");
            $sheet->setCellValue("A{$row}", 'RATA-RATA PENCAPAIAN CEKLIST AUDIT (%)');
            $sheet->setCellValue("H{$row}", "=AVERAGE(H{$recapStart}:H{$recapEnd})");
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $sheet->mergeCells("A{$row}:C{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL SELURUH TOKO');
            $sheet->setCellValue("D{$row}", "=SUM(D{$recapStart}:D{$recapEnd})");
            $sheet->setCellValue("E{$row}", "=SUM(E{$recapStart}:E{$recapEnd})");
            $sheet->setCellValue("F{$row}", "=SUM(F{$recapStart}:F{$recapEnd})");
            $sheet->setCellValue("G{$row}", "=SUM(G{$recapStart}:G{$recapEnd})");
            $sheet->setCellValue("H{$row}", "=IFERROR(E{$row}/D{$row},0)");
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getStyle("D{$row}:H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        // Failed item matrices for HP & Auto EV
        $row += 2;
        $row = $this->writeFailedMatrixBlock($sheet, $row, 'REKAP ITEM TIDAK SESUAI (X) – RETAIL HP', $hpBlock);
        $row += 1;
        $this->writeFailedMatrixBlock($sheet, $row, 'REKAP ITEM TIDAK SESUAI (X) – AUTO EV', $evBlock);

        $widths = ['A' => 6, 'B' => 46];
        for ($ci = 3; $ci <= max(8, $maxCols); $ci++) {
            $widths[Coordinate::stringFromColumnIndex($ci)] = 15;
        }
        $this->finalizeSheetLayout($sheet, $widths, true, 'C7');
    }

    /**
     * Sheet 3: 10. ✓ DISTRIBUSI
     * Warehouse matrix with Tipe audit + Tanggal audit rows + REKAP HASIL + REKAP ITEM TIDAK SESUAI (X).
     */
    private function buildDistribusiDivisionSheet(
        Worksheet $sheet,
        ?ChecklistTemplate $template,
        Collection $checklists,
        string $periodLabel
    ): void {
        $sheet->setTitle('10. ✓ DISTRIBUSI');
        $sheet->getTabColor()->setRGB(self::TAB_GOLD);
        $sheet->setShowGridLines(true);

        $maxCols = max(9, 2 + max(1, $checklists->count()));
        $bannerLastCol = Coordinate::stringFromColumnIndex($maxCols);

        $sheet->mergeCells("A1:{$bannerLastCol}1");
        $sheet->setCellValue('A1', "REKAP CEKLIST PEKERJAAN GUDANG (DISTRIBUSI) – {$periodLabel}");
        $this->applyHeaderStyle($sheet, "A1:{$bannerLastCol}1", self::NAVY_DEEP, 12, true);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->mergeCells("A2:{$bannerLastCol}2");
        $sheet->setCellValue('A2', '✓ = Sesuai     ✗ = Tidak Sesuai     - = N/A (tidak dihitung)');
        $sheet->getStyle("A2:{$bannerLastCol}2")->applyFromArray([
            'font'      => ['size' => 9, 'italic' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);

        $block = $this->writeMatrixBlock(
            $sheet,
            4,
            'A. CEKLIST PEKERJAAN GUDANG',
            'Checklist Tim Gudang',
            $template,
            $checklists,
            ['naSymbol' => '-', 'numberedSections' => false, 'showTypeRow' => true]
        );
        $row = $block['nextRow'] + 1;

        // REKAP HASIL CEKLIST AUDIT
        $sheet->mergeCells("A{$row}:I{$row}");
        $sheet->setCellValue("A{$row}", 'REKAP HASIL CEKLIST AUDIT');
        $this->applyHeaderStyle($sheet, "A{$row}:I{$row}", self::BLUE_HEADER, 10.5, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row += 2;

        $recapHeaders = ['No', 'Gudang', 'Tipe', 'Tgl Audit', 'Total Item Diperiksa', 'Jumlah Sesuai (✓)', 'Jumlah Tidak Sesuai (✗)', 'N/A (-)', '% Compliance'];
        foreach ($recapHeaders as $i => $h) {
            $colL = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colL}{$row}", $h);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:I{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $recapStart = $row + 1;
        $row++;

        if ($block['units'] === []) {
            $sheet->mergeCells("A{$row}:I{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada checklist Gudang / Distribusi pada periode ini.');
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        } else {
            foreach ($block['units'] as $idx => $u) {
                $range = "{$u['col']}{$block['itemStartRow']}:{$u['col']}{$block['itemEndRow']}";
                $sheet->setCellValue("A{$row}", $idx + 1);
                $sheet->setCellValue("B{$row}", $u['name']);
                $sheet->setCellValue("C{$row}", "={$u['col']}{$block['typeRow']}");
                $sheet->setCellValue("D{$row}", "={$u['col']}{$block['dateRow']}");
                $sheet->setCellValue("E{$row}", "=F{$row}+G{$row}");
                $sheet->setCellValue("F{$row}", "=COUNTIF({$range},\"✓\")");
                $sheet->setCellValue("G{$row}", "=COUNTIF({$range},\"✗\")");
                $sheet->setCellValue("H{$row}", "=COUNTIF({$range},\"-\")");
                $sheet->setCellValue("I{$row}", "=IFERROR(F{$row}/E{$row},0)");

                $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
                $sheet->getRowDimension($row)->setRowHeight(19);
                $row++;
            }
            $recapEnd = $row - 1;

            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", 'RATA-RATA PENCAPAIAN CEKLIST AUDIT (%)');
            $sheet->setCellValue("I{$row}", "=AVERAGE(I{$recapStart}:I{$recapEnd})");
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $sheet->mergeCells("A{$row}:D{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL SELURUH GUDANG');
            $sheet->setCellValue("E{$row}", "=SUM(E{$recapStart}:E{$recapEnd})");
            $sheet->setCellValue("F{$row}", "=SUM(F{$recapStart}:F{$recapEnd})");
            $sheet->setCellValue("G{$row}", "=SUM(G{$recapStart}:G{$recapEnd})");
            $sheet->setCellValue("H{$row}", "=SUM(H{$recapStart}:H{$recapEnd})");
            $sheet->setCellValue("I{$row}", "=IFERROR(F{$row}/E{$row},0)");
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getStyle("E{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        $row += 2;
        $this->writeFailedMatrixBlock($sheet, $row, 'REKAP ITEM TIDAK SESUAI (X)', $block);

        $widths = ['A' => 6, 'B' => 46, 'C' => 18];
        for ($ci = 4; $ci <= max(9, $maxCols); $ci++) {
            $widths[Coordinate::stringFromColumnIndex($ci)] = 16;
        }
        $this->finalizeSheetLayout($sheet, $widths, true, 'C8');
    }

    /**
     * Sheet 4: 10. ✓ KOSPIN
     * Combines A. KSPPS + B. KOSPIN + REKAP HASIL + REKAP ITEM TIDAK SESUAI (X) + RINGKASAN TEMUAN OPERASIONAL.
     */
    private function buildKospinDivisionSheet(
        Worksheet $sheet,
        ?ChecklistTemplate $ksppsTemplate,
        Collection $ksppsChecklists,
        ?ChecklistTemplate $kospinTemplate,
        Collection $kospinChecklists,
        string $periodLabel
    ): void {
        $sheet->setTitle('10. ✓ KOSPIN');
        $sheet->getTabColor()->setRGB(self::TAB_GOLD);
        $sheet->setShowGridLines(true);

        $maxCols = max(6, 2 + max(1, $ksppsChecklists->count(), $kospinChecklists->count()));
        $bannerLastCol = Coordinate::stringFromColumnIndex($maxCols);

        $sheet->mergeCells("A1:{$bannerLastCol}1");
        $sheet->setCellValue('A1', "REKAP CEKLIST AUDIT KSPPS DAN KOSPIN – {$periodLabel}");
        $this->applyHeaderStyle($sheet, "A1:{$bannerLastCol}1", self::NAVY_DEEP, 12, true);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->mergeCells("A2:{$bannerLastCol}2");
        $sheet->setCellValue('A2', '✓ = Sesuai     ✗ = Tidak Sesuai     Kosong / N/A = Tidak dihitung');
        $sheet->getStyle("A2:{$bannerLastCol}2")->applyFromArray([
            'font'      => ['size' => 9, 'italic' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);

        $row = 4;
        $ksppsBlock = $this->writeMatrixBlock(
            $sheet,
            $row,
            'A. KSPPS',
            'Item Pemeriksaan KSPPS',
            $ksppsTemplate,
            $ksppsChecklists,
            ['naSymbol' => '', 'numberedSections' => false, 'showTypeRow' => false]
        );
        $row = $ksppsBlock['nextRow'] + 1;

        $kospinBlock = $this->writeMatrixBlock(
            $sheet,
            $row,
            'B. KOSPIN',
            'Item Pemeriksaan KOSPIN',
            $kospinTemplate,
            $kospinChecklists,
            ['naSymbol' => '', 'numberedSections' => false, 'showTypeRow' => false]
        );
        $row = $kospinBlock['nextRow'] + 1;

        // REKAP HASIL CEKLIST AUDIT
        $sheet->mergeCells("A{$row}:F{$row}");
        $sheet->setCellValue("A{$row}", 'REKAP HASIL CEKLIST AUDIT');
        $this->applyHeaderStyle($sheet, "A{$row}:F{$row}", self::BLUE_HEADER, 10.5, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row += 2;

        $recapHeaders = ['No', 'Cabang', 'Total Item Diperiksa', 'Jumlah Sesuai (✓)', 'Jumlah Tidak Sesuai (✗)', '% Compliance'];
        foreach ($recapHeaders as $i => $h) {
            $colL = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colL}{$row}", $h);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:F{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $recapStart = $row + 1;
        $row++;

        $recapRows = [];
        foreach ($ksppsBlock['units'] as $u) {
            $recapRows[] = ['label' => $u['name'] . ' (KSPPS)', 'col' => $u['col'], 'itemStart' => $ksppsBlock['itemStartRow'], 'itemEnd' => $ksppsBlock['itemEndRow']];
        }
        foreach ($kospinBlock['units'] as $u) {
            $recapRows[] = ['label' => $u['name'] . ' (KOSPIN)', 'col' => $u['col'], 'itemStart' => $kospinBlock['itemStartRow'], 'itemEnd' => $kospinBlock['itemEndRow']];
        }

        if ($recapRows === []) {
            $sheet->mergeCells("A{$row}:F{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada checklist KSPPS / KOSPIN pada periode ini.');
            $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        } else {
            foreach ($recapRows as $idx => $rr) {
                $range = "{$rr['col']}{$rr['itemStart']}:{$rr['col']}{$rr['itemEnd']}";
                $sheet->setCellValue("A{$row}", $idx + 1);
                $sheet->setCellValue("B{$row}", $rr['label']);
                $sheet->setCellValue("C{$row}", "=D{$row}+E{$row}");
                $sheet->setCellValue("D{$row}", "=COUNTIF({$range},\"✓\")");
                $sheet->setCellValue("E{$row}", "=COUNTIF({$range},\"✗\")");
                $sheet->setCellValue("F{$row}", "=IFERROR(D{$row}/C{$row},0)");

                $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("C{$row}:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
                $sheet->getRowDimension($row)->setRowHeight(19);
                $row++;
            }
            $recapEnd = $row - 1;

            $sheet->mergeCells("A{$row}:B{$row}");
            $sheet->setCellValue("A{$row}", 'RATA-RATA PENCAPAIAN CEKLIST AUDIT (%)');
            $sheet->setCellValue("F{$row}", "=AVERAGE(F{$recapStart}:F{$recapEnd})");
            $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $sheet->mergeCells("A{$row}:B{$row}");
            $sheet->setCellValue("A{$row}", 'TOTAL SELURUH CABANG');
            $sheet->setCellValue("C{$row}", "=SUM(C{$recapStart}:C{$recapEnd})");
            $sheet->setCellValue("D{$row}", "=SUM(D{$recapStart}:D{$recapEnd})");
            $sheet->setCellValue("E{$row}", "=SUM(E{$recapStart}:E{$recapEnd})");
            $sheet->setCellValue("F{$row}", "=IFERROR(D{$row}/C{$row},0)");
            $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getStyle("C{$row}:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        $row += 2;
        $row = $this->writeFailedMatrixBlock($sheet, $row, 'REKAP ITEM TIDAK SESUAI (X) – KSPPS', $ksppsBlock);
        $row += 1;
        $row = $this->writeFailedMatrixBlock($sheet, $row, 'REKAP ITEM TIDAK SESUAI (X) – KOSPIN', $kospinBlock);

        // RINGKASAN TEMUAN OPERASIONAL
        $row += 2;
        $sheet->mergeCells("A{$row}:F{$row}");
        $sheet->setCellValue("A{$row}", 'RINGKASAN TEMUAN OPERASIONAL');
        $this->applyHeaderStyle($sheet, "A{$row}:F{$row}", self::BLUE_HEADER, 10.5, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row++;

        $allKospinOps = $ksppsChecklists->concat($kospinChecklists);
        $notesFound = 0;
        foreach ($allKospinOps as $chk) {
            $unitLabel = ($chk->template?->slug === 'audit-kospin-kspps' ? 'KSPPS ' : 'KOSPIN ') . $chk->store_name;
            $branchFails = [];
            foreach ((is_array($chk->responses) ? $chk->responses : []) as $sec) {
                foreach (($sec['items'] ?? []) as $it) {
                    if (($it['answer'] ?? '') === AuditChecklist::ANSWER_NOT_VERIFIED) {
                        $branchFails[] = trim((string) ($it['label'] ?? '')) . (!empty($it['note']) ? ' — Catatan: ' . trim((string) $it['note']) : '');
                    }
                }
            }
            if ($branchFails !== []) {
                $notesFound++;
                $sheet->mergeCells("A{$row}:F{$row}");
                $sheet->setCellValue("A{$row}", "{$unitLabel} (" . count($branchFails) . ' temuan)');
                $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                    'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(19);
                $row++;

                foreach ($branchFails as $bf) {
                    $sheet->mergeCells("B{$row}:F{$row}");
                    $sheet->setCellValue("A{$row}", '•');
                    $sheet->setCellValue("B{$row}", $bf);
                    $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("B{$row}")->getAlignment()->setWrapText(true);
                    $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$bf => 80]));
                    $row++;
                }
            }
        }
        if ($notesFound === 0) {
            $sheet->mergeCells("A{$row}:F{$row}");
            $sheet->setCellValue("A{$row}", 'Tidak ada temuan operasional pada cabang KSPPS & KOSPIN.');
            $sheet->getStyle("A{$row}")->applyFromArray(['font' => ['italic' => true, 'color' => ['argb' => 'FF' . self::OK_TEXT]]]);
        }

        $widths = ['A' => 6, 'B' => 48];
        for ($ci = 3; $ci <= max(6, $maxCols); $ci++) {
            $widths[Coordinate::stringFromColumnIndex($ci)] = 16;
        }
        $this->finalizeSheetLayout($sheet, $widths, true, 'C7');
    }

    /**
     * Sheet 5: 10. ✓ LIFE STYLE
     * Stacked per-outlet blocks (multiple audits per outlet side-by-side) + REKAP TEMUAN per outlet
     * + bottom SUMMARY TEMUAN (ITEM ✗) — SEMUA OUTLET with live COUNTIF/SUM formulas.
     */
    private function buildLifeStyleDivisionSheet(
        Worksheet $sheet,
        Collection $lifeStyleTemplates,
        Collection $checklists,
        string $periodLabel
    ): void {
        $sheet->setTitle('10. ✓ LIFE STYLE');
        $sheet->getTabColor()->setRGB(self::TAB_GOLD);
        $sheet->setShowGridLines(true);

        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', "REKAP CEKLIST AUDIT LIFE STYLE — {$periodLabel}  (Lihat Summary Temuan di bagian bawah sheet)");
        $this->applyHeaderStyle($sheet, 'A1:G1', self::NAVY, 11.5, true);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $row = 3;
        $outletSummaries = []; // per outlet metadata for bottom summary
        $allDetailFails = [];

        // Group filled checklists by store_name (outlet); if none filled yet, preview templates cleanly
        $groups = collect();
        if ($checklists->isNotEmpty()) {
            $groups = $checklists->groupBy(fn (AuditChecklist $c) => trim($c->store_name));
        } else {
            foreach ($lifeStyleTemplates as $tpl) {
                $groups->put(Str::upper(str_replace('Audit Life Style — ', '', $tpl->name)), collect([$tpl]));
            }
        }

        foreach ($groups as $outletName => $groupItems) {
            $isPreviewTemplate = $groupItems->first() instanceof ChecklistTemplate;
            $outletChecklists = $isPreviewTemplate ? collect() : $groupItems->values();
            $template = $isPreviewTemplate
                ? $groupItems->first()
                : ($outletChecklists->first()?->template?->loadMissing('sections.items')
                    ?? $lifeStyleTemplates->get($outletChecklists->first()?->template?->slug));

            $auditCount = max(1, $outletChecklists->count());
            $lastColIdx = 3 + ($auditCount * 2); // No, Kategori, Item, [Status, Catatan]...
            $lastCol = Coordinate::stringFromColumnIndex(max(5, $lastColIdx));

            // Outlet Anchor Title
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", '▼ ' . Str::upper($outletName));
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF' . self::NAVY]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            // Template Banner
            $tplTitle = $template ? Str::upper($template->name) : 'CHECKLIST AUDIT - LIFE STYLE';
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", $tplTitle);
            $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::BLUE_HEADER, 10, true);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            // Per-Audit Metadata Row
            if ($outletChecklists->isEmpty()) {
                $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
                $sheet->setCellValue("A{$row}", "Outlet: {$outletName} | Belum ada ceklis diisi pada periode {$periodLabel}");
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['size' => 9, 'italic' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(18);
                $row++;
            } else {
                // First audit uses A..E, subsequent audits span their 2 columns
                foreach ($outletChecklists as $aIdx => $chk) {
                    $metaText = 'Outlet: ' . $chk->store_name
                        . ' | Tgl: ' . ($chk->check_date ? $chk->check_date->format('Y-m-d') : '-')
                        . ' | Auditor: ' . ($chk->auditor_name ?: '-')
                        . ($chk->auditee_pic ? ' | PJ: ' . $chk->auditee_pic : '');
                    if ($aIdx === 0) {
                        $sheet->mergeCells("A{$row}:E{$row}");
                        $sheet->setCellValue("A{$row}", $metaText);
                    } else {
                        $sc = Coordinate::stringFromColumnIndex(4 + ($aIdx * 2));
                        $nc = Coordinate::stringFromColumnIndex(5 + ($aIdx * 2));
                        $sheet->mergeCells("{$sc}{$row}:{$nc}{$row}");
                        $sheet->setCellValue("{$sc}{$row}", $metaText);
                    }
                }
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['size' => 8.5, 'bold' => true, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(20);
                $row++;
            }

            // Table Header: No | Kategori | Item Pemeriksaan | [Status | Catatan]...
            $sheet->setCellValue("A{$row}", 'No');
            $sheet->setCellValue("B{$row}", 'Kategori');
            $sheet->setCellValue("C{$row}", 'Item Pemeriksaan');
            for ($aIdx = 0; $aIdx < $auditCount; $aIdx++) {
                $sc = Coordinate::stringFromColumnIndex(4 + ($aIdx * 2));
                $nc = Coordinate::stringFromColumnIndex(5 + ($aIdx * 2));
                $suffix = $auditCount > 1 ? ' (' . ($aIdx + 1) . ')' : '';
                $sheet->setCellValue("{$sc}{$row}", 'Status' . $suffix);
                $sheet->setCellValue("{$nc}{$row}", 'Catatan' . $suffix);
            }
            $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::NAVY, 9.5, true);
            $sheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            // Build canonical item rows across outlet audits
            $data = $this->buildCanonicalMatrixData($template, $outletChecklists);
            $itemStartRow = $row;
            $runningNo = 1;
            $outletFails = [];
            $statusCols = [];
            for ($aIdx = 0; $aIdx < $auditCount; $aIdx++) {
                $statusCols[] = Coordinate::stringFromColumnIndex(4 + ($aIdx * 2));
            }

            foreach ($data['sections'] as $secKey => $sec) {
                $catLabel = $sec['letter'] . '. ' . $sec['title'];
                foreach ($sec['items'] as $canonItem) {
                    $sheet->setCellValue("A{$row}", $runningNo++);
                    $sheet->setCellValue("B{$row}", $catLabel);
                    $sheet->setCellValue("C{$row}", $canonItem['label']);

                    $rowTexts = [$catLabel => 22, $canonItem['label'] => 40];

                    foreach ($outletChecklists as $aIdx => $chk) {
                        $sc = Coordinate::stringFromColumnIndex(4 + ($aIdx * 2));
                        $nc = Coordinate::stringFromColumnIndex(5 + ($aIdx * 2));
                        $res = $this->resolveAnswerAndNote($data['responseMaps'][$aIdx], $canonItem, $secKey, 'N/A');
                        $sym = $res['symbol'];
                        $sheet->setCellValue("{$sc}{$row}", $sym);
                        $sheet->setCellValue("{$nc}{$row}", $res['note']);
                        if ($sym !== '') {
                            $this->applySymbolStyle($sheet, "{$sc}{$row}", $sym);
                        }
                        if ($res['note'] !== '') {
                            $rowTexts[$res['note']] = 26;
                        }
                        if ($sym === '✗') {
                            $failEntry = [
                                'no'       => $runningNo - 1,
                                'outlet'   => $outletName,
                                'category' => $catLabel,
                                'label'    => $canonItem['label'],
                                'status'   => '✗',
                                'note'     => $res['note'] !== '' ? $res['note'] : '-',
                                'audit_ke' => $aIdx + 1,
                                'date'     => $chk->check_date ? $chk->check_date->format('Y-m-d') : '-',
                            ];
                            $outletFails[] = $failEntry;
                            $allDetailFails[] = $failEntry;
                        }
                    }

                    $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                        'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                    ]);
                    $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight($rowTexts));
                    $row++;
                }
            }
            $itemEndRow = max($itemStartRow, $row - 1);

            // Signature placeholder lines
            $row++;
            $sheet->setCellValue("B{$row}", 'Auditor');
            $sheet->setCellValue("D{$row}", 'Auditee / Penanggung Jawab');
            $sheet->getStyle("B{$row}:D{$row}")->applyFromArray(['font' => ['bold' => true, 'size' => 9]]);
            $row += 3;
            $firstChk = $outletChecklists->first();
            $sheet->setCellValue("B{$row}", '( ' . ($firstChk?->auditor_name ?: '........................') . ' )');
            $sheet->setCellValue("D{$row}", '( ' . ($firstChk?->auditee_pic ?: '........................') . ' )');
            $row += 2;

            // Per-Outlet REKAP TEMUAN
            $sheet->mergeCells("A{$row}:G{$row}");
            $sheet->setCellValue("A{$row}", 'REKAP TEMUAN ' . Str::upper($outletName) . ' — item berstatus ✗');
            $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", self::BLUE_HEADER, 9.5, false);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $rekapHeadCols = ['No', 'Kategori', 'Item Pemeriksaan', 'Status', 'Catatan', 'Audit ke-', 'Tanggal Audit'];
            foreach ($rekapHeadCols as $i => $h) {
                $colL = Coordinate::stringFromColumnIndex($i + 1);
                $sheet->setCellValue("{$colL}{$row}", $h);
            }
            $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", self::NAVY, 9, true);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $failStartRow = $row;
            if ($outletFails === []) {
                $sheet->mergeCells("A{$row}:G{$row}");
                $sheet->setCellValue("A{$row}", 'Tidak ada item ✗ pada outlet ini.');
                $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                    'font'      => ['italic' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::OK_TEXT]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $row++;
            } else {
                foreach ($outletFails as $of) {
                    $sheet->setCellValue("A{$row}", $of['no']);
                    $sheet->setCellValue("B{$row}", $of['category']);
                    $sheet->setCellValue("C{$row}", $of['label']);
                    $sheet->setCellValue("D{$row}", '✗');
                    $sheet->setCellValue("E{$row}", $of['note']);
                    $sheet->setCellValue("F{$row}", $of['audit_ke']);
                    $sheet->setCellValue("G{$row}", $of['date']);
                    $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                        'font'      => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                    ]);
                    $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $this->applySymbolStyle($sheet, "D{$row}", '✗');
                    $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$of['label'] => 36, $of['note'] => 28]));
                    $row++;
                }
            }
            $failEndRow = max($failStartRow, $row - 1);

            $sheet->setCellValue("C{$row}", 'Total item ✗ (semua audit)');
            $sheet->setCellValue("D{$row}", $outletFails === [] ? 0 : "=COUNTIF(D{$failStartRow}:D{$failEndRow},\"✗\")");
            $sheet->getStyle("C{$row}:D{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUMMARY_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension($row)->setRowHeight(19);
            $row += 3;

            $outletSummaries[] = [
                'outlet'       => $outletName,
                'statusCols'   => $statusCols,
                'auditCount'   => $outletChecklists->count(),
                'itemStartRow' => $itemStartRow,
                'itemEndRow'   => $itemEndRow,
                'failText'     => $outletFails === []
                    ? 'Tidak ada item ✗'
                    : implode('; ', array_map(fn ($f) => $f['label'] . ' (audit ' . $f['audit_ke'] . ')', $outletFails)),
            ];
        }

        // Bottom SUMMARY TEMUAN (ITEM ✗) — SEMUA OUTLET
        $sheet->mergeCells("A{$row}:G{$row}");
        $sheet->setCellValue("A{$row}", "SUMMARY TEMUAN (ITEM ✗) — SEMUA OUTLET, {$periodLabel}");
        $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", self::NAVY_DEEP, 11, false);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row += 2;

        $sheet->setCellValue("A{$row}", 'A. Rekap temuan per outlet');
        $sheet->getStyle("A{$row}")->applyFromArray(['font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]]]);
        $row++;

        $sumCols = ['No', 'Outlet', 'Item ✗ (ringkas)', 'Jumlah ✗', 'Total Item Diperiksa', '% ✗', 'Belum Diisi'];
        foreach ($sumCols as $i => $h) {
            $colL = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colL}{$row}", $h);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(22);
        $sumStart = $row + 1;
        $row++;

        if ($outletSummaries === []) {
            $sheet->mergeCells("A{$row}:G{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada template atau data outlet Life Style.');
            $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $row += 2;
        } else {
            foreach ($outletSummaries as $idx => $os) {
                $failExprParts = [];
                $checkedExprParts = [];
                foreach ($os['statusCols'] as $sc) {
                    $failExprParts[] = "COUNTIF({$sc}{$os['itemStartRow']}:{$sc}{$os['itemEndRow']},\"✗\")";
                    $checkedExprParts[] = "COUNTIF({$sc}{$os['itemStartRow']}:{$sc}{$os['itemEndRow']},\"✗\")+COUNTIF({$sc}{$os['itemStartRow']}:{$os['itemEndRow']},\"✓\")";
                }

                $sheet->setCellValue("A{$row}", $idx + 1);
                $sheet->setCellValue("B{$row}", $os['outlet']);
                $sheet->setCellValue("C{$row}", $os['failText']);
                $sheet->setCellValue("D{$row}", '=' . implode('+', $failExprParts));
                $sheet->setCellValue("E{$row}", '=' . implode('+', $checkedExprParts));
                $sheet->setCellValue("F{$row}", "=IF(E{$row}=0,0,D{$row}/E{$row})");
                $expectedTotal = $os['auditCount'] > 0
                    ? "COUNTA(C{$os['itemStartRow']}:C{$os['itemEndRow']})*{$os['auditCount']}-E{$row}"
                    : '0';
                $sheet->setCellValue("G{$row}", "={$expectedTotal}");

                $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("D{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$os['failText'] => 40]));
                $row++;
            }
            $sumEnd = max($sumStart, $row - 1);

            $sheet->setCellValue("B{$row}", 'TOTAL');
            $sheet->setCellValue("D{$row}", "=SUM(D{$sumStart}:D{$sumEnd})");
            $sheet->setCellValue("E{$row}", "=SUM(E{$sumStart}:E{$sumEnd})");
            $sheet->setCellValue("F{$row}", "=IF(E{$row}=0,0,D{$row}/E{$row})");
            $sheet->setCellValue("G{$row}", "=SUM(G{$sumStart}:G{$sumEnd})");
            $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getStyle("D{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE_0);
            $row += 3;
        }

        // B. Detail semua temuan
        $sheet->setCellValue("A{$row}", 'B. Detail semua temuan (item berstatus ✗)');
        $sheet->getStyle("A{$row}")->applyFromArray(['font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]]]);
        $row++;

        $detailCols = ['No', 'Outlet', 'Kategori — Item Pemeriksaan', 'Status', 'Catatan Auditor', 'Audit ke-', 'Tanggal Audit'];
        foreach ($detailCols as $i => $h) {
            $colL = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$colL}{$row}", $h);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:G{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(22);
        $row++;

        if ($allDetailFails === []) {
            $sheet->mergeCells("A{$row}:G{$row}");
            $sheet->setCellValue("A{$row}", 'Seluruh item Life Style sesuai (tidak ada temuan ✗).');
            $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::OK_TEXT]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $row++;
        } else {
            $detailStart = $row;
            foreach ($allDetailFails as $idx => $df) {
                $catItem = $df['category'] . ' — ' . $df['label'];
                $sheet->setCellValue("A{$row}", $idx + 1);
                $sheet->setCellValue("B{$row}", $df['outlet']);
                $sheet->setCellValue("C{$row}", $catItem);
                $sheet->setCellValue("D{$row}", '✗');
                $sheet->setCellValue("E{$row}", $df['note']);
                $sheet->setCellValue("F{$row}", $df['audit_ke']);
                $sheet->setCellValue("G{$row}", $df['date']);

                $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $this->applySymbolStyle($sheet, "D{$row}", '✗');
                $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$catItem => 42, $df['note'] => 30]));
                $row++;
            }
            $detailEnd = $row - 1;
            $sheet->setCellValue("C{$row}", 'Total temuan ✗');
            $sheet->setCellValue("D{$row}", "=COUNTIF(D{$detailStart}:D{$detailEnd},\"✗\")");
            $sheet->getStyle("C{$row}:D{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUMMARY_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $widths = ['A' => 6, 'B' => 24, 'C' => 44, 'D' => 14, 'E' => 34, 'F' => 14, 'G' => 32, 'H' => 14, 'I' => 32];
        $this->finalizeSheetLayout($sheet, $widths, true, 'A2');
    }

    /**
     * Shared matrix writer for Retail, Distribusi, and Kospin division sheets.
     *
     * @param  array{naSymbol: string, numberedSections: bool, showTypeRow: bool}  $options
     * @return array<string, mixed>
     */
    private function writeMatrixBlock(
        Worksheet $sheet,
        int $startRow,
        string $blockTitle,
        string $itemColumnTitle,
        ?ChecklistTemplate $template,
        Collection $checklists,
        array $options
    ): array {
        $data = $this->buildCanonicalMatrixData($template, $checklists);
        $sections = $data['sections'];
        $responseMaps = $data['responseMaps'];

        $unitCols = [];
        if ($checklists->isEmpty()) {
            $unitCols[] = ['col' => 'C', 'name' => 'Belum Ada Data', 'date' => '-', 'type' => '-'];
        } else {
            foreach ($checklists as $idx => $chk) {
                $unitCols[] = [
                    'col'  => Coordinate::stringFromColumnIndex(3 + $idx),
                    'name' => $this->unitShortHeader($chk),
                    'date' => $chk->check_date ? $chk->check_date->format('Y-m-d') : '-',
                    'type' => $chk->audit_mode ?: 'Operational / Visit',
                ];
            }
        }
        $lastCol = $unitCols[count($unitCols) - 1]['col'];

        $row = $startRow;
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $blockTitle);
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::BLUE_HEADER, 10.5, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row++;

        $sheet->setCellValue("A{$row}", 'No');
        $sheet->setCellValue("B{$row}", $itemColumnTitle);
        foreach ($unitCols as $u) {
            $sheet->setCellValue("{$u['col']}{$row}", $u['name']);
        }
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(23);
        $row++;

        $typeRow = null;
        if ($options['showTypeRow']) {
            $typeRow = $row++;
            $sheet->setCellValue("B{$typeRow}", 'Tipe audit');
            foreach ($unitCols as $u) {
                $sheet->setCellValue("{$u['col']}{$typeRow}", $u['type']);
            }
            $sheet->getStyle("A{$typeRow}:{$lastCol}{$typeRow}")->applyFromArray([
                'font'      => ['size' => 8.5, 'italic' => true, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getStyle("B{$typeRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getRowDimension($typeRow)->setRowHeight(18);
        }

        $dateRow = $row++;
        $sheet->setCellValue("B{$dateRow}", 'Tanggal audit');
        foreach ($unitCols as $u) {
            $sheet->setCellValue("{$u['col']}{$dateRow}", $u['date']);
        }
        $sheet->getStyle("A{$dateRow}:{$lastCol}{$dateRow}")->applyFromArray([
            'font'      => ['size' => 8.5, 'bold' => true, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUBTLE_BG]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
        ]);
        $sheet->getStyle("B{$dateRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getRowDimension($dateRow)->setRowHeight(18);

        $itemStartRow = $row;
        $trackedRows = [];
        $sNum = 1;
        foreach ($sections as $secKey => $sec) {
            $prefix = $options['numberedSections'] ? $sNum . '. ' : $sec['letter'] . '. ';
            $sNum++;
            $secTitle = $prefix . $sec['title'];

            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", $secTitle);
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_STRONG]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;

            $trackedItems = [];
            foreach ($sec['items'] as $itemIdx => $canonItem) {
                $sheet->setCellValue("A{$row}", $itemIdx + 1);
                $sheet->setCellValue("B{$row}", $canonItem['label']);

                if ($checklists->isNotEmpty()) {
                    foreach ($checklists as $chkIdx => $chk) {
                        $colL = Coordinate::stringFromColumnIndex(3 + $chkIdx);
                        $res = $this->resolveAnswerAndNote($responseMaps[$chkIdx], $canonItem, $secKey, $options['naSymbol']);
                        if ($res['symbol'] !== '') {
                            $sheet->setCellValue("{$colL}{$row}", $res['symbol']);
                            $this->applySymbolStyle($sheet, "{$colL}{$row}", $res['symbol']);
                        }
                    }
                }

                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$canonItem['label'] => 42]));

                $trackedItems[] = ['no' => $itemIdx + 1, 'row' => $row, 'label' => $canonItem['label']];
                $row++;
            }
            $trackedRows[] = ['section' => $secTitle, 'items' => $trackedItems];
        }
        $itemEndRow = max($itemStartRow, $row - 1);

        return [
            'nextRow'      => $row,
            'typeRow'      => $typeRow,
            'dateRow'      => $dateRow,
            'itemStartRow' => $itemStartRow,
            'itemEndRow'   => $itemEndRow,
            'units'        => $checklists->isEmpty() ? [] : $unitCols,
            'trackedRows'  => $trackedRows,
        ];
    }

    /**
     * Render REKAP ITEM TIDAK SESUAI (X) formula matrix matching ceklist.xlsx.
     *
     * @param  array<string, mixed>  $block
     */
    private function writeFailedMatrixBlock(Worksheet $sheet, int $startRow, string $title, array $block): int
    {
        $units = $block['units'];
        $lastCol = $units === [] ? 'C' : $units[count($units) - 1]['col'];

        $row = $startRow;
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->setCellValue("A{$row}", $title);
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::BLUE_HEADER, 10, false);
        $sheet->getRowDimension($row)->setRowHeight(21);
        $row++;

        $sheet->setCellValue("A{$row}", 'No');
        $sheet->setCellValue("B{$row}", 'Item Pemeriksaan');
        foreach ($units as $u) {
            $sheet->setCellValue("{$u['col']}{$row}", $u['name']);
        }
        if ($units === []) {
            $sheet->setCellValue("C{$row}", 'Status');
        }
        $this->applyHeaderStyle($sheet, "A{$row}:{$lastCol}{$row}", self::NAVY, 9.5, true);
        $sheet->getRowDimension($row)->setRowHeight(22);
        $row++;

        if ($units === []) {
            $sheet->mergeCells("A{$row}:C{$row}");
            $sheet->setCellValue("A{$row}", 'Belum ada data audit untuk dicocokkan.');
            $sheet->getStyle("A{$row}:C{$row}")->applyFromArray([
                'font'      => ['italic' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            return $row + 1;
        }

        // Write formula rows for each section + item: =IF(ColRow="✗","✗","")
        foreach ($block['trackedRows'] as $secData) {
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->setCellValue("A{$row}", $secData['section']);
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::NAVY_TEXT]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SECTION_BG]],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(19);
            $row++;

            foreach ($secData['items'] as $it) {
                $sheet->setCellValue("A{$row}", $it['no']);
                $sheet->setCellValue("B{$row}", "=B{$it['row']}");
                foreach ($units as $u) {
                    $cellRef = "{$u['col']}{$it['row']}";
                    $sheet->setCellValue("{$u['col']}{$row}", "=IF({$cellRef}=\"✗\",\"✗\",\"\")");
                    $sheet->getStyle("{$u['col']}{$row}")->applyFromArray([
                        'font'      => ['bold' => true, 'color' => ['argb' => 'FF' . self::ERR_TEXT]],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                }
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                    'font'      => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($row)->setRowHeight($this->estimateRowHeight([$it['label'] => 42]));
                $row++;
            }
        }

        return $row;
    }

    /**
     * Build canonical section+item structure and response lookup maps across checklists.
     *
     * @return array{sections: array<string, mixed>, responseMaps: array<int, mixed>}
     */
    private function buildCanonicalMatrixData(?ChecklistTemplate $template, Collection $checklists): array
    {
        $canonicalSections = [];
        if ($template) {
            $template->loadMissing(['sections.items']);
            foreach ($template->sections as $sIdx => $sec) {
                $secTitle = trim((string) $sec->title);
                $secKey = mb_strtolower($secTitle);
                $canonicalSections[$secKey] = [
                    'letter' => chr(65 + ($sIdx % 26)),
                    'title'  => $secTitle,
                    'items'  => [],
                ];
                foreach ($sec->items as $it) {
                    $canonicalSections[$secKey]['items'][] = [
                        'id'    => (int) $it->id,
                        'label' => trim((string) $it->label),
                    ];
                }
            }
        }

        $responseMaps = [];
        foreach ($checklists as $chkIdx => $chk) {
            $byId = [];
            $byLabel = [];
            foreach ((is_array($chk->responses) ? $chk->responses : []) as $sec) {
                $secTitle = trim((string) ($sec['title'] ?? ''));
                $secKey = mb_strtolower($secTitle);
                if (!isset($canonicalSections[$secKey])) {
                    $canonicalSections[$secKey] = [
                        'letter' => chr(65 + (count($canonicalSections) % 26)),
                        'title'  => $secTitle,
                        'items'  => [],
                    ];
                }
                foreach (($sec['items'] ?? []) as $item) {
                    $itemId = isset($item['id']) ? (int) $item['id'] : null;
                    $label = trim((string) ($item['label'] ?? ''));
                    $normLabel = mb_strtolower($label);
                    if ($itemId) {
                        $byId[$itemId] = $item;
                    }
                    if ($normLabel !== '') {
                        $byLabel[$secKey . '||' . $normLabel] = $item;
                    }
                    $exists = collect($canonicalSections[$secKey]['items'])
                        ->contains(fn ($c) => ($itemId && $c['id'] === $itemId) || mb_strtolower($c['label']) === $normLabel);
                    if (!$exists && $label !== '') {
                        $canonicalSections[$secKey]['items'][] = [
                            'id'    => $itemId,
                            'label' => $label,
                        ];
                    }
                }
            }
            $responseMaps[$chkIdx] = ['byId' => $byId, 'byLabel' => $byLabel];
        }

        return ['sections' => $canonicalSections, 'responseMaps' => $responseMaps];
    }

    /**
     * Resolve symbol + note for one canonical item in one checklist map.
     *
     * @param  array{byId: array<int, mixed>, byLabel: array<string, mixed>}  $map
     * @param  array{id: ?int, label: string}  $canonItem
     * @return array{symbol: string, note: string}
     */
    private function resolveAnswerAndNote(array $map, array $canonItem, string $secKey, string $naSymbol = 'N/A'): array
    {
        $matched = null;
        if (!empty($canonItem['id']) && isset($map['byId'][$canonItem['id']])) {
            $matched = $map['byId'][$canonItem['id']];
        } elseif (isset($map['byLabel'][$secKey . '||' . mb_strtolower($canonItem['label'])])) {
            $matched = $map['byLabel'][$secKey . '||' . mb_strtolower($canonItem['label'])];
        }

        if (!$matched) {
            return ['symbol' => '', 'note' => ''];
        }

        $ans = $matched['answer'] ?? null;
        $sym = match ($ans) {
            AuditChecklist::ANSWER_VERIFIED     => '✓',
            AuditChecklist::ANSWER_NOT_VERIFIED => '✗',
            AuditChecklist::ANSWER_NA           => $naSymbol,
            default                             => '',
        };

        return [
            'symbol' => $sym,
            'note'   => trim((string) ($matched['note'] ?? '')),
        ];
    }

    private function unitShortHeader(AuditChecklist $chk): string
    {
        if (!empty($chk->store_code)) {
            return trim((string) $chk->store_code);
        }

        return Str::limit(trim((string) $chk->store_name), 18, '');
    }

    private function applyHeaderStyle(Worksheet $sheet, string $range, string $bgHex = self::NAVY, int $fontSize = 10, bool $center = true): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font'      => ['bold' => true, 'size' => $fontSize, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . $bgHex]],
            'alignment' => [
                'horizontal' => $center ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . $bgHex]]],
        ]);
    }

    private function applySymbolStyle(Worksheet $sheet, string $cell, string $symbol): void
    {
        $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($symbol === '✓') {
            $sheet->getStyle($cell)->getFont()->setBold(true)->getColor()->setARGB('FF' . self::OK_TEXT);
        } elseif ($symbol === '✗') {
            $sheet->getStyle($cell)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF' . self::ERR_TEXT]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::ERR_BG]],
            ]);
        } else {
            $sheet->getStyle($cell)->getFont()->getColor()->setARGB('FF' . self::TEXT_MUTED);
        }
    }

    /**
     * @param  array<string, int|float>  $widths
     */
    private function finalizeSheetLayout(Worksheet $sheet, array $widths, bool $landscape = true, ?string $freezePane = null): void
    {
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        if ($freezePane) {
            $sheet->freezePane($freezePane);
        }
        $sheet->getPageSetup()->setOrientation($landscape ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
    }

    /**
     * Estimate clean row height for wrapped cells so multi-line text never clips vertically.
     *
     * @param  array<string, int>  $textWidthPairs  text => approx chars per line
     */
    private function estimateRowHeight(array $textWidthPairs): float
    {
        $maxLines = 1;
        foreach ($textWidthPairs as $text => $charsPerLine) {
            $str = trim((string) $text);
            if ($str === '') {
                continue;
            }
            $lines = 0;
            foreach (explode("\n", $str) as $part) {
                $lines += max(1, (int) ceil(mb_strlen($part) / max(10, $charsPerLine)));
            }
            if ($lines > $maxLines) {
                $maxLines = $lines;
            }
        }

        return max(20.0, ($maxLines * 14.5) + 6.0);
    }

    private function configureSinglePage(Worksheet $sheet): void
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

    private function downloadSpreadsheet(Spreadsheet $spreadsheet, string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'iams_xls_');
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
}
