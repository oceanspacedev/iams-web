<?php

namespace App\Services;

use App\Models\AuditCategory;
use App\Models\Finding;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Export .xlsx 2-sheet dari Dashboard:
 * - Sheet 1 ("DASHBOARD"): Tampilan ringkasan eksekutif (KPI Cards, Donut Severity, Donut Status,
 *   Diagram Batang Badan Usaha, Top NBH per Cabang, Rekap per Badan Usaha & Kategori Audit).
 * - Sheet 2 ("DATA TEMUAN"): Tabel rekap operasional 16 kolom identik dengan tarikan operasional.
 */
class DashboardExcelExportService
{
    private const NAVY = '1F4E78';
    private const SLATE_BG = 'F8FAFC';
    private const BORDER_SOFT = 'CBD5E1';
    private const BORDER_LIGHT = 'E2E8F0';
    private const BORDER_GRID = '94A3B8';
    private const TEXT_DARK = '0F172A';
    private const TEXT_MUTED = '64748B';
    private const TOPIC_BG = 'DBEAFE';
    private const TOPIC_TEXT = '1E3A8A';
    private const SUMMARY_TOTAL_BG = 'F1F5F9';

    private const STATUS_OPEN = 'OPEN';
    private const STATUS_PROGRESS = 'ON PROGRES';
    private const STATUS_CLOSED = 'CLOSED';

    /**
     * @param  array{period: ?string, category_id: ?int, business_entity: ?string, status: ?string}  $filters
     */
    public function export(array $filters, DashboardAnalyticsService $analytics): BinaryFileResponse
    {
        $dateFrom = !empty($filters['date_from']) ? Carbon::parse($filters['date_from'])->startOfDay() : null;
        $dateTo = !empty($filters['date_to']) ? Carbon::parse($filters['date_to'])->endOfDay() : null;
        $hasCustomDateRange = $dateFrom !== null || $dateTo !== null;

        if ($hasCustomDateRange) {
            $start = $dateFrom;
            $end = $dateTo;
        } else {
            [$start, $end] = $this->periodRange($filters['period'] ?? null);
            $yearFilter = !empty($filters['year']) ? (int) $filters['year'] : null;
            $monthFilter = !empty($filters['month']) ? (int) $filters['month'] : null;
            if (!$start && $yearFilter && !$monthFilter) {
                $start = Carbon::create($yearFilter, 1, 1)->startOfDay();
                $end = Carbon::create($yearFilter, 12, 31)->endOfDay();
            }
        }
        $yearFilter = !empty($filters['year']) ? (int) $filters['year'] : null;
        $monthFilter = !empty($filters['month']) ? (int) $filters['month'] : null;

        $findings = $analytics->findingQuery($filters, true)
            ->with(['audit.store', 'audit.auditor', 'audit.auditors', 'audit.category', 'category', 'sop', 'actionPlan'])
            ->get()
            ->filter(fn (Finding $f) => $f->audit && $f->audit->audit_date)
            ->sortBy(fn (Finding $f) => sprintf(
                '%s|%010d|%s|%010d',
                Carbon::parse($f->audit->audit_date)->format('Y-m-d'),
                $f->audit_id,
                $f->category?->name ?? 'zzz',
                $f->id
            ))
            ->values();

        $auditCount = (clone $analytics->auditQuery($filters))->count();

        $category = !empty($filters['category_id']) ? AuditCategory::find($filters['category_id']) : null;
        $entityLabel = !empty($filters['business_entity'])
            ? ($filters['business_entity'] === DashboardAnalyticsService::UNSET_ENTITY ? 'Belum Diisi' : $filters['business_entity'])
            : null;
        $statusLabel = null;
        $statusFileTag = null;
        if (!empty($filters['status'])) {
            $statusMap = [
                Finding::STATUS_OPEN                 => 'OPEN',
                'PROGRESS'                           => 'ON PROGRESS',
                Finding::STATUS_IN_PROGRESS          => 'IN PROGRESS',
                Finding::STATUS_WAITING_VERIFICATION => 'WAITING VERIFY',
                Finding::STATUS_VERIFIED             => 'VERIFIED',
                Finding::STATUS_CLOSED               => 'CLOSED',
                'REVIEW'                             => 'REVIEW',
                'OVERDUE'                            => 'OVERDUE',
                'UNCLOSED'                           => 'BELUM CLOSED',
            ];
            $parts = array_values(array_filter(array_map(
                fn ($s) => $statusMap[strtoupper(trim($s))] ?? strtoupper(trim($s)),
                explode(',', (string) $filters['status'])
            )));
            if (!empty($parts)) {
                $statusLabel = implode(' + ', $parts);
                $statusFileTag = implode('_', array_map(fn ($p) => str_replace(' ', '_', $p), $parts));
            }
        }

        $periodDisplay = 'All Periode';
        $periodFileTag = 'All_Periode';
        if ($hasCustomDateRange) {
            if ($dateFrom && $dateTo) {
                $periodDisplay = $dateFrom->format('d/m/Y') . ' - ' . $dateTo->format('d/m/Y');
                $periodFileTag = $dateFrom->format('Y-m-d') . '_sd_' . $dateTo->format('Y-m-d');
            } elseif ($dateFrom) {
                $periodDisplay = 'Mulai ' . $dateFrom->format('d/m/Y');
                $periodFileTag = 'Mulai_' . $dateFrom->format('Y-m-d');
            } elseif ($dateTo) {
                $periodDisplay = 'Sampai ' . $dateTo->format('d/m/Y');
                $periodFileTag = 'Sampai_' . $dateTo->format('Y-m-d');
            }
        } elseif (!empty($filters['period']) && $start) {
            $periodDisplay = $this->monthLabel($start);
            $periodFileTag = $this->monthLabel($start, true);
        } elseif ($yearFilter && !$monthFilter) {
            $periodDisplay = 'Tahun ' . $yearFilter;
            $periodFileTag = 'Tahun_' . $yearFilter;
        } elseif ($monthFilter && !$yearFilter) {
            $mName = FindingRecapExcelService::MONTHS[$monthFilter] ?? (string) $monthFilter;
            $periodDisplay = 'Bulan ' . $mName . ' (Semua Tahun)';
            $periodFileTag = 'Bulan_' . ucfirst(strtolower($mName));
        }

        $contextParts = array_filter([
            'Periode: ' . $periodDisplay,
            $category ? 'Kategori: ' . $category->name : 'Kategori: Semua',
            $entityLabel ? 'Badan Usaha: ' . $entityLabel : 'Badan Usaha: Semua',
            $statusLabel ? 'Status: ' . $statusLabel : null,
        ]);
        $filterSubtitle = implode('  |  ', $contextParts);

        $extraTitleParts = array_filter([
            $category ? strtoupper($category->name) : null,
            $entityLabel ? 'BADAN USAHA: ' . strtoupper($entityLabel) : null,
            $statusLabel ? 'STATUS: ' . $statusLabel : null,
        ]);
        $extraTitle = count($extraTitleParts) ? implode(' | ', $extraTitleParts) : null;

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        // Sheet 1: DASHBOARD
        $dashSheet = $spreadsheet->getActiveSheet();
        $dashSheet->setTitle('DASHBOARD');
        $this->buildDashboardSheet($dashSheet, $findings, $auditCount, $filterSubtitle);

        // Sheet 2: DATA TEMUAN (format operasional 16 kolom)
        $dataSheet = $spreadsheet->createSheet();
        $dataSheet->setTitle('DATA TEMUAN');
        $this->buildDataSheet($dataSheet, $findings, $start, $end, $extraTitle);

        $spreadsheet->setActiveSheetIndex(0);

        // Filename
        $nameParts = ['Dashboard_Audit'];
        if ($category) {
            $nameParts[] = $category->name;
        }
        if ($entityLabel) {
            $nameParts[] = $entityLabel;
        }
        if ($statusFileTag) {
            $nameParts[] = $statusFileTag;
        }
        $nameParts[] = $periodFileTag;
        $filename = $this->safeFilename(implode('_', $nameParts)) . '.xlsx';

        $path = tempnam(sys_get_temp_dir(), 'iams_dash_');
        $xlsxPath = $path . '.xlsx';
        @unlink($path);

        $writer = new Xlsx($spreadsheet);
        $writer->setIncludeCharts(true);
        $writer->save($xlsxPath);

        return response()
            ->download($xlsxPath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    // =========================================================================
    // SHEET 1: DASHBOARD (KPI CARDS + NATIVE EXCEL CHARTS + SUMMARY TABLES)
    // =========================================================================

    private function buildDashboardSheet(
        Worksheet $sheet,
        Collection $findings,
        int $auditCount,
        string $filterSubtitle
    ): void {
        $sheet->setShowGridlines(false);
        $sheet->getSheetView()->setZoomScale(85);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);

        // 11-column balanced grid (B..F left = 89, G gutter = 2.8, H..L right = 85) with margins A & M
        $colWidths = [
            'A' => 2.5,
            'B' => 29,
            'C' => 21,
            'D' => 10,
            'E' => 17,
            'F' => 16,
            'G' => 2.8,
            'H' => 29,
            'I' => 13,
            'J' => 13,
            'K' => 16,
            'L' => 17,
            'M' => 2.5,
        ];
        foreach ($colWidths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // Compute KPI & breakdown numbers
        $totalFindings = $findings->count();
        $totalLoss = (float) $findings->sum('loss_amount');
        $totalSurplus = (float) $findings->sum('surplus_amount');

        $openCount = $findings->where('status', Finding::STATUS_OPEN)->count();
        $inProgressCount = $findings->where('status', Finding::STATUS_IN_PROGRESS)->count();
        $waitingVerifyCount = $findings->where('status', Finding::STATUS_WAITING_VERIFICATION)->count();
        $verifiedCount = $findings->where('status', Finding::STATUS_VERIFIED)->count();
        $closedCount = $findings->where('status', Finding::STATUS_CLOSED)->count();
        $closingRate = $totalFindings > 0 ? ($closedCount / $totalFindings) : 0;

        $today = now()->startOfDay();
        $overdueOpenCount = 0;
        $closedOnTime = 0;
        $closedOverdue = 0;
        foreach ($findings as $f) {
            if ($f->status === Finding::STATUS_CLOSED) {
                if ($f->isWithoutDeadline() || !$f->actionPlan?->deadline) {
                    $closedOnTime++;
                } else {
                    $dl = Carbon::parse($f->actionPlan->deadline)->startOfDay();
                    $upd = Carbon::parse($f->updated_at)->startOfDay();
                    if ($upd->lte($dl)) {
                        $closedOnTime++;
                    } else {
                        $closedOverdue++;
                    }
                }
            } elseif (!$f->isWithoutDeadline() && $f->actionPlan?->deadline) {
                if (Carbon::parse($f->actionPlan->deadline)->startOfDay()->lt($today)) {
                    $overdueOpenCount++;
                }
            }
        }

        // Severity breakdown (non-zero entries first so chart excludes 0% clutter while table keeps all rows)
        $sevRaw = [
            ['label' => 'Major',      'count' => $findings->filter(fn ($f) => in_array($f->severity, ['MAJOR', 'CRITICAL'], true))->count(), 'color' => 'DC2626'],
            ['label' => 'Medium',     'count' => $findings->filter(fn ($f) => $f->severity === 'MEDIUM')->count(), 'color' => 'D97706'],
            ['label' => 'Minor',      'count' => $findings->filter(fn ($f) => in_array($f->severity, ['MINOR', 'OBSERVATION'], true))->count(), 'color' => '059669'],
            ['label' => 'Continuous', 'count' => $findings->filter(fn ($f) => $f->severity === 'CONTINUOUS')->count(), 'color' => '7C3AED'],
            ['label' => 'Kesesuaian', 'count' => $findings->filter(fn ($f) => $f->severity === 'KESESUAIAN')->count(), 'color' => '0284C7'],
        ];
        $sevNonZero = array_values(array_filter($sevRaw, fn ($x) => $x['count'] > 0));
        $sevZero = array_values(array_filter($sevRaw, fn ($x) => $x['count'] === 0));
        $sevItems = array_merge($sevNonZero, $sevZero);

        // Status breakdown (non-zero entries first so donut never draws colliding 0% labels)
        $statusRaw = [
            ['label' => 'Open',           'count' => $openCount,          'color' => 'DC2626'],
            ['label' => 'In Progress',    'count' => $inProgressCount,    'color' => 'D97706'],
            ['label' => 'Waiting Verify', 'count' => $waitingVerifyCount, 'color' => '2563EB'],
            ['label' => 'Verified',       'count' => $verifiedCount,      'color' => '6366F1'],
            ['label' => 'Closed',         'count' => $closedCount,        'color' => '059669'],
        ];
        $statusNonZero = array_values(array_filter($statusRaw, fn ($x) => $x['count'] > 0));
        $statusZero = array_values(array_filter($statusRaw, fn ($x) => $x['count'] === 0));
        $statusItems = array_merge($statusNonZero, $statusZero);

        // Business Entity breakdown
        $entityRows = $findings
            ->groupBy(function (Finding $f) {
                $ent = trim((string) ($f->audit?->store?->business_entity ?? ''));
                return $ent !== '' ? $ent : 'Belum Diisi';
            })
            ->map(function (Collection $items, string $name) {
                $open = $items->where('status', Finding::STATUS_OPEN)->count();
                $closed = $items->where('status', Finding::STATUS_CLOSED)->count();
                $progress = $items->count() - $open - $closed;
                return [
                    'name'     => $name,
                    'total'    => $items->count(),
                    'open'     => $open,
                    'progress' => $progress,
                    'closed'   => $closed,
                ];
            })
            ->sortBy([['total', 'desc'], ['name', 'asc']])
            ->values();

        // Top Stores by NBH
        $storeRows = $findings
            ->groupBy(fn (Finding $f) => $f->audit?->store_id ?? 0)
            ->map(function (Collection $items) {
                $store = $items->first()->audit?->store;
                return [
                    'name'    => $store?->name ?? '—',
                    'entity'  => trim((string) ($store?->business_entity ?? '')) ?: 'Belum Diisi',
                    'count'   => $items->count(),
                    'loss'    => (float) $items->sum('loss_amount'),
                    'surplus' => (float) $items->sum('surplus_amount'),
                ];
            })
            ->sortBy([['loss', 'desc'], ['count', 'desc']])
            ->take(10)
            ->values();

        // Category breakdown
        $categoryRows = $findings
            ->groupBy(fn (Finding $f) => $f->category?->name ?? $f->audit?->category?->name ?? 'Lainnya')
            ->map(function (Collection $items, string $name) {
                return [
                    'name'   => $name,
                    'total'  => $items->count(),
                    'open'   => $items->where('status', Finding::STATUS_OPEN)->count(),
                    'closed' => $items->where('status', Finding::STATUS_CLOSED)->count(),
                    'loss'   => (float) $items->sum('loss_amount'),
                ];
            })
            ->sortByDesc('total')
            ->values();

        // Calculate bottom extent so canvas backdrop covers entire dashboard cleanly
        $entityTableStart = 45;
        $entityTableEnd = $entityTableStart + max(1, $entityRows->count()); // +1 total row if non-empty
        $catTableStart = $entityTableEnd + 4;
        $catTableEnd = $catTableStart + max(1, $categoryRows->count()) + 1;
        $storeTableEnd = 45 + max(1, $storeRows->count()) + 1;
        $maxRow = max($catTableEnd, $storeTableEnd) + 2;

        // Soft page canvas backdrop
        $sheet->getStyle("A1:M{$maxRow}")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF' . self::SLATE_BG);

        // -----------------------------------------------------------------
        // 1. HEADER BANNER (Rows 2-3)
        // -----------------------------------------------------------------
        $sheet->getRowDimension(1)->setRowHeight(10);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(19);
        $sheet->getRowDimension(4)->setRowHeight(12);

        $sheet->mergeCells('B2:F2');
        $sheet->setCellValue('B2', 'LAPORAN & REKAPITULASI AUDIT RETAIL');
        $sheet->getStyle('B2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('B3:F3');
        $sheet->setCellValue('B3', $filterSubtitle);
        $sheet->getStyle('B3')->applyFromArray([
            'font' => ['size' => 9.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('H2:L2');
        $sheet->setCellValue('H2', 'IAMS — Internal Audit Management System');
        $sheet->getStyle('H2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF1E3A8A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('H3:L3');
        $sheet->setCellValue('H3', 'Dicetak: ' . now()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB');
        $sheet->getStyle('H3')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getStyle('B3:L3')->applyFromArray([
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF1E3A8A']],
            ],
        ]);

        // -----------------------------------------------------------------
        // 2. SIX BALANCED KPI SUMMARY CARDS (Rows 5-7, 3 Left + Gutter + 3 Right)
        // -----------------------------------------------------------------
        $sheet->getRowDimension(5)->setRowHeight(18);
        $sheet->getRowDimension(6)->setRowHeight(26);
        $sheet->getRowDimension(7)->setRowHeight(18);
        $sheet->getRowDimension(8)->setRowHeight(12);

        $progressTotal = $inProgressCount + $waitingVerifyCount + $verifiedCount;
        $kpiCards = [
            ['B', 'B', 'TOTAL NBH', $totalLoss, $this->rupiahExcelFormat($totalLoss), 'Nilai Barang Hilang', 'FF' . self::TEXT_DARK],
            ['C', 'D', 'TOTAL NBL', $totalSurplus, $this->rupiahExcelFormat($totalSurplus), 'Nilai Barang Lebih', 'FF' . self::TEXT_DARK],
            ['E', 'F', 'TOTAL TEMUAN', $totalFindings, '#,##0', "{$openCount} open · {$progressTotal} progress", 'FF' . self::TEXT_DARK],
            ['H', 'H', 'TINGKAT CLOSED', $closingRate, '0%', "{$closedOnTime} on time · {$closedOverdue} overdue", 'FF059669'],
            ['I', 'J', 'TEMUAN OPEN', $openCount, '#,##0', $overdueOpenCount > 0 ? "{$overdueOpenCount} lewat deadline" : 'Tidak ada overdue', $overdueOpenCount > 0 ? 'FFDC2626' : 'FF' . self::TEXT_DARK],
            ['K', 'L', 'JUMLAH AUDIT', $auditCount, '#,##0', $entityRows->count() . ' badan usaha', 'FF1D4ED8'],
        ];

        foreach ($kpiCards as [$c1, $c2, $label, $val, $numFmt, $sub, $valColor]) {
            if ($c1 !== $c2) {
                $sheet->mergeCells("{$c1}5:{$c2}5");
                $sheet->mergeCells("{$c1}6:{$c2}6");
                $sheet->mergeCells("{$c1}7:{$c2}7");
            }

            $sheet->setCellValue("{$c1}5", $label);
            $sheet->setCellValue("{$c1}6", $val);
            $sheet->setCellValue("{$c1}7", $sub);

            $this->styleCardBox($sheet, "{$c1}5:{$c2}7");

            $sheet->getStyle("{$c1}5")->applyFromArray([
                'font' => ['bold' => true, 'size' => 8.5, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
                'alignment' => ['vertical' => Alignment::VERTICAL_BOTTOM, 'indent' => 1],
            ]);
            $sheet->getStyle("{$c1}6")->applyFromArray([
                'font' => ['bold' => true, 'size' => 13.5, 'color' => ['argb' => $valColor]],
                'numberFormat' => ['formatCode' => $numFmt],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
            ]);
            $sheet->getStyle("{$c1}7")->applyFromArray([
                'font' => ['size' => 8.5, 'color' => ['argb' => 'FF94A3B8']],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'indent' => 1],
            ]);
        }

        // -----------------------------------------------------------------
        // 3. TWO DONUT CHART CARDS (Rows 9-24)
        //    Left (B9:F24): Severity Temuan   |   Gutter (G)   |   Right (H9:L24): Status Penyelesaian
        // -----------------------------------------------------------------
        $sheet->getRowDimension(9)->setRowHeight(24);
        for ($r = 10; $r <= 24; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(19);
        }
        $sheet->getRowDimension(25)->setRowHeight(12);

        // Left Card Shell: Severity Temuan
        $this->styleCardBox($sheet, 'B9:F24');
        $sheet->mergeCells('B9:E9');
        $sheet->setCellValue('B9', 'Severity Temuan');
        $sheet->setCellValue('F9', "{$totalFindings} total");
        $sheet->getStyle('B9')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('F9')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('B9:F9')->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF' . self::BORDER_LIGHT);

        // Severity mini table cleanly inside E11:F16 (Chart ends at left edge of E, zero overlap!)
        $sheet->setCellValue('E11', 'Severity');
        $sheet->setCellValue('F11', 'Jumlah');
        $this->styleMiniTableHeader($sheet, 'E11:F11');
        $sheet->getStyle('E11')->getAlignment()->setIndent(1);
        $sheet->getStyle('F11')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);

        $sevRow = 12;
        foreach ($sevItems as $item) {
            $sheet->setCellValue("E{$sevRow}", $item['label']);
            $sheet->setCellValue("F{$sevRow}", $item['count']);
            $this->styleMiniTableRow($sheet, "E{$sevRow}:F{$sevRow}");
            $sheet->getStyle("E{$sevRow}")->getAlignment()->setIndent(1);
            $sheet->getStyle("F{$sevRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("F{$sevRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sevRow++;
        }
        $sheet->setCellValue("E{$sevRow}", 'Total');
        $sheet->setCellValue("F{$sevRow}", "=SUM(F12:F" . ($sevRow - 1) . ')');
        $this->styleMiniTableTotal($sheet, "E{$sevRow}:F{$sevRow}");
        $sheet->getStyle("E{$sevRow}")->getAlignment()->setIndent(1);
        $sheet->getStyle("F{$sevRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
        $sheet->getStyle("F{$sevRow}")->getNumberFormat()->setFormatCode('#,##0');

        // Native Excel Doughnut Chart: Severity Temuan (strictly inside B10..D24, ends at left edge of E with 0 offset!)
        $sevChartCount = count($sevNonZero);
        if ($sevChartCount > 0) {
            $sevChartEndRow = 11 + $sevChartCount;
            $sevChart = $this->makeDoughnutChart(
                'chart_severity',
                "DASHBOARD!\$E\$12:\$E\${$sevChartEndRow}",
                "DASHBOARD!\$F\$12:\$F\${$sevChartEndRow}",
                $sevChartCount,
                array_column($sevNonZero, 'color'),
                'B10',
                'E24'
            );
            $sheet->addChart($sevChart);
        }

        // Right Card Shell: Status Penyelesaian
        $this->styleCardBox($sheet, 'H9:L24');
        $sheet->mergeCells('H9:K9');
        $sheet->setCellValue('H9', 'Status Penyelesaian');
        $sheet->setCellValue('L9', round($closingRate * 100) . '% selesai');
        $sheet->getStyle('H9')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('L9')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('H9:L9')->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF' . self::BORDER_LIGHT);

        // Status mini table cleanly inside K11:L17 (Chart ends at left edge of K, zero overlap!)
        $sheet->setCellValue('K11', 'Status');
        $sheet->setCellValue('L11', 'Jumlah');
        $this->styleMiniTableHeader($sheet, 'K11:L11');
        $sheet->getStyle('K11')->getAlignment()->setIndent(1);
        $sheet->getStyle('L11')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);

        $stRow = 12;
        foreach ($statusItems as $item) {
            $sheet->setCellValue("K{$stRow}", $item['label']);
            $sheet->setCellValue("L{$stRow}", $item['count']);
            $this->styleMiniTableRow($sheet, "K{$stRow}:L{$stRow}");
            $sheet->getStyle("K{$stRow}")->getAlignment()->setIndent(1);
            $sheet->getStyle("L{$stRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("L{$stRow}")->getNumberFormat()->setFormatCode('#,##0');
            $stRow++;
        }
        $sheet->setCellValue("K{$stRow}", 'Total');
        $sheet->setCellValue("L{$stRow}", "=SUM(L12:L" . ($stRow - 1) . ')');
        $this->styleMiniTableTotal($sheet, "K{$stRow}:L{$stRow}");
        $sheet->getStyle("K{$stRow}")->getAlignment()->setIndent(1);
        $sheet->getStyle("L{$stRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
        $sheet->getStyle("L{$stRow}")->getNumberFormat()->setFormatCode('#,##0');

        // Native Excel Doughnut Chart: Status Penyelesaian (only non-zero slices, strictly inside H10..J24!)
        $stChartCount = count($statusNonZero);
        if ($stChartCount > 0) {
            $stChartEndRow = 11 + $stChartCount;
            $statusChart = $this->makeDoughnutChart(
                'chart_status',
                "DASHBOARD!\$K\$12:\$K\${$stChartEndRow}",
                "DASHBOARD!\$L\$12:\$L\${$stChartEndRow}",
                $stChartCount,
                array_column($statusNonZero, 'color'),
                'H10',
                'K24'
            );
            $sheet->addChart($statusChart);
        }

        // -----------------------------------------------------------------
        // 4. FULL-WIDTH BAR CHART CARD: TEMUAN PER BADAN USAHA (Rows 26-41)
        // -----------------------------------------------------------------
        $sheet->getRowDimension(26)->setRowHeight(24);
        for ($r = 27; $r <= 41; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(19);
        }
        $sheet->getRowDimension(42)->setRowHeight(12);

        $this->styleCardBox($sheet, 'B26:L41');
        $sheet->mergeCells('B26:J26');
        $sheet->setCellValue('B26', 'Jumlah Temuan per Badan Usaha (Urutan Terbanyak)');
        $sheet->mergeCells('K26:L26');
        $sheet->setCellValue('K26', $entityRows->count() . ' badan usaha');
        $sheet->getStyle('B26')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('K26')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getStyle('B26:L26')->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF' . self::BORDER_LIGHT);

        // -----------------------------------------------------------------
        // 5. BOTTOM SUMMARY TABLES (Row 43+)
        //    Left (B43:F...): Top NBH per Cabang
        //    Gutter (G)
        //    Right (H43:L...): Rekap per Badan Usaha (powers Bar Chart!) + Rekap Kategori Audit
        // -----------------------------------------------------------------
        $sheet->getRowDimension(43)->setRowHeight(24);
        $sheet->getRowDimension(44)->setRowHeight(21);

        // Left: NBH per Cabang (Top 10)
        $sheet->mergeCells('B43:F43');
        $sheet->setCellValue('B43', 'NBH & NBL per Cabang (Top 10)');
        $sheet->getStyle('B43')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->setCellValue('B44', 'Cabang / Toko');
        $sheet->setCellValue('C44', 'Badan Usaha');
        $sheet->setCellValue('D44', 'Temuan');
        $sheet->setCellValue('E44', 'Total NBH');
        $sheet->setCellValue('F44', 'Total NBL');
        $this->styleMiniTableHeader($sheet, 'B44:F44');
        $sheet->getStyle('B44:C44')->getAlignment()->setIndent(1);
        $sheet->getStyle('D44:F44')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);

        $rStore = 45;
        $rowHeights = [];
        if ($storeRows->isEmpty()) {
            $sheet->mergeCells("B{$rStore}:F{$rStore}");
            $sheet->setCellValue("B{$rStore}", 'Belum ada data temuan.');
            $this->styleMiniTableRow($sheet, "B{$rStore}:F{$rStore}");
            $sheet->getStyle("B{$rStore}")->getAlignment()->setIndent(1);
            $rowHeights[$rStore] = 20;
            $rStore++;
        } else {
            foreach ($storeRows as $sr) {
                $sheet->setCellValue("B{$rStore}", $sr['name']);
                $sheet->setCellValue("C{$rStore}", $sr['entity']);
                $sheet->setCellValue("D{$rStore}", $sr['count']);
                $sheet->setCellValue("E{$rStore}", $sr['loss']);
                $sheet->setCellValue("F{$rStore}", $sr['surplus']);
                $this->styleMiniTableRow($sheet, "B{$rStore}:F{$rStore}");
                $sheet->getStyle("B{$rStore}:C{$rStore}")->getAlignment()->setWrapText(true)->setIndent(1);
                $sheet->getStyle("D{$rStore}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("D{$rStore}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("E{$rStore}:F{$rStore}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("E{$rStore}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($sr['loss']));
                $sheet->getStyle("F{$rStore}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($sr['surplus']));
                $lines = max($this->estimateLines($sr['name'], 26), $this->estimateLines($sr['entity'], 18));
                $rowHeights[$rStore] = max($rowHeights[$rStore] ?? 20, $lines * 14 + 6);
                $rStore++;
            }
            // Total row for Top 10 Cabang
            $sheet->mergeCells("B{$rStore}:C{$rStore}");
            $sheet->setCellValue("B{$rStore}", 'Total (Top 10 Cabang)');
            $sheet->setCellValue("D{$rStore}", "=SUM(D45:D" . ($rStore - 1) . ')');
            $sheet->setCellValue("E{$rStore}", "=SUM(E45:E" . ($rStore - 1) . ')');
            $sheet->setCellValue("F{$rStore}", "=SUM(F45:F" . ($rStore - 1) . ')');
            $this->styleMiniTableTotal($sheet, "B{$rStore}:F{$rStore}");
            $sheet->getStyle("B{$rStore}")->getAlignment()->setIndent(1);
            $sheet->getStyle("D{$rStore}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("D{$rStore}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("E{$rStore}:F{$rStore}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("E{$rStore}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($storeRows->sum('loss')));
            $sheet->getStyle("F{$rStore}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($storeRows->sum('surplus')));
            $rowHeights[$rStore] = max($rowHeights[$rStore] ?? 21, 21);
            $rStore++;
        }
        $this->styleCardBox($sheet, 'B43:F' . ($rStore - 1), false);

        // Right Top: Rekap per Badan Usaha
        $sheet->mergeCells('H43:L43');
        $sheet->setCellValue('H43', 'Rekap Temuan per Badan Usaha');
        $sheet->getStyle('H43')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->setCellValue('H44', 'Badan Usaha');
        $sheet->setCellValue('I44', 'Total');
        $sheet->setCellValue('J44', 'Open');
        $sheet->setCellValue('K44', 'Progress');
        $sheet->setCellValue('L44', 'Closed');
        $this->styleMiniTableHeader($sheet, 'H44:L44');
        $sheet->getStyle('H44')->getAlignment()->setIndent(1);
        $sheet->getStyle('I44:L44')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);

        $rEntStart = 45;
        $rEnt = $rEntStart;
        if ($entityRows->isEmpty()) {
            $sheet->mergeCells("H{$rEnt}:L{$rEnt}");
            $sheet->setCellValue("H{$rEnt}", 'Belum ada data badan usaha.');
            $this->styleMiniTableRow($sheet, "H{$rEnt}:L{$rEnt}");
            $sheet->getStyle("H{$rEnt}")->getAlignment()->setIndent(1);
            $rowHeights[$rEnt] = max($rowHeights[$rEnt] ?? 20, 20);
            $rEnt++;
            $rEntDataEnd = $rEntStart;
        } else {
            foreach ($entityRows as $er) {
                $sheet->setCellValue("H{$rEnt}", $er['name']);
                $sheet->setCellValue("I{$rEnt}", $er['total']);
                $sheet->setCellValue("J{$rEnt}", $er['open']);
                $sheet->setCellValue("K{$rEnt}", $er['progress']);
                $sheet->setCellValue("L{$rEnt}", $er['closed']);
                $this->styleMiniTableRow($sheet, "H{$rEnt}:L{$rEnt}");
                $sheet->getStyle("H{$rEnt}")->getAlignment()->setWrapText(true)->setIndent(1);
                $sheet->getStyle("I{$rEnt}:L{$rEnt}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("I{$rEnt}:L{$rEnt}")->getNumberFormat()->setFormatCode('#,##0');
                $lines = $this->estimateLines($er['name'], 26);
                $rowHeights[$rEnt] = max($rowHeights[$rEnt] ?? 20, $lines * 14 + 6);
                $rEnt++;
            }
            $rEntDataEnd = $rEnt - 1;

            // Total row for Badan Usaha
            $sheet->setCellValue("H{$rEnt}", 'Total');
            $sheet->setCellValue("I{$rEnt}", "=SUM(I{$rEntStart}:I{$rEntDataEnd})");
            $sheet->setCellValue("J{$rEnt}", "=SUM(J{$rEntStart}:J{$rEntDataEnd})");
            $sheet->setCellValue("K{$rEnt}", "=SUM(K{$rEntStart}:K{$rEntDataEnd})");
            $sheet->setCellValue("L{$rEnt}", "=SUM(L{$rEntStart}:L{$rEntDataEnd})");
            $this->styleMiniTableTotal($sheet, "H{$rEnt}:L{$rEnt}");
            $sheet->getStyle("H{$rEnt}")->getAlignment()->setIndent(1);
            $sheet->getStyle("I{$rEnt}:L{$rEnt}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("I{$rEnt}:L{$rEnt}")->getNumberFormat()->setFormatCode('#,##0');
            $rowHeights[$rEnt] = max($rowHeights[$rEnt] ?? 21, 21);
            $rEnt++;
        }
        $rEntBoxEnd = $rEnt - 1;
        $this->styleCardBox($sheet, "H43:L{$rEntBoxEnd}", false);

        // Attach the Native Excel Column Chart spanning FULL B27..L41 (ends at left edge of M, row 42, 0 offset!)
        if ($entityRows->isNotEmpty()) {
            $barChart = $this->makeColumnChart(
                'chart_entity',
                "DASHBOARD!\$H\${$rEntStart}:\$H\${$rEntDataEnd}",
                "DASHBOARD!\$I\${$rEntStart}:\$I\${$rEntDataEnd}",
                $entityRows->count(),
                'B27',
                'M42'
            );
            $sheet->addChart($barChart);
        }

        // Right Bottom: Rekap per Kategori Audit
        $rCatTitle = $rEntBoxEnd + 2;
        $rCatHead = $rCatTitle + 1;
        $rowHeights[$rCatTitle] = max($rowHeights[$rCatTitle] ?? 24, 24);
        $rowHeights[$rCatHead] = max($rowHeights[$rCatHead] ?? 21, 21);

        $sheet->mergeCells("H{$rCatTitle}:L{$rCatTitle}");
        $sheet->setCellValue("H{$rCatTitle}", 'Rekap per Kategori Audit');
        $sheet->getStyle("H{$rCatTitle}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->setCellValue("H{$rCatHead}", 'Kategori Audit');
        $sheet->setCellValue("I{$rCatHead}", 'Temuan');
        $sheet->setCellValue("J{$rCatHead}", 'Open');
        $sheet->setCellValue("K{$rCatHead}", 'Closed');
        $sheet->setCellValue("L{$rCatHead}", 'Total NBH');
        $this->styleMiniTableHeader($sheet, "H{$rCatHead}:L{$rCatHead}");
        $sheet->getStyle("H{$rCatHead}")->getAlignment()->setIndent(1);
        $sheet->getStyle("I{$rCatHead}:L{$rCatHead}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);

        $rCatStart = $rCatHead + 1;
        $rCat = $rCatStart;
        if ($categoryRows->isEmpty()) {
            $sheet->mergeCells("H{$rCat}:L{$rCat}");
            $sheet->setCellValue("H{$rCat}", 'Belum ada data kategori.');
            $this->styleMiniTableRow($sheet, "H{$rCat}:L{$rCat}");
            $sheet->getStyle("H{$rCat}")->getAlignment()->setIndent(1);
            $rowHeights[$rCat] = max($rowHeights[$rCat] ?? 20, 20);
            $rCat++;
        } else {
            foreach ($categoryRows as $cr) {
                $sheet->setCellValue("H{$rCat}", $cr['name']);
                $sheet->setCellValue("I{$rCat}", $cr['total']);
                $sheet->setCellValue("J{$rCat}", $cr['open']);
                $sheet->setCellValue("K{$rCat}", $cr['closed']);
                $sheet->setCellValue("L{$rCat}", $cr['loss']);
                $this->styleMiniTableRow($sheet, "H{$rCat}:L{$rCat}");
                $sheet->getStyle("H{$rCat}")->getAlignment()->setWrapText(true)->setIndent(1);
                $sheet->getStyle("I{$rCat}:K{$rCat}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("I{$rCat}:K{$rCat}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("L{$rCat}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("L{$rCat}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($cr['loss']));
                $lines = $this->estimateLines($cr['name'], 26);
                $rowHeights[$rCat] = max($rowHeights[$rCat] ?? 20, $lines * 14 + 6);
                $rCat++;
            }
            $rCatDataEnd = $rCat - 1;
            // Total row for Kategori Audit
            $sheet->setCellValue("H{$rCat}", 'Total');
            $sheet->setCellValue("I{$rCat}", "=SUM(I{$rCatStart}:I{$rCatDataEnd})");
            $sheet->setCellValue("J{$rCat}", "=SUM(J{$rCatStart}:J{$rCatDataEnd})");
            $sheet->setCellValue("K{$rCat}", "=SUM(K{$rCatStart}:K{$rCatDataEnd})");
            $sheet->setCellValue("L{$rCat}", "=SUM(L{$rCatStart}:L{$rCatDataEnd})");
            $this->styleMiniTableTotal($sheet, "H{$rCat}:L{$rCat}");
            $sheet->getStyle("H{$rCat}")->getAlignment()->setIndent(1);
            $sheet->getStyle("I{$rCat}:K{$rCat}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("I{$rCat}:K{$rCat}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("L{$rCat}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
            $sheet->getStyle("L{$rCat}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($categoryRows->sum('loss')));
            $rowHeights[$rCat] = max($rowHeights[$rCat] ?? 21, 21);
            $rCat++;
        }
        $this->styleCardBox($sheet, "H{$rCatTitle}:L" . ($rCat - 1), false);

        // Apply calculated unified row heights across Left & Right bottom tables
        foreach ($rowHeights as $r => $h) {
            $sheet->getRowDimension($r)->setRowHeight($h);
        }
    }

    // =========================================================================
    // SHEET 2: DATA TEMUAN (16-COLUMN OPERATIONAL TABLE)
    // =========================================================================

    private function buildDataSheet(
        Worksheet $sheet,
        Collection $findings,
        ?Carbon $start,
        ?Carbon $end,
        ?string $extraTitle
    ): void {
        $sheet->getSheetView()->setZoomScale(90);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);

        $widths = [6, 26, 13, 60, 22, 28, 42, 42, 36, 18, 13, 14, 22, 13, 14, 20];
        foreach ($widths as $i => $w) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        // Row 1: Title
        $title = 'REKAP TEMUAN AUDIT RETAIL';
        if ($extraTitle) {
            $title .= ' - ' . $extraTitle;
        }
        if ($start && $end) {
            $title .= "\n" . 'PERIODE ' . $start->format('d-m-Y') . ' S/D ' . $end->format('d-m-Y');
        } elseif ($start) {
            $title .= "\n" . 'PERIODE MULAI ' . $start->format('d-m-Y');
        } elseif ($end) {
            $title .= "\n" . 'PERIODE SAMPAI ' . $end->format('d-m-Y');
        } else {
            $title .= "\nSEMUA PERIODE";
        }

        $sheet->mergeCells('B1:H1');
        $sheet->setCellValue('B1', $title);
        $sheet->getRowDimension(1)->setRowHeight(44);
        $sheet->getStyle('B1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Ringkasan FINDING (B-C) & KATEGORI (E-F)
        $statusCounts = [self::STATUS_OPEN => 0, self::STATUS_PROGRESS => 0, self::STATUS_CLOSED => 0];
        foreach ($findings as $f) {
            $statusCounts[$this->statusLabel($f->status)]++;
        }
        $total = $findings->count();
        $severities = Finding::severityOptions();
        $severityCounts = [];
        foreach ($severities as $key => $opt) {
            $severityCounts[strtoupper($opt['label'])] = $findings->filter(fn ($f) => $this->normalizeSeverity($f->severity) === $key)->count();
        }

        $left = [
            ['FINDING', 'JUMLAH', 'head'],
            [self::STATUS_OPEN, $statusCounts[self::STATUS_OPEN], 'cell'],
            [self::STATUS_PROGRESS, $statusCounts[self::STATUS_PROGRESS], 'cell'],
            [self::STATUS_CLOSED, $statusCounts[self::STATUS_CLOSED], 'cell'],
            ['TOTAL TEMUAN', $total, 'cellBold'],
        ];
        $right = [['KATEGORI', 'JUMLAH', 'head']];
        foreach ($severityCounts as $label => $count) {
            $right[] = [$label, $count, 'cell'];
        }
        $right[] = ['PERSENTASE CLOSED', $total ? $statusCounts[self::STATUS_CLOSED] / $total : 0, 'pct'];
        $right[] = ['PERSENTASE OPEN', $total ? ($statusCounts[self::STATUS_OPEN] + $statusCounts[self::STATUS_PROGRESS]) / $total : 0, 'pct'];
        $right[] = ['PERSENTASE TOTAL', $total ? 1 : 0, 'pctBold'];

        $rowNo = 2;
        $lines = max(count($left), count($right));
        for ($i = 0; $i < $lines; $i++) {
            $sheet->getRowDimension($rowNo)->setRowHeight(19);
            if (isset($left[$i])) {
                [$lbl, $val, $kind] = $left[$i];
                $sheet->setCellValue("B{$rowNo}", $lbl);
                $sheet->setCellValue("C{$rowNo}", $val);
                $this->styleSummaryCells($sheet, "B{$rowNo}:C{$rowNo}", $kind);
            }
            if (isset($right[$i])) {
                [$lbl, $val, $kind] = $right[$i];
                $sheet->setCellValue("E{$rowNo}", $lbl);
                $sheet->setCellValue("F{$rowNo}", $val);
                $this->styleSummaryCells($sheet, "E{$rowNo}:F{$rowNo}", $kind);
                if (in_array($kind, ['pct', 'pctBold'], true)) {
                    $sheet->getStyle("F{$rowNo}")->getNumberFormat()->setFormatCode('0.0%');
                }
            }
            $rowNo++;
        }

        // Blank spacer row
        $sheet->getRowDimension($rowNo)->setRowHeight(10);
        $rowNo++;

        // Table Header Row
        $headerRow = $rowNo;
        $headers = [
            'NO', 'NAMA TOKO', 'TANGGAL', 'TEMUAN AUDIT', 'NOMINAL KERUGIAN', 'SOP/SE',
            'OPINI AUDITOR', 'REKOMENDASI PERBAIKAN', 'ACTION PLAN', 'PIC', 'DEADLINE',
            'STATUS', 'TIM', 'KATEGORI', 'TANGGAL SELESAI', 'STATUS PENYELESAIAN',
        ];
        foreach ($headers as $idx => $h) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}{$headerRow}", $h);
        }
        $sheet->getRowDimension($headerRow)->setRowHeight(34);
        $sheet->getStyle("A{$headerRow}:P{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF1E293B']]],
        ]);
        $sheet->freezePane('A' . ($headerRow + 1));

        $rowNo = $headerRow + 1;

        if ($findings->isEmpty()) {
            $sheet->setCellValue("D{$rowNo}", 'Tidak ada temuan pada filter ini.');
            return;
        }

        $no = 0;
        foreach ($findings->groupBy('audit_id') as $auditFindings) {
            $audit = $auditFindings->first()->audit;
            $no++;
            $groupStart = $rowNo;
            $first = true;

            $byCategory = $this->groupFindingsByTopic($auditFindings, $audit);
            foreach ($byCategory as $categoryName => $items) {
                if ($first) {
                    $sheet->setCellValue("A{$rowNo}", $no);
                    $sheet->setCellValue("B{$rowNo}", $audit->store?->name ?? '-');
                    if ($audit->audit_date) {
                        $sheet->setCellValue("C{$rowNo}", ExcelDate::PHPToExcel(Carbon::parse($audit->audit_date)->toDateTimeImmutable()));
                        $sheet->getStyle("C{$rowNo}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    }
                    $first = false;
                }
                $sheet->setCellValue("D{$rowNo}", $categoryName);
                $sheet->getRowDimension($rowNo)->setRowHeight(21);
                $sheet->getStyle("D{$rowNo}:P{$rowNo}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::TOPIC_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::TOPIC_BG]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true, 'indent' => 1],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                ]);
                $rowNo++;

                foreach ($items as $f) {
                    $status = $this->statusLabel($f->status);
                    $sheet->setCellValue("D{$rowNo}", $f->finding);

                    if ((float) $f->loss_amount > 0) {
                        $sheet->setCellValue("E{$rowNo}", (float) $f->loss_amount);
                        $sheet->getStyle("E{$rowNo}")->getNumberFormat()->setFormatCode($this->rupiahExcelFormat($f->loss_amount));
                    } elseif ((float) $f->surplus_amount > 0) {
                        $sheet->setCellValue("E{$rowNo}", 'NBL ' . \App\Models\Finding::formatRupiah($f->surplus_amount));
                    }

                    if ($f->sop) {
                        $sheet->setCellValue("F{$rowNo}", trim($f->sop->code . ' ' . $f->sop->title));
                    }
                    if (filled($f->auditor_opinion)) {
                        $sheet->setCellValue("G{$rowNo}", $f->auditor_opinion);
                    }
                    if (filled($f->recommendation)) {
                        $sheet->setCellValue("H{$rowNo}", $f->recommendation);
                    }
                    if (filled($f->actionPlan?->action_plan)) {
                        $sheet->setCellValue("I{$rowNo}", $f->actionPlan->action_plan);
                    }
                    if (filled($f->actionPlan?->pic)) {
                        $sheet->setCellValue("J{$rowNo}", $f->actionPlan->pic);
                    }
                    if ($f->actionPlan?->deadline) {
                        $sheet->setCellValue("K{$rowNo}", ExcelDate::PHPToExcel(Carbon::parse($f->actionPlan->deadline)->toDateTimeImmutable()));
                        $sheet->getStyle("K{$rowNo}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    }
                    $sheet->setCellValue("L{$rowNo}", $status);
                    $teams = $this->teamNames($audit);
                    if ($teams !== '' && $teams !== '-') {
                        $sheet->setCellValue("M{$rowNo}", $teams);
                    }
                    $sheet->setCellValue("N{$rowNo}", strtoupper($this->normalizeSeverity($f->severity)));
                    $closedDate = $f->closed_at ?? ($status === self::STATUS_CLOSED ? $f->updated_at : null);
                    if ($closedDate) {
                        $sheet->setCellValue("O{$rowNo}", ExcelDate::PHPToExcel(Carbon::parse($closedDate)->toDateTimeImmutable()));
                        $sheet->getStyle("O{$rowNo}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                    }
                    $sheet->setCellValue("P{$rowNo}", $this->completionLabel($f, $status));

                    // Estimate clean row height based on longest wrapped column
                    $maxLines = max(
                        1,
                        $this->estimateLines((string) $f->finding, 55),
                        $this->estimateLines((string) ($f->auditor_opinion ?? ''), 38),
                        $this->estimateLines((string) ($f->recommendation ?? ''), 38),
                        $this->estimateLines((string) ($f->actionPlan?->action_plan ?? ''), 33)
                    );
                    $sheet->getRowDimension($rowNo)->setRowHeight(max(20, min(160, $maxLines * 14.5 + 6)));

                    $sheet->getStyle("D{$rowNo}:P{$rowNo}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']],
                        'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
                    ]);
                    foreach (['E', 'F', 'J', 'K', 'L', 'M', 'N', 'O', 'P'] as $centerCol) {
                        $sheet->getStyle("{$centerCol}{$rowNo}")->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                            ->setVertical(Alignment::VERTICAL_CENTER);
                    }

                    // Status cell tint + harmonized text color
                    [$statusBg, $statusFg] = match ($status) {
                        self::STATUS_CLOSED   => ['FFD1FAE5', 'FF065F46'],
                        self::STATUS_PROGRESS => ['FFFEF3C7', 'FF92400E'],
                        default               => ['FFFEE2E2', 'FF991B1B'],
                    };
                    $sheet->getStyle("L{$rowNo}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => $statusFg]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $statusBg]],
                    ]);

                    // Severity cell tint + harmonized text color
                    $sevNorm = $this->normalizeSeverity($f->severity);
                    [$sevBg, $sevFg] = match ($sevNorm) {
                        Finding::SEVERITY_MAJOR      => ['FFFECDD3', 'FF991B1B'],
                        Finding::SEVERITY_MEDIUM     => ['FFFEF08A', 'FF854D0E'],
                        Finding::SEVERITY_CONTINUOUS => ['FFE9D5FF', 'FF5B21B6'],
                        Finding::SEVERITY_KESESUAIAN => ['FFE0F2FE', 'FF075985'],
                        default                      => ['FFDBEAFE', 'FF1E40AF'],
                    };
                    $sheet->getStyle("N{$rowNo}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9.5, 'color' => ['argb' => $sevFg]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $sevBg]],
                    ]);

                    $rowNo++;
                }
            }

            $groupEnd = $rowNo - 1;
            if ($groupEnd > $groupStart) {
                foreach (['A', 'B', 'C'] as $col) {
                    $sheet->mergeCells("{$col}{$groupStart}:{$col}{$groupEnd}");
                }
            }
            $sheet->getStyle("A{$groupStart}:C{$groupEnd}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
            ]);

            // Blank spacer row between audit groups (matches operational recap template)
            $sheet->getRowDimension($rowNo)->setRowHeight(10);
            $rowNo++;
        }
    }

    // =========================================================================
    // NATIVE EXCEL CHART BUILDERS
    // =========================================================================

    private function makeDoughnutChart(
        string $name,
        string $labelRange,
        string $valueRange,
        int $count,
        array $sliceHexColors,
        string $topLeft,
        string $bottomRight
    ): Chart {
        $xAxisTickValues = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $labelRange, null, $count),
        ];
        $dataSeriesValues = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $valueRange, null, $count, [], null, $sliceHexColors),
        ];

        $series = new DataSeries(
            DataSeries::TYPE_DONUTCHART,
            null,
            [0],
            [],
            $xAxisTickValues,
            $dataSeriesValues
        );

        $layout = new Layout();
        $layout->setShowPercent(true);
        $layout->setShowVal(false);

        $plotArea = new PlotArea($layout, [$series]);
        $legend = new Legend(Legend::POSITION_BOTTOM, null, false);

        $chart = new Chart($name, null, $legend, $plotArea);
        $chart->setTopLeftPosition($topLeft, 8, 6);
        $chart->setBottomRightPosition($bottomRight, 0, 0);
        $chart->setNoFill(true);
        $chart->setNoBorder(true);
        $chart->setAutoTitleDeleted(true);

        return $chart;
    }

    private function makeColumnChart(
        string $name,
        string $labelRange,
        string $valueRange,
        int $count,
        string $topLeft,
        string $bottomRight
    ): Chart {
        $seriesLabels = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, 'DASHBOARD!$I$44', null, 1),
        ];
        $xAxisTickValues = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $labelRange, null, $count),
        ];
        $dataSeriesValues = [
            new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $valueRange, null, $count, [], null, '2563EB'),
        ];

        $series = new DataSeries(
            DataSeries::TYPE_BARCHART,
            DataSeries::GROUPING_CLUSTERED,
            [0],
            $seriesLabels,
            $xAxisTickValues,
            $dataSeriesValues
        );
        $series->setPlotDirection(DataSeries::DIRECTION_COL);

        $layout = new Layout();
        $layout->setShowVal(true);

        $plotArea = new PlotArea($layout, [$series]);

        $chart = new Chart($name, null, null, $plotArea);
        $chart->setTopLeftPosition($topLeft, 8, 6);
        $chart->setBottomRightPosition($bottomRight, 0, 0);
        $chart->setNoFill(true);
        $chart->setNoBorder(true);
        $chart->setAutoTitleDeleted(true);

        return $chart;
    }

    // =========================================================================
    // STYLING & HELPERS
    // =========================================================================

    private function styleCardBox(Worksheet $sheet, string $range, bool $fillAll = true): void
    {
        $style = [
            'borders' => [
                'outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_SOFT]],
            ],
        ];
        if ($fillAll) {
            $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']];
        } else {
            // Ensure title row is clean white too
            $parts = explode(':', $range);
            $startRow = preg_replace('/\D/', '', $parts[0]);
            $startCol = preg_replace('/\d/', '', $parts[0]);
            $endCol = preg_replace('/\d/', '', $parts[1]);
            $sheet->getStyle("{$startCol}{$startRow}:{$endCol}{$startRow}")->getFill()
                ->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFFFFF');
        }
        $sheet->getStyle($range)->applyFromArray($style);
    }

    private function styleMiniTableHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 8.5, 'color' => ['argb' => 'FF475569']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'top'    => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_SOFT]],
            ],
        ]);
    }

    private function styleMiniTableRow(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['size' => 9, 'color' => ['argb' => 'FF1E293B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['argb' => 'FF' . self::BORDER_LIGHT]],
            ],
        ]);
    }

    private function styleMiniTableTotal(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['argb' => 'FF' . self::TEXT_DARK]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF8FAFC']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => [
                'top'    => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_SOFT]],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_SOFT]],
            ],
        ]);
    }

    private function styleSummaryCells(Worksheet $sheet, string $range, string $kind): void
    {
        $isHead = $kind === 'head';
        $isBold = in_array($kind, ['head', 'cellBold', 'pctBold'], true);

        $fill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFFFFFF']];
        if ($isHead) {
            $fill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::NAVY]];
        } elseif (in_array($kind, ['cellBold', 'pctBold'], true)) {
            $fill = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF' . self::SUMMARY_TOTAL_BG]];
        }

        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold'  => $isBold,
                'size'  => 9.5,
                'color' => ['argb' => $isHead ? 'FFFFFFFF' : 'FF' . self::TEXT_DARK],
            ],
            'fill'      => $fill,
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF' . self::BORDER_GRID]]],
        ]);
    }

    private function periodRange(?string $period): array
    {
        if (!$period || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return [null, null];
        }
        $start = Carbon::createFromFormat('Y-m-d', $period . '-01')->startOfDay();
        return [$start, $start->copy()->endOfMonth()];
    }

    private function monthLabel(Carbon $date, bool $forFile = false): string
    {
        $name = FindingRecapExcelService::MONTHS[(int) $date->format('n')];
        return ($forFile ? ucfirst(strtolower($name)) . '_' : $name . ' ') . $date->format('Y');
    }

    private function safeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]+/', '_', $name);
        return trim((string) $clean, '_') ?: 'Dashboard_Audit';
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            Finding::STATUS_CLOSED => self::STATUS_CLOSED,
            Finding::STATUS_OPEN, null => self::STATUS_OPEN,
            default => self::STATUS_PROGRESS,
        };
    }

    private function normalizeSeverity(?string $severity): string
    {
        return match ($severity) {
            'CRITICAL'    => Finding::SEVERITY_MAJOR,
            'OBSERVATION' => Finding::SEVERITY_MINOR,
            null          => Finding::SEVERITY_MINOR,
            default       => $severity,
        };
    }

    private function completionLabel(Finding $f, string $status): string
    {
        if ($status === self::STATUS_CLOSED) {
            return 'SELESAI';
        }
        if ($f->severity === Finding::SEVERITY_CONTINUOUS) {
            return 'MONITORING';
        }
        if ($f->severity === Finding::SEVERITY_KESESUAIAN) {
            return 'SESUAI';
        }
        $deadline = $f->actionPlan?->deadline;
        if (!$deadline) {
            return '-';
        }
        $deadline = Carbon::parse($deadline)->startOfDay();
        $days = (int) now()->startOfDay()->diffInDays($deadline, false);
        if ($days < 0) {
            return abs($days) . ' hari terlambat';
        }
        return $days === 0 ? 'Hari ini' : $days . ' hari lagi';
    }

    private function teamNames($audit): string
    {
        $names = collect([$audit->auditor?->name])
            ->merge($audit->auditors?->pluck('name') ?? [])
            ->filter()
            ->unique()
            ->values();

        return $names->isEmpty() ? '-' : $names->implode(', ');
    }

    private function groupFindingsByTopic(Collection $auditFindings, $audit): Collection
    {
        $topics = collect([$audit?->category?->finding_topics])
            ->merge($auditFindings->pluck('category.finding_topics'))
            ->filter()
            ->flatten(1)
            ->values()
            ->all();

        $configuredOrder = array_flip($topics);

        return $auditFindings
            ->groupBy(fn ($f) => filled($f->finding_topic) ? $f->finding_topic : ($f->category?->name ?? 'Lainnya'))
            ->sortBy(fn ($items, $label) => $configuredOrder[$label] ?? PHP_INT_MAX);
    }

    private function estimateLines(string $text, int $charsPerLine): int
    {
        $lines = 0;
        foreach (explode("\n", $text) as $part) {
            $lines += max(1, (int) ceil(mb_strlen($part) / max(1, $charsPerLine)));
        }
        return $lines;
    }

    private function rupiahExcelFormat(mixed $amount): string
    {
        return \App\Models\Finding::hasDecimalCents($amount) ? '"Rp "#,##0.00' : '"Rp "#,##0';
    }
}
