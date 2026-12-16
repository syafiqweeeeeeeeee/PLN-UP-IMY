<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi allowlist identitas terstruktur (NID/NIP/kode).
 */
final class Identifier implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isIdentifier($value)) {
            $fail('Format identitas tidak valid: hanya boleh berisi huruf, angka, titik, garis bawah, garis miring, dan tanda hubung tanpa spasi atau simbol lain.');
        }
    }
}
