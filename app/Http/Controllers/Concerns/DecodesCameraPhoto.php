<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Validation\ValidationException;

trait DecodesCameraPhoto
{
    /**
     * Decode a base64 camera frame (data URL drawn on a canvas).
     * There is no file input, so nothing can be picked from the gallery.
     *
     * @return array{0: string, 1: string}  [binary, extension]
     */
    protected function decodeCameraPhoto(string $dataUrl, string $field = 'photo_data'): array
    {
        if (! preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#s', $dataUrl, $m)) {
            throw ValidationException::withMessages([$field => 'Please take a photo using the camera.']);
        }

        $binary = base64_decode($m[2], true);

        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([$field => 'The photo could not be read. Please retake it.']);
        }

        if (strlen($binary) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([$field => 'The photo is too large. Please retake it.']);
        }

        $info = @getimagesizefromstring($binary);

        if (
            $info === false
            || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || $info[0] < 200
            || $info[1] < 200
        ) {
            throw ValidationException::withMessages([$field => 'The photo is not a valid image. Please retake it.']);
        }

        $extension = match ($info['mime']) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            default      => 'jpg',
        };

        return [$binary, $extension];
    }
}