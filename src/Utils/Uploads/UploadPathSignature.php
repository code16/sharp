<?php

namespace Code16\Sharp\Utils\Uploads;

class UploadPathSignature
{
    public static function enabled(): bool
    {
        return (bool) sharp()->config()->get('uploads.sign_paths');
    }

    public static function make(?string $disk, string $path): string
    {
        return static::hash($disk, $path, app('encrypter')->getKey());
    }

    public static function check(mixed $signature, mixed $disk, mixed $path): bool
    {
        if (! is_string($signature) || ! is_string($path) || (! is_string($disk) && $disk !== null)) {
            return false;
        }

        // Handles APP_PREVIOUS_KEYS, like Laravel signed URLs do
        foreach (app('encrypter')->getAllKeys() as $key) {
            if (hash_equals(static::hash($disk, $path, $key), $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The path of an existing file: upload field values carry it in "path", stored
     * editor / embed data in "file_name". The checked path must always be the one used
     * afterward, so a file carrying both keys with different values has no valid path.
     */
    public static function pathOf(array $file): mixed
    {
        if (isset($file['file_name'], $file['path']) && $file['file_name'] !== $file['path']) {
            return false;
        }

        return $file['file_name'] ?? $file['path'] ?? null;
    }

    private static function hash(?string $disk, string $path, string $key): string
    {
        return hash_hmac('sha256', "sharp-upload-path\0".$disk."\0".$path, $key);
    }
}
