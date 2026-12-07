<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CompanyHoliday;
use App\Models\CompanyHolidayAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyHolidayAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_audit_reason_rejects_holiday_edit_without_changing_calendar_or_history(): void
    {
        $administrator = User::factory()->create(['role' => UserRole::Administrator->value]);
        $holiday = CompanyHoliday::factory()->create([
            'holiday_date' => '2026-12-25',
            'name' => 'Hari Libur Tersimpan',
            'created_by_user_id' => $administrator->id,
        ]);

        $this->actingAs($administrator)->put(route('admin.company-holidays.update', $holiday), [
            'holiday_date' => '2026-12-25',
            'name' => 'Hari Libur Berubah',
            'type' => 'company',
            'reason' => 'Pendek',
        ])->assertSessionHasErrors('reason');

        $this->assertSame('Hari Libur Tersimpan', $holiday->fresh()->name);
        $this->assertSame(0, CompanyHolidayAuditLog::query()->count());
    }
}
