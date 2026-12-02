<?php

namespace App\Services;

use App\Models\AuditChecklist;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class AuditChecklistPdfExportService
{
    public function export(AuditChecklist $checklist): Response
    {
        $sections = is_array($checklist->responses) ? $checklist->responses : [];

        $pdf = Pdf::loadView('pdf.audit-checklist', [
            'checklist' => $checklist,
            'sections'  => $sections,
        ])->setPaper('a4', 'portrait')
            ->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 95,
            $canvas->get_height() - 26,
            'Halaman {PAGE_NUM} / {PAGE_COUNT}',
            null,
            7.5,
            [0.42, 0.45, 0.50]
        );

        $safeStore = Str::upper(Str::slug($checklist->store_code ?: $checklist->store_name, '_'));
        $safeDate = $checklist->check_date ? $checklist->check_date->format('Y-m-d') : date('Y-m-d');
        $filename = "FORM_CEKLIS_{$safeStore}_{$safeDate}.pdf";

        return $pdf->download($filename);
    }
}
