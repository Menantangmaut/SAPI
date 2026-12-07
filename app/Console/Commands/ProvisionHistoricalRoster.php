<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\EmployeeRosterProvisioningService;
use App\Services\HistoricalSummaryMappingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

#[Signature('sapi:provision-historical-roster')]
#[Description('Provision employee accounts from the historical workbook and map exact-code summaries')]
class ProvisionHistoricalRoster extends Command
{
    public function handle(
        EmployeeRosterProvisioningService $provisioning,
        HistoricalSummaryMappingService $mapping,
    ): int {
        $administrator = User::query()
            ->where('role', UserRole::Administrator->value)
            ->orderBy('id')
            ->first();

        if ($administrator === null) {
            $this->components->error('Akun administrator tidak ditemukan. Tidak ada data yang diubah.');

            return self::FAILURE;
        }

        $queuedCredentialsKey = 'employee-provisioning:credentials:'.$administrator->id;

        if (Cache::has($queuedCredentialsKey)) {
            $this->components->error('Kredensial hasil provisioning sebelumnya masih menunggu admin. Buka menu Akun Pegawai sebelum menjalankan ulang.');

            return self::FAILURE;
        }

        $result = $provisioning->provision($administrator);

        if ($result['credentials'] !== []) {
            Cache::put(
                $queuedCredentialsKey,
                Crypt::encryptString(json_encode($result['credentials'], JSON_THROW_ON_ERROR)),
                now()->addDay(),
            );
        }

        $mappingResult = $mapping->mapExactCodes($administrator);

        $this->components->info("Akun baru dibuat: {$result['created']}; akun yang sudah ada: {$result['existing']}.");
        $this->components->info("Rekap dipetakan dengan kode exact: {$mappingResult['mapped']}.");

        if ($mappingResult['unmapped_codes'] !== [] || $mappingResult['conflicts'] !== []) {
            $this->components->warn('Kode atau periode yang tidak cocok/berkonflik dibiarkan untuk tinjauan manual.');
        }

        if ($result['credentials'] !== []) {
            $this->components->info('Kredensial terenkripsi sementara menunggu administrator pada menu Akun Pegawai. Password tidak dicetak ke terminal.');
        }

        return self::SUCCESS;
    }
}
