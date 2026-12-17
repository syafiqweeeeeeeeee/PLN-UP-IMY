<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi nama perusahaan/instansi untuk form registrasi tamu:
 * hanya huruf, angka, dan spasi — simbol/tanda baca ditolak.
 */
final class CompanyName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isCompanyName($value)) {
            $fail('Nama perusahaan hanya boleh berisi huruf, angka, dan spasi. Simbol atau tanda baca tidak diperbolehkan.');
        }
    }
}
