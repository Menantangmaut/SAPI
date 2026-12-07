<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\CompanyWorkSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkScheduleController extends Controller
{
    private const WEEKDAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public function index(): View
    {
        $activeSchedule = CompanyWorkSchedule::query()
            ->whereDate('effective_from', '<=', now(config('app.timezone'))->toDateString())
            ->latest('effective_from')
            ->first();
        $latestSchedule = CompanyWorkSchedule::query()->latest('effective_from')->first();
        $nextEffectiveDate = now(config('app.timezone'))->addDay()->startOfDay();

        if ($latestSchedule !== null && $latestSchedule->effective_from->greaterThanOrEqualTo($nextEffectiveDate)) {
            $nextEffectiveDate = $latestSchedule->effective_from->addDay();
        }

        return view('admin.work-schedules.index', [
            'activeSchedule' => $activeSchedule,
            'schedules' => CompanyWorkSchedule::query()->with('createdBy')->latest('effective_from')->paginate(15),
            'weekdays' => self::WEEKDAYS,
            'nextEffectiveDate' => $nextEffectiveDate->toDateString(),
            'cutoffTime' => CompanySetting::getValue('attendance_check_in_time', '08:30'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'work_days' => ['required', 'array', 'min:1', 'max:7'],
            'work_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
        ], [
            'effective_from.required' => 'Tanggal efektif wajib diisi.',
            'effective_from.date_format' => 'Tanggal efektif tidak valid.',
            'effective_from.after_or_equal' => 'Jadwal baru hanya dapat berlaku mulai hari ini atau tanggal mendatang.',
            'work_days.required' => 'Pilih minimal satu hari kerja.',
            'work_days.min' => 'Pilih minimal satu hari kerja.',
            'work_days.*.integer' => 'Hari kerja tidak valid.',
            'work_days.*.between' => 'Hari kerja tidak valid.',
            'work_days.*.distinct' => 'Hari kerja tidak boleh dipilih lebih dari sekali.',
        ]);

        $latestSchedule = CompanyWorkSchedule::query()->latest('effective_from')->first();

        if (CompanyWorkSchedule::query()->whereDate('effective_from', $validated['effective_from'])->exists()) {
            throw ValidationException::withMessages([
                'effective_from' => 'Sudah ada versi jadwal pada tanggal tersebut.',
            ]);
        }

        if ($latestSchedule !== null && $validated['effective_from'] <= $latestSchedule->effective_from->toDateString()) {
            throw ValidationException::withMessages([
                'effective_from' => 'Tanggal efektif harus setelah versi jadwal terakhir agar jadwal historis tetap utuh.',
            ]);
        }

        CompanyWorkSchedule::query()->create([
            'effective_from' => $validated['effective_from'],
            'work_days' => array_values(array_unique(array_map('intval', $validated['work_days']))),
            'created_by_user_id' => $request->user()->id,
        ]);

        return redirect()->route('admin.work-schedules.index')->with('status', 'Versi jadwal baru berhasil disimpan.');
    }
}
