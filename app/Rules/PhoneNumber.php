<?php

namespace App\Rules;

use App\Support\InputGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi format nomor HP/telepon (server-side).
 */
final class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! InputGuard::isPhoneNumber($value)) {
            $fail('Format nomor HP/telepon tidak valid: gunakan angka dengan pemisah + - ( ) spasi dan panjang 8–15 digit.');
        }
    }
}
