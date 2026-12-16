<?php

namespace Tests\Feature;

use App\Rules\Identifier;
use App\Rules\OrganizationName;
use App\Rules\PersonName;
use App\Rules\PhoneNumber;
use App\Rules\SafeText;
use App\Services\XlsxWriter;
use App\Support\InputGuard;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class InputSecurityRulesTest extends TestCase
{
    /** @param class-string $rule */
    private function passesRule(string $rule, mixed $value): bool
    {
        return Validator::make(
            ['field' => $value],
            ['field' => ['required', new $rule()]]
        )->passes();
    }

    public function test_person_name_allowlist_accepts_names_and_rejects_symbols_or_html(): void
    {
        foreach (['Siti Aminah', "Ma'ruf A. Hidayat", 'Admin Operasi (Diperbarui)', 'Siti-Nur Aisyah'] as $valid) {
            $this->assertTrue($this->passesRule(PersonName::class, $valid), "Harus valid: {$valid}");
        }

        foreach (['Budi@123', 'Budi & Ani', '<script>alert(1)</script>', 'Budi!', 'Budi#Santoso', 'Budi\\Ani'] as $invalid) {
            $this->assertFalse($this->passesRule(PersonName::class, $invalid), "Harus ditolak: {$invalid}");
        }

        $this->assertTrue(InputGuard::isPersonName('Karyawan 1', true), 'Nama data impor historis boleh memuat angka.');
    }

    public function test_organization_name_allowlist_keeps_common_punctuation_and_blocks_injection(): void
    {
        foreach (['PT PLN (Persero)', 'K3 & KAM', 'Divisi IT', 'Bidang Operasi & Pemeliharaan'] as $valid) {
            $this->assertTrue($this->passesRule(OrganizationName::class, $valid), "Harus valid: {$valid}");
        }

        foreach (['PT <script>', 'Divisi IT!', 'Instansi $%^', 'Budi; DROP TABLE'] as $invalid) {
            $this->assertFalse($this->passesRule(OrganizationName::class, $invalid), "Harus ditolak: {$invalid}");
        }
    }

    public function test_identifier_phone_and_safe_text_rules(): void
    {
        $this->assertTrue($this->passesRule(Identifier::class, 'NID-001'));
        $this->assertTrue($this->passesRule(Identifier::class, '00123'));
        $this->assertFalse($this->passesRule(Identifier::class, 'NID 001'));
        $this->assertFalse($this->passesRule(Identifier::class, '<script>'));

        $this->assertTrue($this->passesRule(PhoneNumber::class, '0812-3456-7890'));
        $this->assertTrue($this->passesRule(PhoneNumber::class, '+62 812 3456 7890'));
        $this->assertFalse($this->passesRule(PhoneNumber::class, '0812abc'));
        $this->assertFalse($this->passesRule(PhoneNumber::class, '123'));
        $this->assertTrue(InputGuard::isPhoneNumber('08123', 5), 'Impor historis menerima nomor internal pendek.');

        $this->assertTrue($this->passesRule(SafeText::class, "Catatan: aman.\nBaris kedua."));
        $this->assertFalse($this->passesRule(SafeText::class, '<script>alert(1)</script>'));
        $this->assertFalse($this->passesRule(SafeText::class, "teks\x00kontrol"));
    }

    public function test_normalization_trims_and_collapses_spaces_while_keeping_newlines(): void
    {
        $this->assertSame('Budi Santoso', InputGuard::normalizeLine('  Budi    Santoso  '));
        $this->assertSame("Baris satu\nBaris dua", InputGuard::normalizeMultiline("  Baris   satu  \n  Baris dua  "));
    }

    public function test_password_with_symbols_is_accepted_and_max_length_enforced(): void
    {
        $valid = Validator::make(
            ['password' => 'P@ssw0rd!'],
            ['password' => ['required', 'string', 'min:8', 'max:72']]
        );
        $this->assertFalse($valid->fails());

        $tooLong = Validator::make(
            ['password' => 'P@ssw0rd!' . str_repeat('x', 70)],
            ['password' => ['required', 'string', 'min:8', 'max:72']]
        );
        $this->assertTrue($tooLong->fails());
    }

    public function test_xlsx_writer_neutralizes_spreadsheet_formula_cells(): void
    {
        $content = XlsxWriter::build([
            ['Judul'],
            ['=SUM(1,2)'],
            ['+SUM(1,2)'],
            ['-1+1'],
            ['@cmd'],
            ['Teks Aman'],
        ], ['store' => true]);

        // Apostrof literal di-escape XML menjadi &apos; (tetap terbaca sebagai ' oleh Excel).
        $this->assertStringContainsString('&apos;=SUM(1,2)', $content);
        $this->assertStringContainsString('&apos;+SUM(1,2)', $content);
        $this->assertStringContainsString('&apos;-1+1', $content);
        $this->assertStringContainsString('&apos;@cmd', $content);
        $this->assertStringContainsString('<t xml:space="preserve">Teks Aman</t>', $content);
    }
}
