<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class SystemSettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'companyName' => CompanySetting::getValue('company_name', config('app.name', 'SAPI')),
            'logoPath' => CompanySetting::getValue('company_logo_path'),
            'cutoffTime' => CompanySetting::getValue('attendance_check_in_time', '08:30'),
            'timezone' => 'Asia/Jakarta',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'attendance_check_in_time' => ['required', 'date_format:H:i'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'company_name.required' => 'Nama perusahaan wajib diisi.',
            'company_name.max' => 'Nama perusahaan maksimal 255 karakter.',
            'attendance_check_in_time.required' => 'Jam masuk standar wajib diisi.',
            'attendance_check_in_time.date_format' => 'Jam masuk harus menggunakan format HH:MM.',
            'logo.image' => 'Logo harus berupa gambar yang valid.',
            'logo.mimes' => 'Logo hanya boleh berformat PNG, JPG, atau WEBP.',
            'logo.extensions' => 'Ekstensi logo harus PNG, JPG, JPEG, atau WEBP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
        ]);

        $oldLogoPath = CompanySetting::getValue('company_logo_path');
        $newLogoPath = $request->file('logo')?->storePublicly('company', 'public');

        try {
            DB::transaction(function () use ($validated, $newLogoPath): void {
                foreach ([
                    'company_name' => $validated['company_name'],
                    'attendance_check_in_time' => $validated['attendance_check_in_time'],
                ] as $key => $value) {
                    CompanySetting::query()->updateOrCreate(['setting_key' => $key], ['value' => $value]);
                }

                if ($newLogoPath !== null) {
                    CompanySetting::query()->updateOrCreate(['setting_key' => 'company_logo_path'], ['value' => $newLogoPath]);
                }
            });
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('public')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($newLogoPath !== null && $oldLogoPath !== null && $oldLogoPath !== $newLogoPath) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return redirect()->route('admin.settings.edit')->with('status', 'Pengaturan sistem berhasil diperbarui.');
    }
}
