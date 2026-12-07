<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AhpRankingDetail;
use App\Models\AhpRankingRun;
use App\Models\AhpWeightProfile;
use App\Services\MonthlyAttendanceSummaryService;
use App\Services\RankingGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeRankingController extends Controller
{
    public function index(Request $request, MonthlyAttendanceSummaryService $summaries): View
    {
        $today = now(config('app.timezone'));
        $filters = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.between' => 'Tahun tidak valid.',
        ]);
        $month = (int) ($filters['month'] ?? $today->month);
        $year = (int) ($filters['year'] ?? $today->year);
        $latestRun = AhpRankingRun::query()
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->with(['calculatedBy', 'weightProfile'])
            ->latest('calculated_at')
            ->first();

        if ($latestRun !== null) {
            $latestRun->setRelation('details', $latestRun->details()
                ->orderByRaw('rank_position IS NULL')
                ->orderBy('rank_position')
                ->orderBy('employee_number')
                ->get());
        }

        return view('admin.rankings.index', [
            'month' => $month,
            'year' => $year,
            'historicalSummaryCount' => $summaries->historicalCount($year, $month),
            'latestRun' => $latestRun,
            'runs' => AhpRankingRun::query()
                ->with('calculatedBy')
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->latest('calculated_at')
                ->paginate(10)
                ->withQueryString(),
            'latestProfile' => AhpWeightProfile::query()->latest('id')->first(),
        ]);
    }

    public function store(Request $request, RankingGenerationService $generation): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ], [
            'month.required' => 'Bulan penilaian wajib dipilih.',
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.required' => 'Tahun penilaian wajib dipilih.',
            'year.between' => 'Tahun tidak valid.',
        ]);

        $run = $generation->generate((int) $validated['month'], (int) $validated['year'], $request->user());

        return redirect()->route('admin.rankings.show', $run)
            ->with('status', 'Snapshot Peringkat Presensi Pegawai berhasil dibuat.');
    }

    public function show(AhpRankingRun $run): View
    {
        return view('admin.rankings.show', [
            'run' => $run->load(['weightProfile', 'calculatedBy']),
            'rankedDetails' => $run->details()
                ->where('status', 'ranked')
                ->orderBy('rank_position')
                ->orderBy('employee_number')
                ->get(),
            'excludedDetails' => $run->details()
                ->where('status', 'insufficient_data')
                ->orderBy('employee_number')
                ->get(),
        ]);
    }

    public function employeeDetail(AhpRankingRun $run, AhpRankingDetail $detail): View
    {
        $detail = $run->details()->whereKey($detail->id)->firstOrFail();

        return view('admin.rankings.detail', [
            'run' => $run->load('weightProfile'),
            'detail' => $detail,
        ]);
    }
}
