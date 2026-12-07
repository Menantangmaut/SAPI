<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\MonthlyAttendanceSummary;
use App\Models\User;
use App\Services\MonthlyAttendanceSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MonthlyAttendanceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_separate_historical_statistics_and_keeps_unknown_values_unavailable(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 9, 'year' => 2026, 'sick_count' => 2, 'late_count' => 3, 'late_minutes' => null,
            'half_day_leave_count' => 0.5,
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard', ['historical_month' => 9, 'historical_year' => 2026]))
            ->assertOk()->assertSee('Ringkasan Rekap Historis')->assertSee('Tidak tersedia di workbook')
            ->assertViewHas('historicalSummary', fn (array $stats): bool => $stats['employee_count'] === 1
                && $stats['metrics']['late_minutes']['value'] === null
                && $stats['metrics']['present']['available'] === false);
    }

    public function test_historical_report_uses_snapshots_and_does_not_show_daily_attendances(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        $summary = MonthlyAttendanceSummary::factory()->create([
            'month' => 9, 'year' => 2026, 'employee_number_source' => '0071 DS0004',
            'employee_name_snapshot' => 'Snapshot Historis', 'late_minutes' => 0,
        ]);
        $this->actingAs($admin)->get(route('admin.reports.attendances.index', [
            'source' => 'historical', 'month' => 9, 'year' => 2026,
        ]))->assertOk()->assertSee('Snapshot Historis')->assertSee('0071 DS0004')
            ->assertSee('Rekap historis bulanan')->assertViewHas('historicalSummaries', fn ($rows): bool => $rows->total() === 1);

        $this->assertNull($summary->fresh()->user_id);
        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_historical_month_without_year_defaults_to_current_year_in_table_and_export(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 12, 'year' => 2025, 'employee_number_source' => 'SRC-OLD',
            'employee_name_snapshot' => 'Baris Tahun Lalu',
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 12, 'year' => 2026, 'employee_number_source' => 'SRC-CURRENT',
            'employee_name_snapshot' => 'Baris Tahun Berjalan',
        ]);

        $query = ['source' => 'historical', 'month' => 12];
        $this->actingAs($admin)->get(route('admin.reports.attendances.index', $query))
            ->assertOk()
            ->assertSee('Desember 2026')
            ->assertSee('Baris Tahun Berjalan')
            ->assertDontSee('Baris Tahun Lalu')
            ->assertViewHas('filters', fn (array $filters): bool => $filters['year'] === 2026)
            ->assertViewHas('historicalSummaries', fn ($rows): bool => $rows->total() === 1);

        $export = $this->actingAs($admin)
            ->get(route('admin.reports.attendances.export', $query))
            ->assertOk()
            ->assertDownload('rekap_historis_2026-12.csv');

        $this->assertStringContainsString('Baris Tahun Berjalan', $export->streamedContent());
        $this->assertStringNotContainsString('Baris Tahun Lalu', $export->streamedContent());
    }

    public function test_historical_year_without_month_displays_all_months_in_that_year(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 1, 'year' => 2025, 'employee_name_snapshot' => 'Baris Januari',
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 12, 'year' => 2025, 'employee_number_source' => 'SRC-DEC',
            'employee_name_snapshot' => 'Baris Desember',
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 12, 'year' => 2024, 'employee_number_source' => 'SRC-PREVIOUS',
            'employee_name_snapshot' => 'Baris Tahun Lalu',
        ]);

        $this->actingAs($admin)->get(route('admin.reports.attendances.index', [
            'source' => 'historical', 'year' => 2025,
        ]))->assertOk()
            ->assertSee('Seluruh bulan tahun 2025')
            ->assertSee('Baris Januari')
            ->assertSee('Baris Desember')
            ->assertDontSee('Baris Tahun Lalu')
            ->assertViewHas('historicalSummaries', fn ($rows): bool => $rows->total() === 2);
    }

    public function test_daily_report_remains_scoped_to_attendances_when_historical_rows_exist(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        MonthlyAttendanceSummary::factory()->create([
            'month' => 9, 'year' => 2026, 'employee_name_snapshot' => 'Only Historical Row',
        ]);
        Attendance::factory()->create([
            'user_id' => $employee->id, 'attendance_date' => '2026-09-10',
        ]);

        $this->actingAs($admin)->get(route('admin.reports.attendances.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()->assertSee('Presensi Harian')->assertSee($employee->name)
            ->assertDontSee('Only Historical Row')->assertViewHas('attendances', fn ($rows): bool => $rows->total() === 1);
    }

    public function test_employee_only_sees_historical_rows_mapped_to_their_account(): void
    {
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $other = User::factory()->create(['role' => UserRole::Employee->value]);
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id, 'employee_name_snapshot' => 'Histori Saya', 'employee_number_source' => 'SRC-1',
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $other->id, 'employee_name_snapshot' => 'Histori Orang Lain', 'employee_number_source' => 'SRC-2',
        ]);
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => null, 'employee_name_snapshot' => 'Belum Terpetakan', 'employee_number_source' => 'SRC-3',
        ]);

        $this->actingAs($employee)->get(route('employee.dashboard'))
            ->assertOk()->assertSee('Histori Saya')->assertDontSee('Histori Orang Lain')->assertDontSee('Belum Terpetakan');
    }

    public function test_employee_management_displays_unmapped_source_identity_without_creating_an_account(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create([
            'employee_number_source' => 'SRC-42', 'employee_name_snapshot' => 'Snapshot Staff',
            'department_snapshot' => 'Penjualan', 'position_snapshot' => 'Sales', 'user_id' => null,
        ]);

        $this->actingAs($admin)->get(route('admin.employees.index'))
            ->assertOk()->assertSee('Identitas pegawai dari rekap historis')->assertSee('SRC-42')
            ->assertSee('Snapshot Staff')->assertSee('Belum Memiliki Akun SAPI');
        $this->assertSame(1, User::query()->count());
    }

    public function test_monthly_summary_filters_work_and_profile_changes_do_not_rewrite_snapshots(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        $summary = MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id, 'month' => 9, 'year' => 2026,
            'employee_name_snapshot' => 'Nama Saat Import', 'department_snapshot' => 'Divisi Historis',
        ]);
        $employee->employeeProfile()->create(['employee_number' => $summary->employee_number_source]);
        $newDepartment = Department::query()->create(['name' => 'Divisi Baru']);
        $employee->update(['name' => 'Nama Terbaru']);
        $employee->employeeProfile()->update(['department_id' => $newDepartment->id]);

        $this->actingAs($admin)->get(route('admin.attendance-summaries.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()->assertSee('Nama Saat Import')->assertSee('Divisi Historis')
            ->assertViewHas('summaries', fn ($rows): bool => $rows->total() === 1);
        $this->assertSame('Nama Saat Import', $summary->fresh()->employee_name_snapshot);
        $this->assertSame('Divisi Historis', $summary->fresh()->department_snapshot);
    }

    public function test_employee_detail_displays_mapped_history_using_workbook_snapshots(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        $employee = User::factory()->create(['role' => UserRole::Employee->value]);
        MonthlyAttendanceSummary::factory()->create([
            'user_id' => $employee->id, 'employee_name_snapshot' => 'Historical Name',
            'department_snapshot' => 'Historical Department', 'position_snapshot' => 'Historical Position',
        ]);

        $this->actingAs($admin)->get(route('admin.employees.show', $employee))
            ->assertOk()->assertSee('Riwayat rekap historis terpetakan')
            ->assertSee('Historical Name')->assertSee('Historical Department')->assertSee('Historical Position');
    }

    public function test_calendar_only_reports_month_level_historical_availability(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create(['month' => 9, 'year' => 2026]);

        $this->actingAs($admin)->get(route('admin.work-calendar', ['month' => 9, 'year' => 2026]))
            ->assertOk()->assertSee('Rekap historis tersedia:')->assertSee('1 baris')
            ->assertSee('tidak menetapkan status pada tanggal kalender');
    }

    public function test_ranking_page_warns_that_historical_rows_do_not_supply_ahp_criteria(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator->value]);
        MonthlyAttendanceSummary::factory()->create(['month' => 9, 'year' => 2026]);

        $this->actingAs($admin)->get(route('admin.rankings.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()->assertSee('Data Historis Belum Memenuhi Kriteria AHP')
            ->assertSee('Ranking tetap dihitung dari catatan presensi harian');
    }

    public function test_null_remains_distinct_from_explicit_zero_in_period_aggregates(): void
    {
        MonthlyAttendanceSummary::factory()->create(['month' => 9, 'year' => 2026, 'late_minutes' => 0]);
        MonthlyAttendanceSummary::factory()->create(['month' => 9, 'year' => 2026, 'employee_number_source' => 'OTHER', 'late_minutes' => null]);
        $statistics = app(MonthlyAttendanceSummaryService::class)->periodStatistics(2026, 9);

        $this->assertSame(1, $statistics['metrics']['late_minutes']['recorded']);
        $this->assertFalse($statistics['metrics']['late_minutes']['available']);
        $this->assertNull($statistics['metrics']['late_minutes']['value']);
        $this->assertSame(1, MonthlyAttendanceSummary::query()->whereNotNull('late_minutes')->count());
        $this->assertSame(0, Attendance::query()->count());
    }
}
