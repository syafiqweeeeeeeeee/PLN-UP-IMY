<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi allowlist nama orang (server-side).
 */
final class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isPersonName($value)) {
            $fail('Nama hanya boleh berisi huruf, spasi tunggal, titik, tanda hubung, apostrof, dan tanda kurung. Simbol atau tag HTML tidak diperbolehkan.');
        }
    }
}
