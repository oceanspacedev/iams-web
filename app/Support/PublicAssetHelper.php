<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PublicAssetHelper
{
    public static function storeImage(UploadedFile $file, string $directory): string
    {
        return self::storeFile($file, $directory);
    }

    public static function storeFile(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, 'public');
    }

    public static function delete(?string $path): void
    {
        if (filled($path) && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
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

        if (Storage::disk('public')->exists($trimmed)) {
            return Storage::disk('public')->path($trimmed);
        }

        $publicPath = public_path($trimmed);
        if (is_file($publicPath)) {
            return $publicPath;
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

        if (Storage::disk('public')->exists($trimmed)) {
            return '/storage/' . $trimmed;
        }

        if (is_file(public_path($trimmed))) {
            return '/' . $trimmed;
        }

        return '/storage/' . $trimmed;
    }

    public static function dataUri(?string $path): ?string
    {
        $fullPath = self::localPath($path);
        if (!$fullPath || !is_file($fullPath)) {
            return null;
        }

        $mime = mime_content_type($fullPath) ?: 'image/png';
        $data = base64_encode((string) file_get_contents($fullPath));

        return "data:{$mime};base64,{$data}";
    }
}
