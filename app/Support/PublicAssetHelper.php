<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PublicAssetHelper
{
    public static function uploadDisk(): string
    {
        return config('filesystems.default', 'local') === 's3' ? 's3' : 'public';
    }

    public static function storeImage(UploadedFile $file, string $directory): string
    {
        return self::storeFile($file, $directory);
    }

    public static function storeFile(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::uploadDisk());
    }

    public static function putBytes(string $path, string $bytes): string
    {
        $trimmed = ltrim($path, '/');
        Storage::disk(self::uploadDisk())->put($trimmed, $bytes);

        return $trimmed;
    }

    public static function delete(?string $path): void
    {
        if (!filled($path)) {
            return;
        }

        $trimmed = ltrim($path, '/');

        // Never delete tracked static assets under public/images/letterheads/
        if (str_starts_with($trimmed, 'images/letterheads/')) {
            return;
        }

        if (config('filesystems.default', 'local') === 's3') {
            try {
                if (Storage::disk('s3')->exists($trimmed)) {
                    Storage::disk('s3')->delete($trimmed);
                }
            } catch (\Throwable $e) {
            }
        }

        try {
            if (Storage::disk('public')->exists($trimmed)) {
                Storage::disk('public')->delete($trimmed);
            }
        } catch (\Throwable $e) {
        }
    }

    public static function localPath(?string $path): ?string
    {
        if (!filled($path)) {
            return null;
        }

        $trimmed = ltrim($path, '/');

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'data:')) {
            return null;
        }

        $publicPath = public_path($trimmed);
        if (is_file($publicPath)) {
            return $publicPath;
        }

        try {
            if (Storage::disk('public')->exists($trimmed)) {
                return Storage::disk('public')->path($trimmed);
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    public static function url(?string $path): ?string
    {
        if (!filled($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
            return $path;
        }

        $trimmed = ltrim($path, '/');

        if (is_file(public_path($trimmed))) {
            return '/' . $trimmed;
        }

        if (config('filesystems.default', 'local') === 's3') {
            try {
                if (Storage::disk('s3')->exists($trimmed)) {
                    return Storage::disk('s3')->temporaryUrl($trimmed, now()->addDays(7));
                }
            } catch (\Throwable $e) {
                try {
                    return Storage::disk('s3')->url($trimmed);
                } catch (\Throwable $e2) {
                }
            }
        }

        try {
            if (Storage::disk('public')->exists($trimmed)) {
                return Storage::disk('public')->url($trimmed);
            }
        } catch (\Throwable $e) {
        }

        return '/storage/' . $trimmed;
    }

    public static function dataUri(?string $path): ?string
    {
        if (!filled($path)) {
            return null;
        }

        $fullPath = self::localPath($path);
        if ($fullPath && is_file($fullPath)) {
            $mime = mime_content_type($fullPath) ?: 'image/png';
            $data = base64_encode((string) file_get_contents($fullPath));

            return "data:{$mime};base64,{$data}";
        }

        if (config('filesystems.default', 'local') === 's3') {
            $trimmed = ltrim($path, '/');
            try {
                if (Storage::disk('s3')->exists($trimmed)) {
                    $bytes = (string) Storage::disk('s3')->get($trimmed);
                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->buffer($bytes) ?: 'image/png';

                    return 'data:' . $mime . ';base64,' . base64_encode($bytes);
                }
            } catch (\Throwable $e) {
            }
        }

        return null;
    }

    public static function readBytes(?string $path): ?string
    {
        if (!filled($path)) {
            return null;
        }

        $fullPath = self::localPath($path);
        if ($fullPath && is_file($fullPath)) {
            $content = @file_get_contents($fullPath);

            return $content !== false ? $content : null;
        }

        if (config('filesystems.default', 'local') === 's3') {
            $trimmed = ltrim($path, '/');
            try {
                if (Storage::disk('s3')->exists($trimmed)) {
                    return (string) Storage::disk('s3')->get($trimmed);
                }
            } catch (\Throwable $e) {
            }
        }

        return null;
    }
}
