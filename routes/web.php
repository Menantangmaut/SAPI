<?php

use App\Http\Controllers\Admin\AhpConfigurationController;
use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AttendanceReportController;
use App\Http\Controllers\Admin\AttendanceSummaryImportController;
use App\Http\Controllers\Admin\CompanyHolidayController;
use App\Http\Controllers\Admin\EmployeeAccountController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeRankingController;
use App\Http\Controllers\Admin\MonthlyAttendanceSummaryExportController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\WorkScheduleController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employee\AttendanceController as EmployeeAttendanceController;
use App\Http\Controllers\Employee\PasswordController;
use App\Http\Controllers\Employee\ProfileController;
use App\Http\Controllers\WorkCalendarController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', function () {
        return auth()->user()->role === 'administrator'
            ? redirect()->route('admin.dashboard')
            : redirect()->route('employee.dashboard');
    })->name('dashboard');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::prefix('admin')->name('admin.')->middleware('role:administrator')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'administrator'])->name('dashboard');
        Route::get('/pemeringkatan', [EmployeeRankingController::class, 'index'])->name('rankings.index');
        Route::post('/pemeringkatan/hitung', [EmployeeRankingController::class, 'store'])->name('rankings.store');
        Route::get('/pemeringkatan/{run}/pegawai/{detail}', [EmployeeRankingController::class, 'employeeDetail'])->name('rankings.employee-detail');
        Route::get('/pemeringkatan/{run}', [EmployeeRankingController::class, 'show'])->name('rankings.show');
        Route::get('/pengaturan-ahp', [AhpConfigurationController::class, 'index'])->name('ahp.configuration');
        Route::post('/pengaturan-ahp', [AhpConfigurationController::class, 'store'])->name('ahp.configuration.store');
        Route::get('/jadwal-kerja', [WorkScheduleController::class, 'index'])->name('work-schedules.index');
        Route::post('/jadwal-kerja', [WorkScheduleController::class, 'store'])->name('work-schedules.store');
        Route::resource('hari-libur', CompanyHolidayController::class)
            ->except('show')
            ->parameters(['hari-libur' => 'companyHoliday'])
            ->names('company-holidays');
        Route::get('/kalender-kerja', [WorkCalendarController::class, 'administrator'])->name('work-calendar');
        Route::get('/pengaturan', [SystemSettingController::class, 'edit'])->name('settings.edit');
        Route::put('/pengaturan', [SystemSettingController::class, 'update'])->name('settings.update');
        Route::get('/laporan-presensi', [AttendanceReportController::class, 'index'])->name('reports.attendances.index');
        Route::get('/laporan-presensi/ekspor', [AttendanceReportController::class, 'export'])->name('reports.attendances.export');
        Route::get('/rekap-absensi', [AttendanceSummaryImportController::class, 'index'])->name('attendance-summaries.index');
        Route::get('/rekap-absensi/export', [MonthlyAttendanceSummaryExportController::class, 'export'])->name('attendance-summaries.export');
        Route::get('/rekap-absensi/import', [AttendanceSummaryImportController::class, 'create'])->name('attendance-summaries.imports.create');
        Route::post('/rekap-absensi/import', [AttendanceSummaryImportController::class, 'store'])->name('attendance-summaries.imports.store');
        Route::get('/rekap-absensi/manual', [AttendanceSummaryImportController::class, 'createManual'])->name('attendance-summaries.manual.create');
        Route::post('/rekap-absensi/manual', [AttendanceSummaryImportController::class, 'storeManual'])->name('attendance-summaries.manual.store');
        Route::get('/rekap-absensi/import/{import}', [AttendanceSummaryImportController::class, 'show'])->name('attendance-summaries.imports.show');
        Route::put('/rekap-absensi/import/{import}/mapping', [AttendanceSummaryImportController::class, 'map'])->name('attendance-summaries.imports.map');
        Route::post('/rekap-absensi/import/{import}/confirm', [AttendanceSummaryImportController::class, 'confirm'])->name('attendance-summaries.imports.confirm');
        Route::resource('employees', EmployeeController::class)->except('destroy');
        Route::patch('/employees/{employee}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status');
        Route::get('/akun-pegawai', [EmployeeAccountController::class, 'index'])->name('employee-accounts.index');
        Route::post('/akun-pegawai/provision', [EmployeeAccountController::class, 'provision'])->name('employee-accounts.provision');
        Route::post('/akun-pegawai/credentials/download', [EmployeeAccountController::class, 'downloadCredentials'])->name('employee-accounts.credentials.download');
        Route::post('/akun-pegawai/activate', [EmployeeAccountController::class, 'activate'])->name('employee-accounts.activate');
        Route::post('/akun-pegawai/reset-password', [EmployeeAccountController::class, 'resetPassword'])->name('employee-accounts.reset-password');
        Route::post('/akun-pegawai/map-historical', [EmployeeAccountController::class, 'mapHistorical'])->name('employee-accounts.map-historical');
        Route::get('/presensi', [AdminAttendanceController::class, 'index'])->name('attendances.index');
        Route::get('/presensi/{attendance}', [AdminAttendanceController::class, 'show'])->name('attendances.show');
        Route::get('/presensi/{attendance}/edit', [AdminAttendanceController::class, 'edit'])->name('attendances.edit');
        Route::put('/presensi/{attendance}', [AdminAttendanceController::class, 'update'])->name('attendances.update');
    });

    Route::prefix('pegawai')->name('employee.')->middleware('role:pegawai')->group(function (): void {
        Route::get('/ganti-password', [PasswordController::class, 'edit'])->name('password.edit');
        Route::put('/ganti-password', [PasswordController::class, 'update'])->name('password.update');

        Route::middleware('password.changed')->group(function (): void {
            Route::get('/dashboard', [DashboardController::class, 'employee'])->name('dashboard');
            Route::get('/kalender-kerja', [WorkCalendarController::class, 'employee'])->name('work-calendar');
            Route::get('/presensi', [EmployeeAttendanceController::class, 'show'])->name('attendance.show');
            Route::post('/presensi', [EmployeeAttendanceController::class, 'store'])->name('attendance.store');
            Route::get('/riwayat-presensi', [EmployeeAttendanceController::class, 'history'])->name('attendance.history');
            Route::get('/profil', [ProfileController::class, 'show'])->name('profile.show');
            Route::get('/profil/edit', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
        });
    });
});
