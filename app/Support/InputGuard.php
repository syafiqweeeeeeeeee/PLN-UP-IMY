<?php

namespace App\Support;

/**
 * InputGuard — aturan allowlist & normalisasi input teks (ASVS 5.0 V1/V2).
 *
 * Semua nilai disimpan dalam bentuk yang sudah dirapikan: trim awal/akhir,
 * spasi ganda dijadikan satu, dan karakter kontrol dibuang. Password TIDAK
 * melewati helper ini (simbol wajib tetap diizinkan).
 */
final class InputGuard
{
    /**
     * Rapikan teks satu baris: buang karakter kontrol, trim, dan
     * normalisasi spasi ganda menjadi satu spasi.
     */
    public static function normalizeLine(?string $value): string
    {
        $value = (string) $value;
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return trim($value);
    }

    /**
     * Rapikan teks bebas multi-baris: pertahankan newline, buang karakter
     * kontrol berbahaya, dan rapikan spasi mendatar.
     */
    public static function normalizeMultiline(?string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = preg_replace('/[ \t]+/u', ' ', $value) ?? '';
        $value = preg_replace('/ *\n */u', "\n", $value) ?? '';

        return trim($value);
    }

    /**
     * Nama orang: huruf Unicode, spasi tunggal, titik, tanda hubung,
     * apostrof, serta tanda kurung (mis. keterangan nama akun). Angka,
     * tag HTML, dan simbol manipulasi lain ditolak.
     */
    public static function isPersonName(string $value, bool $allowDigits = false): bool
    {
        $value = self::normalizeLine($value);

        if ($value === '') {
            return false;
        }

        // Data impor historis dapat memuat angka (mis. "Karyawan 1");
        // formulir interaktif tetap menolak angka secara default.
        $digits = $allowDigits ? '\\p{N}' : '';

        return preg_match("/^[\\p{L}](?:[\\p{L}{$digits} .'()\\-]*[\\p{L}{$digits}.)])?\$/u", $value) === 1;
    }

    /**
     * Nama perusahaan/instansi (form registrasi tamu): hanya huruf
     * Unicode, angka, dan spasi tunggal — tanpa simbol atau tanda baca.
     */
    public static function isCompanyName(string $value): bool
    {
        $value = self::normalizeLine($value);

        if ($value === '') {
            return false;
        }

        return preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N} ]*[\p{L}\p{N}])?$/u', $value) === 1;
    }

    /**
     * Nama instansi/bidang/jabatan/unit: huruf, angka, spasi tunggal, dan
     * tanda baca umum organisasi (.,'()/&-) — tanpa simbol injeksi/tag.
     */
    public static function isOrganizationName(string $value): bool
    {
        $value = self::normalizeLine($value);

        if ($value === '') {
            return false;
        }

        return preg_match("/^[\\p{L}\\p{N}](?:[\\p{L}\\p{N} .,'()\\/&\\-]*[\\p{L}\\p{N}.)])?\$/u", $value) === 1;
    }

    /**
     * Identitas terstruktur (NID/NIP/kode): alfanumerik dengan pemisah
     * . _ / -; tanpa spasi atau simbol liar.
     */
    public static function isIdentifier(string $value): bool
    {
        $value = self::normalizeLine($value);

        return $value !== ''
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $value) === 1;
    }

    /**
     * Nomor HP/telepon: hanya angka dengan pemisah wajar + - ( ) spasi,
     * panjang digit 8–15 secara default; data impor historis boleh lebih
     * pendek (min 5 digit) agar nomor internal/ekstensi lama tetap masuk.
     */
    public static function isPhoneNumber(string $value, int $minDigits = 8): bool
    {
        $value = self::normalizeLine($value);

        if ($value === '' || preg_match('/^\+?[0-9][0-9\s\-()]*$/', $value) !== 1) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) >= $minDigits && strlen($digits) <= 15;
    }

    /**
     * Teks bebas/catatan: tolak karakter kontrol dan tag HTML mentah
     * (< >). Keluaran tetap di-escape sesuai konteks saat dirender.
     */
    public static function isSafeText(string $value): bool
    {
        return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>]/u', $value) !== 1;
    }

    /**
     * Netralkan formula injection untuk sel spreadsheet (CSV/XLSX):
     * awalan =, +, -, @, tab, atau CR diberi apostrof Literal.
     */
    public static function neutralizeSpreadsheetCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $first = ltrim($value, " \t\n\r\0\x0B")[0] ?? '';

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
