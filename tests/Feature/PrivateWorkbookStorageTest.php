<?php

namespace Tests\Feature;

use App\Exceptions\PrivateWorkbookException;
use App\Support\PrivateWorkbookStorage;
use Illuminate\Support\Facades\Storage;
use Tests\Support\IsolatesLaravelStorage;
use Tests\Support\SyntheticReferenceWorkbook;
use Tests\TestCase;
use Throwable;

class PrivateWorkbookStorageTest extends TestCase
{
    use IsolatesLaravelStorage;

    private string $configuredRoot;

    protected function setUp(): void
    {
        try {
            $this->prepareIsolatedStorageEnvironment();
            parent::setUp();
            $this->configureIsolatedFilesystem();

            $this->configuredRoot = storage_path('phase14-private-volume');
            if (! mkdir($this->configuredRoot, 0700) && ! is_dir($this->configuredRoot)) {
                throw new \RuntimeException('The isolated private test volume could not be created.');
            }

            config(['filesystems.disks.local.root' => $this->configuredRoot]);
            Storage::forgetDisk('local');
            config(['filesystems.private_workbooks.roster' => SyntheticReferenceWorkbook::ROSTER_PATH]);
            $fixturePath = Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH);
            SyntheticReferenceWorkbook::create($fixturePath);
            $this->registerOwnedFixtureFile($fixturePath);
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

    public function test_configured_private_root_is_used_and_workbook_is_not_on_public_disk(): void
    {
        $path = app(PrivateWorkbookStorage::class)->resolve(
            (string) config('filesystems.private_workbooks.roster'),
            'roster',
        );

        $this->assertSame(realpath(Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH)), $path);
        $this->assertStringStartsWith(realpath($this->configuredRoot).DIRECTORY_SEPARATOR, $path);
        $this->assertFalse(Storage::disk('public')->exists(SyntheticReferenceWorkbook::ROSTER_PATH));
        $this->assertNotSame(
            realpath(config('filesystems.disks.local.root')),
            realpath(config('filesystems.disks.public.root')),
        );
        $this->assertFalse(config('filesystems.disks.local.serve'));
    }

    public function test_absolute_or_parent_relative_paths_are_rejected_without_path_disclosure(): void
    {
        foreach ([
            '../outside.xlsx',
            '..\\outside.xlsx',
            'reference\\..\\..\\outside.xlsx',
            'C:/outside.xlsx',
            '/outside.xlsx',
        ] as $unsafePath) {
            try {
                app(PrivateWorkbookStorage::class)->resolve($unsafePath, 'roster');
                $this->fail('An unsafe workbook path must be rejected.');
            } catch (PrivateWorkbookException $exception) {
                $this->assertStringContainsString('konfigurasi path relatif yang tidak valid', $exception->getMessage());
                $this->assertStringNotContainsString($this->configuredRoot, $exception->getMessage());
            }
        }
    }

    public function test_private_storage_root_inside_public_web_root_is_rejected(): void
    {
        config(['filesystems.disks.local.root' => public_path()]);
        Storage::forgetDisk('local');

        try {
            app(PrivateWorkbookStorage::class)->resolve('not-present.xlsx', 'roster');
            $this->fail('A public directory must not be accepted as private storage.');
        } catch (PrivateWorkbookException $exception) {
            $this->assertStringContainsString('tidak boleh berada di dalam web root publik', $exception->getMessage());
            $this->assertStringNotContainsString(public_path(), $exception->getMessage());
        }
    }

    public function test_nonexistent_root_inside_public_web_root_is_rejected_before_creation(): void
    {
        $temporaryPublicRoot = storage_path('phase16-public-no-create');

        if (! is_dir($temporaryPublicRoot) && ! mkdir($temporaryPublicRoot, 0700, true) && ! is_dir($temporaryPublicRoot)) {
            $this->fail('The isolated public test root could not be created.');
        }

        $unsafeRoot = $temporaryPublicRoot.DIRECTORY_SEPARATOR.'not-created-private-workbooks';
        $this->assertDirectoryDoesNotExist($unsafeRoot);
        $originalPublicRoot = public_path();

        try {
            app()->usePublicPath($temporaryPublicRoot);
            config(['filesystems.disks.local.root' => $unsafeRoot]);
            Storage::forgetDisk('local');

            try {
                app(PrivateWorkbookStorage::class)->resolve('reference/not-created.xlsx', 'roster');
                $this->fail('A nonexistent root inside the public web root must be rejected before it is created.');
            } catch (PrivateWorkbookException $exception) {
                $this->assertStringContainsString('tidak boleh berada di dalam web root publik', $exception->getMessage());
            }
        } finally {
            app()->usePublicPath($originalPublicRoot);
        }

        $this->assertDirectoryDoesNotExist($unsafeRoot);
        $this->assertFileDoesNotExist($unsafeRoot.DIRECTORY_SEPARATOR.'reference'.DIRECTORY_SEPARATOR.'not-created.xlsx');
    }

    public function test_private_root_with_trailing_separator_is_resolved_normally(): void
    {
        config(['filesystems.disks.local.root' => rtrim($this->configuredRoot, '\\/').'/']);
        Storage::forgetDisk('local');

        $path = app(PrivateWorkbookStorage::class)->resolve(
            (string) config('filesystems.private_workbooks.roster'),
            'roster',
        );

        $this->assertSame(realpath(Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH)), $path);
    }

    public function test_public_backup_sibling_is_not_treated_as_inside_public_root(): void
    {
        $temporaryProjectRoot = storage_path('phase16-public-boundary');
        $temporaryPublicRoot = $temporaryProjectRoot.DIRECTORY_SEPARATOR.'public';
        $privateSibling = $temporaryProjectRoot.DIRECTORY_SEPARATOR.'public-backup';
        $fixturePath = $privateSibling.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, SyntheticReferenceWorkbook::ROSTER_PATH);

        foreach ([$temporaryPublicRoot, $privateSibling] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                $this->fail('The isolated path-boundary directories could not be created.');
            }
        }

        SyntheticReferenceWorkbook::create($fixturePath);
        $this->registerOwnedFixtureFile($fixturePath);

        $originalPublicRoot = public_path();

        try {
            app()->usePublicPath($temporaryPublicRoot);
            config(['filesystems.disks.local.root' => $privateSibling]);
            Storage::forgetDisk('local');

            $path = app(PrivateWorkbookStorage::class)->resolve(
                (string) config('filesystems.private_workbooks.roster'),
                'roster',
            );

            $this->assertSame(realpath($fixturePath), $path);
        } finally {
            app()->usePublicPath($originalPublicRoot);
        }
    }

    public function test_root_is_rejected_safely_when_public_canonical_path_cannot_be_determined(): void
    {
        $missingPublicRoot = storage_path('phase16-missing-public-root');
        $this->assertDirectoryDoesNotExist($missingPublicRoot);
        $this->assertFileExists(Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH));

        $originalPublicRoot = public_path();

        try {
            app()->usePublicPath($missingPublicRoot);

            try {
                app(PrivateWorkbookStorage::class)->resolve(
                    (string) config('filesystems.private_workbooks.roster'),
                    'roster',
                );
                $this->fail('The resolver must fail closed when it cannot canonicalize the public root.');
            } catch (PrivateWorkbookException $exception) {
                $this->assertStringContainsString('tidak dapat divalidasi dengan aman', $exception->getMessage());
                $this->assertStringNotContainsString($missingPublicRoot, $exception->getMessage());
            }
        } finally {
            app()->usePublicPath($originalPublicRoot);
        }

        $this->assertDirectoryDoesNotExist($missingPublicRoot);
    }

    public function test_missing_private_root_is_not_created_during_validation(): void
    {
        $missingRoot = storage_path('phase16-missing-private-root');
        $this->assertDirectoryDoesNotExist($missingRoot);
        config(['filesystems.disks.local.root' => $missingRoot]);
        Storage::forgetDisk('local');

        try {
            app(PrivateWorkbookStorage::class)->resolve('reference/not-created.xlsx', 'roster');
            $this->fail('A missing private root must not be created by validation.');
        } catch (PrivateWorkbookException $exception) {
            $this->assertStringContainsString('belum tersedia atau tidak dapat dibaca', $exception->getMessage());
            $this->assertStringNotContainsString($missingRoot, $exception->getMessage());
        }

        $this->assertDirectoryDoesNotExist($missingRoot);
    }

    public function test_private_storage_root_symlink_alias_inside_public_web_root_is_rejected(): void
    {
        $originalPublicRoot = public_path();
        $privateTarget = storage_path('phase16-private-target');
        $temporaryProjectRoot = storage_path('phase16-temporary-project');
        $temporaryPublicRoot = $temporaryProjectRoot.DIRECTORY_SEPARATOR.'public';
        $publicAlias = $temporaryPublicRoot.DIRECTORY_SEPARATOR.'private-workbooks';
        $fixturePath = $privateTarget.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, SyntheticReferenceWorkbook::ROSTER_PATH);

        foreach ([$privateTarget, $temporaryPublicRoot] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                $this->fail('The isolated symlink regression directories could not be created.');
            }
        }

        SyntheticReferenceWorkbook::create($fixturePath);
        $this->registerOwnedFixtureFile($fixturePath);

        $aliasType = $this->createDirectoryAlias($privateTarget, $publicAlias);

        try {
            app()->usePublicPath($temporaryPublicRoot);
            config(['filesystems.disks.local.root' => $publicAlias]);
            Storage::forgetDisk('local');

            $nonexistentPath = $publicAlias.DIRECTORY_SEPARATOR.'not-created.xlsx';
            $this->assertFileDoesNotExist($nonexistentPath);

            try {
                app(PrivateWorkbookStorage::class)->resolve(SyntheticReferenceWorkbook::ROSTER_PATH, 'roster');
                $this->fail('A private root reached through a public symlink alias must be rejected.');
            } catch (PrivateWorkbookException $exception) {
                $this->assertStringContainsString('tidak boleh berada di dalam web root publik', $exception->getMessage());
                $this->assertStringNotContainsString($publicAlias, $exception->getMessage());
                $this->assertStringNotContainsString($privateTarget, $exception->getMessage());
            }

            $this->assertFileDoesNotExist($nonexistentPath);
            $this->assertDirectoryExists($privateTarget);
            $this->assertFileExists($fixturePath);
            $this->assertContains($aliasType, ['symlink', 'junction']);
        } finally {
            app()->usePublicPath($originalPublicRoot);
            $this->removeDirectoryAlias($publicAlias);
        }

        $this->assertFalse(is_link($publicAlias));
        $this->assertDirectoryExists($privateTarget);
        $this->assertFileExists($fixturePath);
    }

    private function createDirectoryAlias(string $target, string $alias): string
    {
        if (@symlink($target, $alias)) {
            return 'symlink';
        }

        if (PHP_OS_FAMILY === 'Windows' && function_exists('exec')) {
            $output = [];
            $exitCode = 1;
            @exec('cmd /c mklink /J '.escapeshellarg($alias).' '.escapeshellarg($target), $output, $exitCode);

            if ($exitCode === 0 && is_dir($alias)) {
                return 'junction';
            }
        }

        $this->fail('Neither a directory symlink nor a Windows junction could be created; the regression must not be skipped.');
    }

    private function removeDirectoryAlias(string $alias): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (@rmdir($alias)) {
                return;
            }

            if (function_exists('exec')) {
                $output = [];
                $exitCode = 1;
                @exec('cmd /c rmdir '.escapeshellarg($alias), $output, $exitCode);

                if ($exitCode === 0 || (! file_exists($alias) && ! is_link($alias))) {
                    return;
                }
            }
        } elseif (is_link($alias)) {
            if (@unlink($alias)) {
                return;
            }
        } elseif (@rmdir($alias)) {
            return;
        }

        $this->fail('The test-owned directory alias could not be removed safely.');
    }
}
