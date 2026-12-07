<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AhpWeightProfile;
use App\Services\AhpCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AhpConfigurationController extends Controller
{
    public function index(): View
    {
        return view('admin.ahp.configuration', [
            'latestProfile' => AhpWeightProfile::query()->with('createdBy')->latest('id')->first(),
            'profiles' => AhpWeightProfile::query()->with('createdBy')->latest('id')->paginate(10),
            'pairs' => [
                'C1_C2' => ['label' => 'Hadir dibanding On-Site', 'left' => 'Hadir', 'right' => 'On-Site'],
                'C1_C3' => ['label' => 'Hadir dibanding Sakit', 'left' => 'Hadir', 'right' => 'Sakit'],
                'C1_C4' => ['label' => 'Hadir dibanding Keterlambatan', 'left' => 'Hadir', 'right' => 'Keterlambatan'],
                'C2_C3' => ['label' => 'On-Site dibanding Sakit', 'left' => 'On-Site', 'right' => 'Sakit'],
                'C2_C4' => ['label' => 'On-Site dibanding Keterlambatan', 'left' => 'On-Site', 'right' => 'Keterlambatan'],
                'C3_C4' => ['label' => 'Sakit dibanding Keterlambatan', 'left' => 'Sakit', 'right' => 'Keterlambatan'],
            ],
            'saatyOptions' => $this->saatyOptions(),
        ]);
    }

    public function store(Request $request, AhpCalculationService $calculation): RedirectResponse
    {
        $pairKeys = implode(',', AhpCalculationService::PAIRS);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'judgments' => ['required', 'array:'.$pairKeys],
            ...array_fill_keys(
                array_map(fn (string $pair): string => 'judgments.'.$pair, AhpCalculationService::PAIRS),
                ['required', 'integer', 'between:-9,9', 'not_in:0'],
            ),
        ], [
            'name.required' => 'Nama konfigurasi wajib diisi.',
            'name.max' => 'Nama konfigurasi maksimal 120 karakter.',
            'judgments.required' => 'Enam perbandingan kriteria wajib diisi.',
            'judgments.array' => 'Struktur perbandingan kriteria tidak valid.',
            'integer' => 'Pilih nilai skala Saaty yang tersedia.',
            'between' => 'Nilai skala Saaty harus antara -9 sampai 9.',
            'not_in' => 'Nilai nol tidak tersedia pada skala Saaty.',
        ]);

        $judgments = array_map('intval', $validated['judgments']);

        try {
            $result = $calculation->calculate($judgments);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['judgments' => $exception->getMessage()]);
        }

        $profile = AhpWeightProfile::query()->create([
            'name' => $validated['name'],
            'pairwise_judgments' => $judgments,
            'comparison_matrix' => $result['comparison_matrix'],
            'normalized_matrix' => $result['normalized_matrix'],
            'priority_weights' => $result['priority_weights'],
            'lambda_max' => $result['lambda_max'],
            'consistency_index' => $result['consistency_index'],
            'random_index' => $result['random_index'],
            'consistency_ratio' => $result['consistency_ratio'],
            'iterations' => $result['iterations'],
            'is_consistent' => $result['is_consistent'],
            'created_by_user_id' => $request->user()->id,
        ]);

        $message = $profile->is_consistent
            ? 'Konfigurasi tersimpan. Matriks konsisten dan dapat digunakan untuk menghitung ranking.'
            : 'Konfigurasi tersimpan sebagai draft. CR lebih dari 0,10; tinjau kembali perbandingan sebelum menghitung ranking.';

        return redirect()->route('admin.ahp.configuration')->with('status', $message);
    }

    /** @return array<int, array{value: int, label: string}> */
    private function saatyOptions(): array
    {
        $options = [];

        for ($value = -9; $value <= 9; $value++) {
            if ($value === 0) {
                continue;
            }

            $magnitude = abs($value);
            $scaleLabel = match ($magnitude) {
                1 => 'Sama penting',
                2 => 'Nilai antara sama dan sedikit lebih penting',
                3 => 'Sedikit lebih penting',
                4 => 'Nilai antara 3 dan 5',
                5 => 'Lebih penting',
                6 => 'Nilai antara 5 dan 7',
                7 => 'Sangat lebih penting',
                8 => 'Nilai antara 7 dan 9',
                9 => 'Mutlak lebih penting',
            };
            $direction = $value > 0 ? 'Kriteria kiri lebih penting' : 'Kriteria kanan lebih penting';
            $displayValue = $value > 0 ? (string) $magnitude : '1/'.$magnitude;

            $options[] = ['value' => $value, 'label' => $displayValue.' — '.$scaleLabel.'; '.$direction];
        }

        return $options;
    }
}
