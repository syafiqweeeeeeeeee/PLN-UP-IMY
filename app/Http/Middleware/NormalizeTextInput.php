<?php

namespace App\Http\Middleware;

use App\Support\InputGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Normalisasi input teks sebelum validasi/controller:
 * - trim awal/akhir dan rapikan spasi ganda (satu baris);
 * - pertahankan baris baru untuk field teks bebas;
 * - password tidak pernah diubah (simbol & spasi sengaja diizinkan).
 */
class NormalizeTextInput
{
    /** Field multi-baris — hanya dirapikan tanpa menghilangkan newline. */
    private const MULTILINE_FIELDS = [
        'content', 'keperluan', 'deskripsi', 'description', 'excerpt', 'alamat',
    ];

    /** Field yang tidak boleh dinormalisasi (password/token). */
    private const SKIP_FIELDS = [
        'password', 'password_confirmation', 'current_password',
        '_token', '_method',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->all();
        $normalized = $this->normalizeArray($input);

        if ($normalized !== $input) {
            $request->merge($normalized);
        }

        return $next($request);
    }

    /**
     * @param  array<string|int, mixed>  $input
     * @return array<string|int, mixed>
     */
    private function normalizeArray(array $input): array
    {
        $result = [];

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->normalizeArray($value);

                continue;
            }

            if (! is_string($value) || in_array((string) $key, self::SKIP_FIELDS, true)) {
                $result[$key] = $value;

                continue;
            }

            $result[$key] = in_array((string) $key, self::MULTILINE_FIELDS, true)
                ? InputGuard::normalizeMultiline($value)
                : InputGuard::normalizeLine($value);
        }

        return $result;
    }
}
