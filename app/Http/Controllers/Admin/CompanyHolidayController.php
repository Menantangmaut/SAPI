<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyHoliday;
use App\Models\CompanyHolidayAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CompanyHolidayController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.between' => 'Tahun tidak valid.',
            'date.date_format' => 'Format tanggal pencarian tidak valid.',
        ]);

        return view('admin.company-holidays.index', [
            'holidays' => CompanyHoliday::query()
                ->with('createdBy')
                ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('name', 'like', "%{$search}%"))
                ->when($filters['date'] ?? null, fn ($query, string $date) => $query->whereDate('holiday_date', $date))
                ->when($filters['month'] ?? null, fn ($query, int $month) => $query->whereMonth('holiday_date', $month))
                ->when($filters['year'] ?? null, fn ($query, int $year) => $query->whereYear('holiday_date', $year))
                ->orderBy('holiday_date')
                ->paginate(15)
                ->withQueryString(),
            'filters' => $filters,
            'auditLogs' => CompanyHolidayAuditLog::query()
                ->with('administrator')
                ->latest('created_at')
                ->paginate(15, ['*'], 'audit_page'),
        ]);
    }

    public function create(): View
    {
        return view('admin.company-holidays.form', ['holiday' => new CompanyHoliday]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedData($request);
        DB::transaction(function () use ($validated, $request): void {
            $holiday = CompanyHoliday::query()->create([
                ...collect($validated)->except('reason')->all(),
                'created_by_user_id' => $request->user()->id,
            ]);
            $this->recordAudit($holiday, $request, 'created', null, $this->snapshot($holiday), $validated['reason']);
        });

        return redirect()->route('admin.company-holidays.index')->with('status', 'Hari libur berhasil ditambahkan.');
    }

    public function edit(CompanyHoliday $companyHoliday): View
    {
        return view('admin.company-holidays.form', ['holiday' => $companyHoliday]);
    }

    public function update(Request $request, CompanyHoliday $companyHoliday): RedirectResponse
    {
        $validated = $this->validatedData($request, $companyHoliday);
        DB::transaction(function () use ($companyHoliday, $validated, $request): void {
            $before = $this->snapshot($companyHoliday);
            $companyHoliday->update(collect($validated)->except('reason')->all());
            $this->recordAudit($companyHoliday, $request, 'updated', $before, $this->snapshot($companyHoliday), $validated['reason']);
        });

        return redirect()->route('admin.company-holidays.index')->with('status', 'Hari libur berhasil diperbarui.');
    }

    public function destroy(Request $request, CompanyHoliday $companyHoliday): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan perubahan wajib diisi.',
            'reason.min' => 'Alasan perubahan minimal 10 karakter.',
            'reason.max' => 'Alasan perubahan maksimal 1.000 karakter.',
        ]);
        DB::transaction(function () use ($companyHoliday, $request, $validated): void {
            $before = $this->snapshot($companyHoliday);
            $this->recordAudit($companyHoliday, $request, 'deleted', $before, null, $validated['reason']);
            $companyHoliday->delete();
        });

        return redirect()->route('admin.company-holidays.index')->with('status', 'Hari libur berhasil dihapus.');
    }

    /** @return array{holiday_date: string, name: string, type: string, description?: ?string} */
    private function validatedData(Request $request, ?CompanyHoliday $holiday = null): array
    {
        $validated = $request->validate([
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['national', 'company'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'holiday_date.required' => 'Tanggal hari libur wajib diisi.',
            'holiday_date.date_format' => 'Tanggal hari libur tidak valid.',
            'holiday_date.unique' => 'Sudah ada hari libur yang terdaftar pada tanggal tersebut.',
            'name.required' => 'Nama hari libur wajib diisi.',
            'name.max' => 'Nama hari libur maksimal 150 karakter.',
            'type.required' => 'Jenis hari libur wajib dipilih.',
            'type.in' => 'Jenis hari libur tidak valid.',
            'description.max' => 'Keterangan maksimal 1.000 karakter.',
            'reason.required' => 'Alasan perubahan wajib diisi.',
            'reason.min' => 'Alasan perubahan minimal 10 karakter.',
            'reason.max' => 'Alasan perubahan maksimal 1.000 karakter.',
        ]);

        $duplicateDate = CompanyHoliday::query()
            ->whereDate('holiday_date', $validated['holiday_date'])
            ->when($holiday !== null, fn ($query) => $query->whereKeyNot($holiday->id))
            ->exists();

        if ($duplicateDate) {
            throw ValidationException::withMessages([
                'holiday_date' => 'Sudah ada hari libur yang terdaftar pada tanggal tersebut.',
            ]);
        }

        return $validated;
    }

    /** @return array{holiday_date: string, name: string, type: string, description: ?string} */
    private function snapshot(CompanyHoliday $holiday): array
    {
        return [
            'holiday_date' => $holiday->holiday_date->toDateString(),
            'name' => $holiday->name,
            'type' => $holiday->type,
            'description' => $holiday->description,
        ];
    }

    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    private function recordAudit(CompanyHoliday $holiday, Request $request, string $action, ?array $before, ?array $after, string $reason): void
    {
        CompanyHolidayAuditLog::query()->create([
            'company_holiday_id' => $holiday->id,
            'administrator_user_id' => $request->user()->id,
            'holiday_date' => $after['holiday_date'] ?? $before['holiday_date'],
            'action' => $action,
            'before_data' => $before,
            'after_data' => $after,
            'reason' => $reason,
        ]);
    }
}
