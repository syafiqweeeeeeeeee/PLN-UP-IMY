<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi teks bebas/catatan: menolak karakter kontrol dan tag HTML mentah.
 */
final class SafeText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isSafeText($value)) {
            $fail('Teks tidak boleh mengandung karakter kontrol atau tag HTML (< >).');
        }
    }
}
