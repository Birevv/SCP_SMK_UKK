<?php

namespace App\Traits;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

trait HasMultiplePhotos
{
    public const MAX_MULTI_PHOTOS = 5;

    /** @var array<string, bool> */
    private static array $multiPhotoColumnExistsCache = [];

    abstract protected function singlePhotoColumn(): string;

    abstract protected function multiPhotoColumn(): string;

    public function hasMultiPhotoColumn(): bool
    {
        $table = $this->getTable();
        $column = $this->multiPhotoColumn();
        $key = $table.'.'.$column;

        if (! empty(self::$multiPhotoColumnExistsCache[$key])) {
            return true;
        }

        $exists = Schema::hasColumn($table, $column);
        if ($exists) {
            self::$multiPhotoColumnExistsCache[$key] = true;
        }

        return $exists;
    }

    public static function clearMultiPhotoColumnCache(): void
    {
        self::$multiPhotoColumnExistsCache = [];
    }

    protected static function bootHasMultiplePhotos(): void
    {
        static::saving(function ($model): void {
            if (! $model->hasMultiPhotoColumn()) {
                return;
            }
            $model->syncSingleAndMultiPhotoColumns();
        });
    }

    public function syncSingleAndMultiPhotoColumns(): void
    {
        $singleCol = $this->singlePhotoColumn();
        $multiCol = $this->multiPhotoColumn();

        $multi = $this->normalizePhotoPathList($this->getAttribute($multiCol));
        $singleRaw = $this->getAttribute($singleCol);
        $single = is_string($singleRaw) && trim($singleRaw) !== '' ? trim($singleRaw) : null;

        if ($this->isDirty($multiCol)) {
            $multi = array_slice($multi, 0, self::MAX_MULTI_PHOTOS);
            $this->setAttribute($multiCol, empty($multi) ? null : $multi);
            $this->setAttribute($singleCol, $multi[0] ?? null);

            return;
        }

        if ($this->isDirty($singleCol)) {
            if ($single === null) {
                if (empty($multi)) {
                    $this->setAttribute($multiCol, null);
                }
            } else {
                if (! in_array($single, $multi, true)) {
                    array_unshift($multi, $single);
                }
                $multi = array_slice($multi, 0, self::MAX_MULTI_PHOTOS);
                $this->setAttribute($multiCol, $multi);
            }

            return;
        }

        if (empty($multi) && $single !== null) {
            $this->setAttribute($multiCol, [$single]);
        } elseif (! empty($multi) && $single === null) {
            $this->setAttribute($singleCol, $multi[0]);
        }
    }

    /**
     * @return array<int, string>
     */
    public function getAllPhotoPaths(): array
    {
        $singleCol = $this->singlePhotoColumn();
        $multiCol = $this->multiPhotoColumn();

        $paths = $this->normalizePhotoPathList($this->getAttribute($multiCol));
        $single = $this->getAttribute($singleCol);

        if (empty($paths) && is_string($single) && trim($single) !== '') {
            $paths[] = trim($single);
        }

        return array_slice($paths, 0, self::MAX_MULTI_PHOTOS);
    }

    /**
     * @return array<int, string>
     */
    public function resolveAllPhotoUrls(?string $schemeAndHttpHost = null): array
    {
        $urls = [];
        foreach ($this->getAllPhotoPaths() as $path) {
            $resolved = self::resolveSinglePhotoUrl($path, $schemeAndHttpHost);
            if ($resolved !== null) {
                $urls[] = $resolved;
            }
        }

        return $urls;
    }

    public static function resolveSinglePhotoUrl(?string $rawPath, ?string $schemeAndHttpHost = null): ?string
    {
        if (! is_string($rawPath) || trim($rawPath) === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', trim($rawPath));

        if (str_starts_with($normalized, 'http://') || str_starts_with($normalized, 'https://')) {
            return $normalized;
        }

        $cleanRelative = ltrim($normalized, '/');
        if (str_starts_with($cleanRelative, 'storage/')) {
            $path = '/'.$cleanRelative;
        } else {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('public');
            $diskUrl = str_replace('\\', '/', $disk->url($cleanRelative));

            if (str_starts_with($diskUrl, 'http://') || str_starts_with($diskUrl, 'https://')) {
                $parsedPath = parse_url($diskUrl, PHP_URL_PATH);
                if ($schemeAndHttpHost && $parsedPath) {
                    return rtrim($schemeAndHttpHost, '/').'/'.ltrim($parsedPath, '/');
                }

                return $diskUrl;
            }

            $path = '/'.ltrim($diskUrl, '/');
        }

        $host = $schemeAndHttpHost;
        if (! $host && app()->bound('request') && ! app()->runningInConsole()) {
            $host = request()->getSchemeAndHttpHost();
        }

        if ($host) {
            return rtrim($host, '/').$path;
        }

        return url($path);
    }

    /**
     * @return array<int, string>
     */
    protected function normalizePhotoPathList(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $raw = $decoded;
                } else {
                    return [$trimmed];
                }
            } else {
                return [$trimmed];
            }
        }

        if (! is_array($raw)) {
            return [];
        }

        $seen = [];
        $result = [];

        foreach ($raw as $item) {
            if (! is_string($item)) {
                continue;
            }

            $clean = trim($item);
            if ($clean === '' || isset($seen[$clean])) {
                continue;
            }

            $seen[$clean] = true;
            $result[] = $clean;
        }

        return $result;
    }
}
