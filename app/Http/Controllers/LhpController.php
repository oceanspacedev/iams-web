<?php

namespace App\Http\Controllers;

use App\Services\LhpCompilerService;
use App\Services\LhpExcelExportService;
use App\Services\LhpPdfExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LhpController extends Controller
{
    public function __construct(
        private readonly LhpCompilerService $compiler,
        private readonly LhpExcelExportService $excelExporter,
        private readonly LhpPdfExportService $pdfExporter,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $this->compiler->parseFilters($request);
        $options = $this->compiler->pageOptions($request->user());
        $compiled = $this->compiler->compile($request->user(), $filters);

        return Inertia::render('Lhp/Index', [
            'filters'  => $filters,
            'options'  => $options,
            'compiled' => $compiled,
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$compiled, $overrides] = $this->prepareExport($request);

        return $this->excelExporter->export($compiled, $overrides);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        [$compiled, $overrides] = $this->prepareExport($request);

        return $this->pdfExporter->export($compiled, $overrides);
    }

    /**
     * @return array{0: array, 1: array}
     */
    private function prepareExport(Request $request): array
    {
        $filters = $this->compiler->parseFilters($request);
        $filters['should_compile'] = true;

        $compiled = $this->compiler->compile($request->user(), $filters);
        abort_if(!$compiled || !empty($compiled['empty']), 404, 'Data LHP tidak ditemukan untuk diekspor.');

        $overrides = [
            'document_number'    => trim((string) $request->query('document_number', '')),
            'conclusion'         => trim((string) $request->query('conclusion', '')),
            'auditor_sign'       => trim((string) $request->query('auditor_sign', '')),
            'reviewer_sign'      => trim((string) $request->query('reviewer_sign', '')),
            'auditee_sign'       => trim((string) $request->query('auditee_sign', '')),
            'auditee_signs'      => $request->query('auditee_signs'),
            'business_entity_id' => $request->query('business_entity_id'),
        ];

        return [$compiled, $overrides];
    }
}
