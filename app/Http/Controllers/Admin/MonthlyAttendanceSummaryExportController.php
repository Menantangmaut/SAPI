<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PrivateWorkbookException;
use App\Http\Controllers\Controller;
use App\Models\MonthlyAttendanceSummary;
use App\Services\MonthlyAttendanceSummaryXlsxExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyAttendanceSummaryExportController extends Controller
{
    public function export(Request $request, MonthlyAttendanceSummaryXlsxExportService $exporter): StreamedResponse|RedirectResponse
    {
        $filters = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ], [
            'month.required' => 'Pilih bulan untuk ekspor.',
            'month.between' => 'Bulan harus antara Januari dan Desember.',
            'year.required' => 'Pilih tahun untuk ekspor.',
            'year.between' => 'Tahun harus antara 2000 dan 2100.',
        ]);
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $summaries = MonthlyAttendanceSummary::query()
            ->where('month', $month)
            ->where('year', $year)
            ->orderBy('employee_number_source')
            ->orderBy('id')
            ->get();

        if ($summaries->isEmpty()) {
            return redirect()->route('admin.attendance-summaries.index', [
                'month' => $month,
                'year' => $year,
            ])->with('error', sprintf('Belum ada rekap absensi untuk %s %d.', Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F'), $year));
        }

        try {
            $workbook = $exporter->createWorkbook($month, $year, $summaries);
        } catch (PrivateWorkbookException $exception) {
            return redirect()->route('admin.attendance-summaries.index', [
                'month' => $month,
                'year' => $year,
            ])->with('error', $exception->getMessage());
        }
        $monthName = Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F');
        $filename = 'Rekap_Absensi_'.$monthName.'_'.$year.'.xlsx';

        return response()->streamDownload(function () use ($workbook): void {
            try {
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
