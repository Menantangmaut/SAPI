<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function administrator(): View
    {
        return view('dashboard.administrator', [
            'employeeCount' => User::query()->where('role', UserRole::Employee->value)->count(),
            'activeEmployeeCount' => User::query()->where('role', UserRole::Employee->value)->where('is_active', true)->count(),
        ]);
    }

    public function employee(): View
    {
        return view('dashboard.employee', [
            'employee' => auth()->user()->load('employeeProfile.department'),
        ]);
    }
}
