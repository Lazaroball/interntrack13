<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Validation\ValidationException;

trait DecodesSignature
{
    /**
     * Decode a signature drawn on a canvas (PNG data URL).
     *
     * @return string  the PNG bytes
     */
    protected function decodeSignature(string $dataUrl, string $field): string
    {
        if (! preg_match('#^data:image/png;base64,(.+)$#s', $dataUrl, $m)) {
            throw ValidationException::withMessages([$field => 'Please sign in the box.']);
        }

        $binary = base64_decode($m[1], true);

        if ($binary === false || $binary === '' || strlen($binary) > 1024 * 1024) {
            throw ValidationException::withMessages([$field => 'The signature could not be read. Please sign again.']);
        }

        $info = @getimagesizefromstring($binary);

        if ($info === false || $info['mime'] !== 'image/png' || $info[0] < 50 || $info[1] < 20) {
            throw ValidationException::withMessages([$field => 'The signature is not valid. Please sign again.']);
        }

        return $binary;
    }
}
