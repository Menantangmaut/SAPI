<?php

namespace App\Support;

use App\Exceptions\PrivateWorkbookException;
use Illuminate\Support\Facades\Storage;

class PrivateWorkbookStorage
{
    public function resolve(string $relativePath, string $label): string
    {
        $safeLabel = $label === 'roster' ? 'Workbook roster' : 'Template XLSX ekspor';
        $normalizedRelativePath = str_replace('\\', '/', trim($relativePath));
        $segments = explode('/', $normalizedRelativePath);

        if ($normalizedRelativePath === ''
            || str_contains($normalizedRelativePath, "\0")
            || str_starts_with($normalizedRelativePath, '/')
            || preg_match('/^[A-Za-z]:/', $normalizedRelativePath) === 1
            || in_array('..', $segments, true)) {
            throw new PrivateWorkbookException($safeLabel.' memiliki konfigurasi path relatif yang tidak valid. Periksa konfigurasi private storage.');
        }

        $configuredRoot = config('filesystems.disks.local.root');
        $lexicalRoot = is_string($configuredRoot) ? $this->normalizeAbsolutePath($configuredRoot) : null;
        $lexicalPublicRoot = $this->normalizeAbsolutePath(public_path());

        if ($lexicalRoot === null || $lexicalPublicRoot === null) {
            throw new PrivateWorkbookException('Direktori private storage tidak dapat divalidasi dengan aman. Periksa konfigurasi dan izin akses.');
        }

        if ($this->pathIsWithin($lexicalRoot, $lexicalPublicRoot)) {
            throw new PrivateWorkbookException('Root private storage tidak boleh berada di dalam web root publik.');
        }

        $resolvedPublicRoot = realpath(public_path());
        if ($resolvedPublicRoot === false || ! is_dir($resolvedPublicRoot)) {
            throw new PrivateWorkbookException('Web root publik tidak dapat divalidasi dengan aman. Periksa konfigurasi aplikasi.');
        }

        $resolvedRoot = realpath($configuredRoot);

        if ($resolvedRoot === false || ! is_dir($resolvedRoot)) {
            throw new PrivateWorkbookException('Direktori private storage belum tersedia atau tidak dapat dibaca. Periksa mount dan izin akses.');
        }

        if ($this->normalizeAbsolutePath($resolvedRoot) === null || $this->normalizeAbsolutePath($resolvedPublicRoot) === null) {
            throw new PrivateWorkbookException('Direktori private storage tidak dapat divalidasi dengan aman. Periksa konfigurasi dan izin akses.');
        }

        if ($this->pathIsWithin($resolvedRoot, $resolvedPublicRoot)) {
            throw new PrivateWorkbookException('Root private storage tidak boleh berada di dalam web root publik.');
        }

        $disk = Storage::disk('local');
        $diskRootPath = $disk->path('');
        $resolvedDiskRoot = realpath($diskRootPath);

        if ($resolvedDiskRoot === false || ! $this->samePath($resolvedRoot, $resolvedDiskRoot)) {
            throw new PrivateWorkbookException('Direktori private storage tidak dapat divalidasi dengan aman. Periksa konfigurasi dan izin akses.');
        }

        $resolvedPath = realpath($disk->path($normalizedRelativePath));

        if ($resolvedPath === false || ! is_file($resolvedPath) || ! is_readable($resolvedPath)) {
            throw new PrivateWorkbookException($safeLabel.' belum tersedia atau tidak dapat dibaca. Periksa konfigurasi dan izin file.');
        }

        if (! $this->pathIsWithin($resolvedPath, $resolvedRoot, allowSamePath: false)) {
            throw new PrivateWorkbookException($safeLabel.' harus berada di dalam private storage yang dikonfigurasi.');
        }

        return $resolvedPath;
    }

    private function pathIsWithin(string $path, string $parent, bool $allowSamePath = true): bool
    {
        $normalizedPath = $this->normalizeAbsolutePath($path);
        $normalizedParent = $this->normalizeAbsolutePath($parent);

        if ($normalizedPath === null || $normalizedParent === null) {
            return false;
        }

        $comparisonPath = $this->comparisonPath($normalizedPath);
        $comparisonParent = $this->comparisonPath($normalizedParent);

        if ($allowSamePath && $comparisonPath === $comparisonParent) {
            return true;
        }

        $parentPrefix = rtrim($comparisonParent, '/');
        $parentPrefix = ($parentPrefix === '' ? '/' : $parentPrefix.'/');

        return str_starts_with($comparisonPath, $parentPrefix);
    }

    private function samePath(string $left, string $right): bool
    {
        $normalizedLeft = $this->normalizeAbsolutePath($left);
        $normalizedRight = $this->normalizeAbsolutePath($right);

        return $normalizedLeft !== null
            && $normalizedRight !== null
            && $this->comparisonPath($normalizedLeft) === $this->comparisonPath($normalizedRight);
    }

    private function comparisonPath(string $path): string
    {
        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    private function normalizeAbsolutePath(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));

        if (DIRECTORY_SEPARATOR === '\\') {
            if (str_starts_with($path, '//?/') || str_starts_with($path, '//./')) {
                return null;
            }

            if (preg_match('/^([a-zA-Z]):\/(.*)$/', $path, $matches) === 1) {
                $prefix = strtoupper($matches[1]).':/';
                $remainder = $matches[2];
            } elseif (preg_match('#^//([^/]+)/([^/]+)(?:/(.*))?$#', $path, $matches) === 1) {
                if (rtrim($matches[1], '. ') !== $matches[1] || rtrim($matches[2], '. ') !== $matches[2]) {
                    return null;
                }

                $prefix = '//'.$matches[1].'/'.$matches[2].'/';
                $remainder = $matches[3] ?? '';
            } else {
                return null;
            }
        } else {
            if (! str_starts_with($path, '/')) {
                return null;
            }

            $prefix = '/';
            $remainder = ltrim($path, '/');
        }

        $segments = [];

        foreach (explode('/', $remainder) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            if (DIRECTORY_SEPARATOR === '\\' && rtrim($segment, '. ') !== $segment) {
                return null;
            }

            $segments[] = $segment;
        }

        return $prefix.implode('/', $segments);
    }
}
