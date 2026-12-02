<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardAnalyticsService;
use App\Services\DashboardExcelExportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardAnalyticsService $analytics): Response
    {
        return Inertia::render('Admin/Dashboard', $analytics->dashboardPayload($request));
    }

    public function export(
        Request $request,
        DashboardAnalyticsService $analytics,
        DashboardExcelExportService $excel
    ): BinaryFileResponse {
        $filters = $analytics->parseFilters($request);

        return $excel->export($filters, $analytics);
    }
}
