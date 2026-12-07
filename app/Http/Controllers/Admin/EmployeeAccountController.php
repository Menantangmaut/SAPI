<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\EmployeeAccountAuditLog;
use App\Models\User;
use App\Services\EmployeeRosterProvisioningService;
use App\Services\HistoricalSummaryMappingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeAccountController extends Controller
{
    public function index(Request $request, EmployeeRosterProvisioningService $provisioning): View|Response
    {
        $queuedCredentials = Cache::pull('employee-provisioning:credentials:'.$request->user()->id);

        if (is_string($queuedCredentials)) {
            $credentials = json_decode(Crypt::decryptString($queuedCredentials), true, flags: JSON_THROW_ON_ERROR);
            $token = $this->storeCredentials($request, $credentials);

            return response()->view('admin.employee-accounts.credentials', [
                'credentials' => $credentials,
                'createdCount' => count($credentials),
                'existingCount' => 0,
                'credentialToken' => $token,
            ])->header('Cache-Control', 'no-store, private');
        }

        return view('admin.employee-accounts.index', [
            'roster' => collect($provisioning->roster()),
            'employees' => User::query()
                ->where('role', UserRole::Employee->value)
                ->with(['employeeProfile.department'])
                ->withCount('monthlyAttendanceSummaries')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function provision(Request $request, EmployeeRosterProvisioningService $provisioning): Response|RedirectResponse
    {
        $result = $provisioning->provision($request->user());

        if ($result['credentials'] === []) {
            return redirect()->route('admin.employee-accounts.index')
                ->with('status', "Tidak ada akun baru. {$result['existing']} akun dengan kode terdaftar sudah dipertahankan.");
        }

        $token = $this->storeCredentials($request, $result['credentials']);

        return response()->view('admin.employee-accounts.credentials', [
            'credentials' => $result['credentials'],
            'createdCount' => $result['created'],
            'existingCount' => $result['existing'],
            'credentialToken' => $token,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function downloadCredentials(Request $request): StreamedResponse|RedirectResponse
    {
        $validated = $request->validate(['credential_token' => ['required', 'string', 'size:64']]);
        $tokenHash = hash('sha256', $validated['credential_token']);
        $expectedTokenHash = $request->session()->get('employee_credential_batch');

        if (! is_string($expectedTokenHash) || ! hash_equals($expectedTokenHash, $tokenHash)
            || ! Cache::add('employee-credentials-consumed:'.$tokenHash, true, now()->addMinutes(10))) {
            return redirect()->route('admin.employee-accounts.index')
                ->withErrors(['credentials' => 'Kredensial ini sudah diambil atau tidak lagi tersedia.']);
        }

        $encryptedCredentials = Cache::pull('employee-credentials:'.$tokenHash);
        $request->session()->forget('employee_credential_batch');

        if (! is_string($encryptedCredentials)) {
            return redirect()->route('admin.employee-accounts.index')
                ->withErrors(['credentials' => 'Kredensial sudah kedaluwarsa atau telah diambil.']);
        }

        $credentials = json_decode(Crypt::decryptString($encryptedCredentials), true, flags: JSON_THROW_ON_ERROR);

        return response()->streamDownload(function () use ($credentials): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Kode Pegawai', 'Nama', 'Password Sementara']);

            foreach ($credentials as $credential) {
                fputcsv($output, [
                    $credential['employee_number'],
                    $this->safeCsvCell($credential['name']),
                    $this->safeCsvCell($credential['temporary_password']),
                ]);
            }

            fclose($output);
        }, 'kredensial-pegawai-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function activate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);
        $employees = User::query()
            ->where('role', UserRole::Employee->value)
            ->whereIn('id', $validated['user_ids'])
            ->get();

        if ($employees->count() !== count($validated['user_ids'])) {
            return back()->withErrors(['user_ids' => 'Pilihan memuat akun yang bukan pegawai atau tidak tersedia.']);
        }

        DB::transaction(function () use ($employees, $request): void {
            foreach ($employees as $employee) {
                if ($employee->is_active) {
                    continue;
                }

                $employee->update(['is_active' => true, 'activated_at' => now()]);
                EmployeeAccountAuditLog::query()->create([
                    'user_id' => $employee->id,
                    'administrator_user_id' => $request->user()->id,
                    'action' => 'account_activated',
                    'details' => ['employee_number' => $employee->employeeProfile?->employee_number],
                ]);
            }
        });

        return redirect()->route('admin.employee-accounts.index')->with('status', 'Akun yang dipilih berhasil diaktifkan.');
    }

    public function resetPassword(Request $request): Response|RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $employee = User::query()->where('role', UserRole::Employee->value)->find($validated['user_id']);

        if ($employee === null) {
            return back()->withErrors(['user_id' => 'Akun pegawai tidak ditemukan.']);
        }

        $temporaryPassword = $this->temporaryPassword();

        DB::transaction(function () use ($employee, $temporaryPassword, $request): void {
            $employee->update(['password' => $temporaryPassword, 'must_change_password' => true]);
            EmployeeAccountAuditLog::query()->create([
                'user_id' => $employee->id,
                'administrator_user_id' => $request->user()->id,
                'action' => 'password_reset',
                'details' => ['must_change_password' => true],
            ]);
        });

        $credential = [[
            'employee_number' => $employee->employeeProfile?->employee_number,
            'name' => $employee->name,
            'temporary_password' => $temporaryPassword,
        ]];
        $token = $this->storeCredentials($request, $credential);

        return response()->view('admin.employee-accounts.credentials', [
            'credentials' => $credential,
            'createdCount' => 0,
            'existingCount' => 0,
            'credentialToken' => $token,
            'isPasswordReset' => true,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function mapHistorical(Request $request, HistoricalSummaryMappingService $mapping): RedirectResponse
    {
        $request->validate(['confirm_mapping' => ['required', 'accepted']]);
        $result = $mapping->mapExactCodes($request->user());
        $message = $result['mapped'].' rekap dipetakan dengan kode pegawai yang sama persis.';

        if ($result['unmapped_codes'] !== [] || $result['conflicts'] !== []) {
            $message .= ' Perlu tinjauan manual: '.count($result['unmapped_codes']).' kode tidak cocok, '.count($result['conflicts']).' konflik periode.';
        }

        return redirect()->route('admin.employee-accounts.index')
            ->with('status', $message)
            ->with('mapping_review', [...$result['unmapped_codes'], ...$result['conflicts']]);
    }

    /** @param array<int, array<string, string>> $credentials */
    private function storeCredentials(Request $request, array $credentials): string
    {
        $token = Str::random(64);
        $tokenHash = hash('sha256', $token);
        $request->session()->put('employee_credential_batch', $tokenHash);
        Cache::put(
            'employee-credentials:'.$tokenHash,
            Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)),
            now()->addMinutes(10),
        );

        return $token;
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function temporaryPassword(): string
    {
        do {
            $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        } while (preg_match('/[a-z]/', $password) !== 1
            || preg_match('/[A-Z]/', $password) !== 1
            || preg_match('/[0-9]/', $password) !== 1);

        return $password;
    }
}
