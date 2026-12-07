<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\IsolatesLaravelStorage;
use Tests\Support\SyntheticReferenceWorkbook;
use Tests\TestCase;
use Throwable;

class SyntheticReferenceWorkbookSafetyTest extends TestCase
{
    use IsolatesLaravelStorage;

    protected function setUp(): void
    {
        try {
            $this->prepareIsolatedStorageEnvironment();
            parent::setUp();
            $this->configureIsolatedFilesystem();
        } catch (Throwable $exception) {
            $this->cleanupIsolatedStorage();

            throw $exception;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->cleanupIsolatedStorage();
        }
    }

    public function test_existing_synthetic_sentinel_survives_failed_fixture_setup_and_cleanup(): void
    {
        $fixturePath = Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH);
        $fixtureDirectory = dirname($fixturePath);

        if (! is_dir($fixtureDirectory)) {
            mkdir($fixtureDirectory, 0700, true);
        }

        $sentinelBytes = 'synthetic pre-existing fixture sentinel';
        file_put_contents($fixturePath, $sentinelBytes, LOCK_EX);
        $sentinelHash = hash_file('sha256', $fixturePath);
        $setupException = null;

        try {
            try {
                $this->createOwnedSyntheticWorkbook($fixturePath);
            } catch (\RuntimeException $exception) {
                $setupException = $exception;
            }

            $this->assertInstanceOf(\RuntimeException::class, $setupException);
            $this->assertSame($sentinelHash, hash_file('sha256', $fixturePath));
            $this->assertSame($sentinelBytes, file_get_contents($fixturePath));
            $this->assertFalse($this->cleanupOwnedFixturePath($fixturePath));

            $this->cleanupIsolatedStorage();

            $this->assertFileExists($fixturePath);
            $this->assertSame($sentinelHash, hash_file('sha256', $fixturePath));
        } finally {
            if (is_file($fixturePath)) {
                unlink($fixturePath);
            }

            $this->cleanupOwnedStorageRoot();
        }
    }

    public function test_fixture_cleanup_rejects_paths_outside_the_owned_test_directory(): void
    {
        $outsidePath = base_path('test-run-temp/safety-sentinel-'.bin2hex(random_bytes(12)).'.txt');
        $sentinelBytes = 'synthetic outside-root sentinel';

        try {
            file_put_contents($outsidePath, $sentinelBytes, LOCK_EX);

            $this->assertPathOutsideProtectedStorage($outsidePath);
            $this->assertFalse($this->cleanupOwnedFixturePath($outsidePath));
            $this->assertFileExists($outsidePath);
            $this->assertSame($sentinelBytes, file_get_contents($outsidePath));
        } finally {
            if (is_file($outsidePath)) {
                unlink($outsidePath);
            }
        }
    }

    public function test_phpunit_environment_and_filesystem_are_isolated(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('', env('DB_URL'));
        $this->assertSame('127.0.0.1', env('DB_HOST'));
        $this->assertSame('1', env('DB_PORT'));
        $this->assertSame('', env('DB_PASSWORD'));
        $this->assertSame('', env('REDIS_URL'));
        $this->assertSame('1', env('REDIS_PORT'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('null', config('broadcasting.default'));
        $this->assertSame('local', config('filesystems.default'));
        $this->assertSame(32, strlen((string) base64_decode(substr((string) config('app.key'), 7), true)));
        $this->assertSame($this->ownedTestStorageRoot, storage_path());
        $this->assertSame($this->ownedTestStorageRoot, $_ENV['LARAVEL_STORAGE_PATH']);
        $this->assertIsolatedStorageRoot();
    }
}
