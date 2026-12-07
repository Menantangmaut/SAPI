<?php

namespace Tests\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait IsolatesLaravelStorage
{
    private ?string $ownedTestStorageRoot = null;

    private ?string $ownedTestWorkspaceRoot = null;

    private ?string $storageOwnershipToken = null;

    /** @var array<string, true> */
    private array $ownedFixtureFiles = [];

    /** @var array<string, true> */
    private array $preexistingFixtureFiles = [];

    /** @var array{process: string|false, env_present: bool, env: mixed, server_present: bool, server: mixed}|null */
    private ?array $previousStorageEnvironment = null;

    protected function prepareIsolatedStorageEnvironment(): void
    {
        $workspaceRoot = realpath(dirname(__DIR__, 2));
        $temporaryRoot = realpath(sys_get_temp_dir());

        if ($workspaceRoot === false || $temporaryRoot === false || ! $this->pathIsWithin($temporaryRoot, $workspaceRoot)) {
            throw new RuntimeException('PHP temporary storage must be located inside the disposable test workspace.');
        }

        $this->ownedTestWorkspaceRoot = $workspaceRoot;

        $protectedStorageRoots = [
            'C:\\laragon\\www\\SAPI\\storage',
            'C:\\laragon\\www\\SAPI-UAT\\storage',
        ];

        $storageRoot = null;

        do {
            $candidate = $temporaryRoot.DIRECTORY_SEPARATOR.'sapi-test-storage-'.bin2hex(random_bytes(16));
        } while (file_exists($candidate));

        if (! mkdir($candidate, 0700)) {
            throw new RuntimeException('The isolated test storage root could not be created.');
        }

        $this->ownedTestStorageRoot = realpath($candidate) ?: $candidate;
        $this->storageOwnershipToken = bin2hex(random_bytes(24));
        $ownershipMarker = $this->ownedTestStorageRoot.DIRECTORY_SEPARATOR.'.sapi-test-owner';
        $markerBytes = file_put_contents($ownershipMarker, $this->storageOwnershipToken, LOCK_EX);

        if ($markerBytes === false) {
            rmdir($this->ownedTestStorageRoot);
            $this->ownedTestStorageRoot = null;

            throw new RuntimeException('The test storage ownership marker could not be written.');
        }

        foreach ($protectedStorageRoots as $protectedRoot) {
            if ($this->pathIsWithin($this->ownedTestStorageRoot, $protectedRoot)) {
                $this->cleanupOwnedStorageRoot();

                throw new RuntimeException('The test storage root resolves into a protected application storage directory.');
            }
        }

        $this->previousStorageEnvironment = [
            'process' => getenv('LARAVEL_STORAGE_PATH'),
            'env_present' => array_key_exists('LARAVEL_STORAGE_PATH', $_ENV),
            'env' => $_ENV['LARAVEL_STORAGE_PATH'] ?? null,
            'server_present' => array_key_exists('LARAVEL_STORAGE_PATH', $_SERVER),
            'server' => $_SERVER['LARAVEL_STORAGE_PATH'] ?? null,
        ];

        $this->setStorageEnvironment($this->ownedTestStorageRoot);
    }

    protected function configureIsolatedFilesystem(): void
    {
        $this->assertIsolatedStorageRoot();

        foreach ([
            storage_path('app/private'),
            storage_path('app/public'),
            storage_path('framework/cache/data'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
        ] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new RuntimeException('A directory under isolated test storage could not be created.');
            }
        }

        config([
            'broadcasting.default' => 'null',
            'filesystems.disks.local.root' => storage_path('app/private'),
            'filesystems.disks.public.root' => storage_path('app/public'),
            'view.compiled' => storage_path('framework/views'),
        ]);

        Storage::forgetDisk(['local', 'public']);
        Storage::fake('local');
        Storage::fake('public');

        $this->assertIsolatedStorageRoot();
        $this->assertPathInsideOwnedStorage(Storage::disk('local')->path(''));
        $this->assertPathInsideOwnedStorage(Storage::disk('public')->path(''));
    }

    protected function configurePrivateStorageRoot(string $directoryName): string
    {
        $privateRoot = storage_path($directoryName);
        $this->assertPathInsideOwnedStorage($privateRoot);

        if (! is_dir($privateRoot) && ! mkdir($privateRoot, 0700, true) && ! is_dir($privateRoot)) {
            throw new RuntimeException('The isolated private storage root could not be created.');
        }

        config(['filesystems.disks.local.root' => $privateRoot]);
        Storage::forgetDisk('local');

        $this->assertPathInsideOwnedStorage(Storage::disk('local')->path(''));

        return $privateRoot;
    }

    protected function assertIsolatedStorageRoot(): void
    {
        $workspaceRoot = $this->ownedTestWorkspaceRoot;
        $storageRoot = realpath(storage_path());

        $this->assertNotFalse($workspaceRoot);
        $this->assertNotFalse($storageRoot);
        $this->assertSame($this->normalizePath((string) $this->ownedTestStorageRoot), $this->normalizePath((string) $storageRoot));
        $this->assertPathInsideWorkspace((string) $storageRoot, (string) $workspaceRoot);
        $this->assertPathOutsideProtectedStorage((string) $storageRoot);

        foreach ([
            config('filesystems.disks.local.root'),
            config('filesystems.disks.public.root'),
        ] as $diskRoot) {
            $this->assertIsString($diskRoot);
            $this->assertPathInsideOwnedStorage($diskRoot);
        }
    }

    protected function createOwnedSyntheticWorkbook(?string $path = null): string
    {
        $path ??= Storage::disk('local')->path(SyntheticReferenceWorkbook::ROSTER_PATH);
        $this->assertPathInsideOwnedStorage($path);

        if (file_exists($path) || is_link($path)) {
            $this->preexistingFixtureFiles[$this->normalizePath($path)] = true;
        }

        $createdPath = SyntheticReferenceWorkbook::create($path);
        $normalizedPath = $this->normalizePath($createdPath);

        if (! $this->pathIsWithin($normalizedPath, (string) $this->ownedTestStorageRoot)) {
            throw new RuntimeException('The generated workbook escaped the owned test storage root.');
        }

        $this->ownedFixtureFiles[$normalizedPath] = true;

        return $createdPath;
    }

    protected function registerOwnedFixtureFile(string $path): void
    {
        $normalizedPath = $this->normalizePath($path);

        if ($this->ownedTestStorageRoot === null || ! is_file($normalizedPath)
            || ! $this->pathIsWithin($normalizedPath, $this->ownedTestStorageRoot)) {
            throw new RuntimeException('Only an existing file inside this test case storage root can be registered as owned.');
        }

        $this->ownedFixtureFiles[$normalizedPath] = true;
    }

    protected function cleanupOwnedFixturePath(string $path): bool
    {
        $normalizedPath = $this->normalizePath($path);

        if (! isset($this->ownedFixtureFiles[$normalizedPath])
            || $this->ownedTestStorageRoot === null
            || ! $this->pathIsWithin($normalizedPath, $this->ownedTestStorageRoot)) {
            return false;
        }

        if (is_file($normalizedPath) && ! unlink($normalizedPath)) {
            return false;
        }

        unset($this->ownedFixtureFiles[$normalizedPath]);

        return true;
    }

    protected function cleanupOwnedFixtureFiles(): void
    {
        foreach (array_keys($this->ownedFixtureFiles) as $path) {
            $this->cleanupOwnedFixturePath($path);
        }
    }

    protected function cleanupIsolatedStorage(): void
    {
        try {
            $this->cleanupOwnedFixtureFiles();
        } finally {
            try {
                $this->cleanupOwnedStorageRoot();
            } finally {
                $this->restoreStorageEnvironment();
            }
        }
    }

    protected function cleanupOwnedStorageRoot(): bool
    {
        if ($this->ownedTestStorageRoot === null || $this->storageOwnershipToken === null) {
            return false;
        }

        $root = realpath($this->ownedTestStorageRoot);
        $workspaceRoot = realpath(base_path());
        $marker = $this->ownedTestStorageRoot.DIRECTORY_SEPARATOR.'.sapi-test-owner';

        foreach (array_keys($this->preexistingFixtureFiles) as $path) {
            if (file_exists($path) || is_link($path)) {
                return false;
            }
        }

        if ($root === false || $workspaceRoot === false
            || $this->normalizePath($root) !== $this->normalizePath($this->ownedTestStorageRoot)
            || ! $this->pathIsWithin($root, $workspaceRoot)
            || ! is_file($marker)
            || ! hash_equals($this->storageOwnershipToken, trim((string) file_get_contents($marker)))) {
            return false;
        }

        $deleted = (new Filesystem)->deleteDirectory($root);

        if ($deleted) {
            $this->ownedTestStorageRoot = null;
            $this->ownedTestWorkspaceRoot = null;
            $this->storageOwnershipToken = null;
            $this->ownedFixtureFiles = [];
            $this->preexistingFixtureFiles = [];
        }

        return $deleted;
    }

    protected function assertPathInsideOwnedStorage(string $path): void
    {
        $this->assertNotNull($this->ownedTestStorageRoot);
        $this->assertPathInsideWorkspace($path, (string) $this->ownedTestStorageRoot);
        $this->assertPathOutsideProtectedStorage($path);
    }

    protected function assertPathInsideWorkspace(string $path, string $workspaceRoot): void
    {
        $this->assertTrue($this->pathIsWithin($path, $workspaceRoot));
    }

    protected function assertPathOutsideProtectedStorage(string $path): void
    {
        foreach ([
            'C:\\laragon\\www\\SAPI\\storage',
            'C:\\laragon\\www\\SAPI-UAT\\storage',
        ] as $protectedRoot) {
            $this->assertFalse($this->pathIsWithin($path, $protectedRoot));
        }
    }

    protected function restoreStorageEnvironment(): void
    {
        if ($this->previousStorageEnvironment === null) {
            return;
        }

        $previous = $this->previousStorageEnvironment;

        if ($previous['process'] === false) {
            putenv('LARAVEL_STORAGE_PATH');
        } else {
            putenv('LARAVEL_STORAGE_PATH='.$previous['process']);
        }

        if ($previous['env_present']) {
            $_ENV['LARAVEL_STORAGE_PATH'] = $previous['env'];
        } else {
            unset($_ENV['LARAVEL_STORAGE_PATH']);
        }

        if ($previous['server_present']) {
            $_SERVER['LARAVEL_STORAGE_PATH'] = $previous['server'];
        } else {
            unset($_SERVER['LARAVEL_STORAGE_PATH']);
        }

        $this->previousStorageEnvironment = null;
    }

    private function setStorageEnvironment(string $path): void
    {
        putenv('LARAVEL_STORAGE_PATH='.$path);
        $_ENV['LARAVEL_STORAGE_PATH'] = $path;
        $_SERVER['LARAVEL_STORAGE_PATH'] = $path;
    }

    private function normalizePath(string $path): string
    {
        $resolved = realpath($path);
        $path = $resolved === false ? $path : $resolved;

        return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    private function pathIsWithin(string $path, string $parent): bool
    {
        $path = $this->normalizePath($path);
        $parent = $this->normalizePath($parent);

        return strcasecmp($path, $parent) === 0
            || str_starts_with(strtolower($path), strtolower($parent.DIRECTORY_SEPARATOR));
    }
}
