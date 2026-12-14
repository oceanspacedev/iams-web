<?php

namespace App\Services;

use App\Support\PublicAssetHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class LhpPdfExportService
{
    public function __construct(
        private readonly LhpCompilerService $compiler,
    ) {}

    public function export(array $compiled, array $overrides = [], bool $inline = false): Response
    {
        $resolved = $this->compiler->resolveExportData($compiled, $overrides);
        $entity = $resolved['entity'] ?? ($compiled['meta']['entity'] ?? null);
        $entityModel = $resolved['entity_model'] ?? null;

        $entityName = $entity['legal_name'] ?? $entity['name'] ?? 'INTERNAL AUDIT MANAGEMENT SYSTEM';
        $entityAddress = $entity['address'] ?? null;
        $entityPhone = $entity['phone'] ?? null;
        $logoDataUri = $entityModel?->logoDataUri() ?? PublicAssetHelper::dataUri($entity['logo_path'] ?? null);

        $pdf = Pdf::loadView('pdf.lhp', [
            'meta'           => $compiled['meta'],
            'summary'        => $compiled['summary'],
            'groups'         => $compiled['groups'] ?? [],
            'auditsIncluded' => $compiled['audits_included'] ?? [],
            'docNumber'      => $resolved['document_number'],
            'conclusion'     => $resolved['conclusion'],
            'auditorSign'    => $resolved['auditor_sign'],
            'reviewerSign'   => $resolved['reviewer_sign'],
            'auditeeSign'    => $resolved['auditee_sign'],
            'auditeeSigns'   => $resolved['auditee_signs'] ?? [['role' => 'Pimpinan Unit', 'name' => $resolved['auditee_sign']]],
            'entityName'     => $entityName,
            'entityAddress'  => $entityAddress,
            'entityPhone'    => $entityPhone,
            'logoDataUri'    => $logoDataUri,
        ])->setPaper('a4', 'landscape')
            ->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 95,
            $canvas->get_height() - 28,
            'Halaman {PAGE_NUM} / {PAGE_COUNT}',
            null,
            7.5,
            [0.42, 0.45, 0.50]
        );

        $filename = $this->compiler->exportFilename(
            $compiled['meta']['store']['name'] ?? 'Unit',
            $resolved['document_number'],
            'pdf'
        );

        return $inline
            ? $pdf->stream($filename)
            : $pdf->download($filename);
    }
}
