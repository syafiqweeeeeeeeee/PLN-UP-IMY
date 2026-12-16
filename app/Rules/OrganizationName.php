<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi allowlist nama instansi/bidang/jabatan/unit (server-side).
 */
final class OrganizationName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isOrganizationName($value)) {
            $fail('Nama instansi/bidang/jabatan hanya boleh berisi huruf, angka, spasi tunggal, titik, koma, apostrof, tanda hubung, garis miring, tanda kurung, dan &. Simbol atau tag HTML lain tidak diperbolehkan.');
        }
    }
}
