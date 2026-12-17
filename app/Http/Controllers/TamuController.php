<?php

namespace App\Http\Controllers;

use App\Models\Bidang;
use App\Models\HariLibur;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Tamu;
use App\Rules\CompanyName;
use App\Rules\OrganizationName;
use App\Rules\PersonName;
use App\Rules\PhoneNumber;
use App\Rules\SafeText;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * TamuController — pendaftaran tamu kantor/instansi.
 *
 * create()      : tampilkan form registrasi tamu (publik, tanpa auth).
 * store()       : validasi input + upload SATU berkas pendukung
 *                 (multi-format: ZIP/RAR/PDF/JPG/JPEG/PNG — arsip KTP,
 *                 surat permohonan, dsb. disatukan dalam satu berkas,
 *                 maks 10MB), simpan ke disk private, lalu insert ke * tabel tamus. Status tanggal mengikuti master hari_liburs:
 *                 akhir pekan (Sabtu/Minggu) default ditolak, kecuali
 *                 terdaftar sebagai tipe masuk_kerja (override); tanggal
 *                 bertipe libur selalu ditolak.
 */
class TamuController extends Controller
{
    /** Key session untuk metadata berkas pendukung sementara. */
    private const TEMP_DOKUMEN_SESSION = 'tamu_dokumen_sementara';

    /** Folder sementara berkas pendukung pada disk private. */
    private const TEMP_DOKUMEN_DIR = 'dokumen-temp';

    public function create(Request $request)
    {
        $semuaTanggal = HariLibur::query()->orderBy('tanggal')->get();
        $this->bersihkanTempoKedaluwarsa();
        $dokumenSementara = $this->ambilDokumenSementara($request);

        return view('layanan.form-registrasi-tamu', [
            // Berkas pendukung yang sudah lolos validasi pada percobaan
            // sebelumnya — dipertahankan agar tidak perlu diunggah ulang.
            'dokumenSementara' => $dokumenSementara,
            // Tanggal Merah (Y-m-d => keterangan) — tipe libur: diblokir
            // di sisi klien (merah/disabled) + ditolak validasi server.
            'tanggalMerah' => $semuaTanggal
                ->filter(fn (HariLibur $h) => $h->isLibur())
                ->mapWithKeys(fn (HariLibur $h) => [$h->tanggal->format('Y-m-d') => (string) $h->keterangan])
                ->all(),

            // Hari Kerja Khusus (Y-m-d => keterangan) — tipe masuk_kerja:
            // override akhir pekan, tanggal ini DIIZINKAN dipilih pengunjung.
            'tanggalMasuk' => $semuaTanggal
                ->filter(fn (HariLibur $h) => $h->isMasukKerja())
                ->mapWithKeys(fn (HariLibur $h) => [$h->tanggal->format('Y-m-d') => (string) $h->keterangan])
                ->all(),
        ]);
    }

    /**
     * Hapus berkas pendukung sementara milik session (dipanggil tombol
     * "Hapus" pada form tanpa menunggu submit ulang).
     */
    public function hapusDokumenSementara(Request $request)
    {
        $this->buangDokumenSementara($request);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }

    public function store(Request $request)
    {
        $this->bersihkanTempoKedaluwarsa();

        // Form mengirim flag ini saat user menghapus lampiran sementara
        // (fallback bila request hapus via fetch gagal).
        if ($request->boolean('hapus_dokumen_temp')) {
            $this->buangDokumenSementara($request);
        }

        $hasNewFile = $request->hasFile('dokumen');
        $metaTemp = $this->ambilDokumenSementara($request);
        $tempDipakai = $hasNewFile ? null : $this->dokumenSementaraDipakai($request, $metaTemp);

        // Dokumen bisa berasal dari upload baru ATAU berkas sementara yang
        // sudah lolos validasi pada percobaan sebelumnya.
        $aturanDokumen = [
            $tempDipakai === null ? 'required' : 'nullable',
            'file',
            'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png',
            'max:10240',
        ];

        /* =========================================================
           1. VALIDASI
           ========================================================= */
        $validator = Validator::make($request->all(), [
            // NIK: wajib, persis 16 digit angka, unik di tabel tamus
            'nik' => [
                'required',
                'digits:16',
                'unique:tamus,nik',
            ],

            // Nama: allowlist huruf, spasi tunggal, titik, strip (-), apostrof.
            'nama'     => ['required', 'string', 'max:150', new PersonName()],
            'instansi' => ['required', 'string', 'max:150', new CompanyName()],
            'no_hp'    => ['required', 'string', 'max:25', new PhoneNumber()],
            'email'    => ['required', 'email', 'max:150'],

            // Berkas pendukung: WAJIB bila belum ada lampiran sementara
            // yang valid (multi-format — PDF, DOC/DOCX, XLS/XLSX, ZIP,
            // RAR, JPG/JPEG/PNG) maksimal 10MB.
            'dokumen' => $aturanDokumen,

            'tujuan_ditemui' => [
                'required',
                'string',
                'max:150',
                new OrganizationName(),
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $bidangId = (int) $request->input('bidang_id');

                    if ($bidangId <= 0) {
                        return;
                    }

                    $bidang = Bidang::query()->find($bidangId);

                    if ($bidang === null) {
                        return; // rule exists:bidang_id yang menolak
                    }

                    if (mb_strtolower(trim((string) $bidang->nama)) !== mb_strtolower(trim((string) $value))) {
                        $fail('Bidang yang dipilih tidak cocok dengan nama bidang yang ditemui.');
                    }
                },
            ],

            // Jabatan orang yang ditemui — WAJIB, dipilih dari master
            // jabatans (dropdown bertingkat mengikuti bidang tujuan).
            // Nilai dikirim sebagai NAMA jabatan; dicocokkan ke master
            // untuk mencegah isian bebas (relasi bidang ⇄ jabatan).
            // DIBATASI 3 LEVEL (Jabatan::TAMU_LEVELS: Asisten Manajer,
            // Junior, Staff) — jabatan Manager/Senior Manager & level lain
            // ditolak di server, bukan hanya disembunyikan di dropdown.
            'jabatan_ditemui' => [
                'required',
                'string',
                'max:150',
                new OrganizationName(),
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $divisi = trim((string) $request->input('tujuan_ditemui'));

                    if ($divisi === '') {
                        return; // biarkan rule required tujuan_ditemui yang menolak
                    }

                    $jabatan = Jabatan::query()
                        ->where('nama', $value)
                        ->whereHas('bidang', fn ($q) => $q->where('nama', $divisi))
                        ->first();

                    if ($jabatan === null) {
                        $fail("Jabatan \"{$value}\" bukan jabatan pada bidang \"{$divisi}\". "
                            . 'Silakan pilih ulang bidang dan jabatan yang ditemui.');

                        return;
                    }

                    // Level di luar 3 kategori yang boleh ditemui tamu.
                    if (Jabatan::tamuLevel($jabatan->nama) === null) {
                        $level = implode(', ', array_values(Jabatan::TAMU_LEVELS));
                        $fail("Jabatan \"{$value}\" tidak tersedia untuk pendaftaran tamu. "
                            . "Pilih jabatan level {$level}.");
                    }
                },
            ],
            'jumlah_tamu'    => ['required', 'integer', 'min:1', 'max:100'],

            // Nama orang yang ditemui — WAJIB (teks bebas / pilih
            // dari daftar pengguna, pelengkap bidang & jabatan).
            'orang_ditemui' => ['required', 'string', 'max:150', new PersonName()],

            /* =====================================================
               KUNCI PRIMER DEPENDENT DROPDOWN (opsional)
               -----------------------------------------------------
               Form registrasi mengirim bidang_id → jabatan_id →
               karyawan_id bersama nama tampilannya. Semua nullable agar
               klien lama (hanya nama) tetap diterima, tetapi bila
               dikirim, pasangannya DIVALIDASI di server — bukan hanya
               dipercaya dari dropdown:
               - jabatan harus milik bidang_id & berlevel tamu;
               - karyawan harus aktif dan benar-benar menduduki
                 jabatan tersebut (jabatan_id, atau teks legacy).
               ===================================================== */
            'bidang_id' => ['nullable', 'integer', 'exists:bidangs,id'],
            'jabatan_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $jabatan = Jabatan::query()->forTamu()->find((int) $value);

                    if ($jabatan === null) {
                        $fail('Jabatan yang dipilih tidak tersedia untuk pendaftaran tamu.');

                        return;
                    }

                    $namaDikirim = trim((string) $request->input('jabatan_ditemui'));

                    if ($namaDikirim !== ''
                        && mb_strtoupper($jabatan->nama) !== mb_strtoupper($namaDikirim)) {
                        $fail('Jabatan yang dipilih tidak cocok dengan nama jabatan.');

                        return;
                    }

                    $bidangId = (int) $request->input('bidang_id');

                    if ($bidangId > 0 && (int) $jabatan->bidang_id !== $bidangId) {
                        $fail('Jabatan yang dipilih tidak berada pada bidang yang ditemui.');
                    }
                },
            ],
            'karyawan_id' => [
                'nullable',
                'integer',
                'exists:karyawans,id',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $karyawan = Karyawan::query()->find((int) $value);

                    if ($karyawan === null) {
                        return; // rule exists sudah menolak
                    }

                    if (! $karyawan->isAktif()) {
                        $fail('Karyawan yang dipilih sudah tidak aktif.');

                        return;
                    }

                    $jabatanId = (int) $request->input('jabatan_id');
                    $namaJabatan = trim((string) $request->input('jabatan_ditemui'));

                    $cocokJabatan = ($jabatanId > 0 && (int) $karyawan->jabatan_id === $jabatanId)
                        || ($karyawan->jabatan_id === null
                            && mb_strtoupper(trim((string) $karyawan->jabatan)) === mb_strtoupper($namaJabatan));

                    if (! $cocokJabatan) {
                        $fail('Orang yang dipilih tidak menduduki jabatan tersebut.');

                        return;
                    }

                    $namaOrang = trim((string) $request->input('orang_ditemui'));

                    if ($namaOrang !== ''
                        && mb_strtolower(trim((string) $karyawan->nama)) !== mb_strtolower($namaOrang)) {
                        $fail('Orang yang dipilih tidak cocok dengan nama karyawan.');
                    }
                },
            ],

            // Penjadwalan: tanggal & jam dikirim terpisah dari form.
            // Jam harus salah satu slot operasional (sesi pagi/siang).
            // Aturan tanggal (SINKRON dgn JS datepicker):
            //   1. Tercatat tipe masuk_kerja → DIIZINKAN (override weekend).
            //   2. Tercatat tipe libur       → ditolak (tanggal merah).
            //   3. Selain itu, Sabtu/Minggu  → ditolak (default hardcode).
            'tanggal_kunjungan' => [
                'required',
                'date',
                'after_or_equal:today',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $tanggal = \Carbon\Carbon::parse((string) $value);
                    $libur = HariLibur::whereDate('tanggal', (string) $value)->first();

                    // 1. Override: akhir pekan yang dijadikan hari kerja khusus.
                    if ($libur !== null && $libur->isMasukKerja()) {
                        return;
                    }

                    // 2. Tanggal merah (tipe libur) — ditolak.
                    if ($libur !== null) {
                        $tgl = $tanggal->format('Y-m-d');
                        $ket = $libur->keterangan !== '' ? ' — ' . $libur->keterangan : '';
                        $fail("Tanggal {$tgl} adalah hari libur{$ket} dan tidak dapat dipilih untuk kunjungan.");

                        return;
                    }

                    // 3. Akhir pekan tanpa override — hardcode libur.
                    if ($tanggal->isWeekend()) {
                        $fail("Tanggal {$tanggal->format('Y-m-d')} adalah "
                            . $tanggal->locale('id')->translatedFormat('l')
                            . ' (akhir pekan) — kunjungan hanya dapat dijadwalkan pada hari kerja '
                            . '(Sabtu/Minggu dapat dibuka oleh admin lewat tipe "Masuk Kerja").');
                    }
                },
            ],
            'jam_kunjungan' => [
                'required',
                'date_format:H:i',
                'in:' . implode(',', Tamu::SLOT_JAM),
            ],

            'keperluan' => ['required', 'string', 'max:2000', new SafeText()],
        ], [
            'nik.required'              => 'NIK / No. KTP wajib diisi.',
            'nik.digits'                => 'NIK harus tepat :digits digit angka.',
            'nik.unique'                => 'NIK ini sudah terdaftar sebelumnya.',
            'nama.required'             => 'Nama lengkap wajib diisi.',
            'nama.max'                  => 'Nama lengkap maksimal :max karakter.',
            'instansi.required'         => 'Perusahaan / instansi wajib diisi.',
            'no_hp.required'            => 'No. WhatsApp / HP wajib diisi.',
            'email.required'            => 'Email wajib diisi.',
            'email.email'               => 'Format email tidak valid.',
            'dokumen.required'          => 'Berkas pendukung wajib diunggah.',
            'dokumen.file'              => 'Berkas yang diunggah tidak valid.',
            'dokumen.mimes'             => 'Berkas harus berformat PDF, DOC, DOCX, XLS, XLSX, ZIP, RAR, JPG, JPEG, atau PNG.',
            'dokumen.max'               => 'Ukuran berkas maksimal :max kilobyte (10MB).',
            'tujuan_ditemui.required'   => 'Orang / divisi yang ditemui wajib diisi.',
            'jumlah_tamu.required'      => 'Jumlah tamu wajib diisi.',
            'jumlah_tamu.min'           => 'Jumlah tamu minimal 1 orang.',
            'tanggal_kunjungan.required' => 'Tanggal kunjungan wajib diisi.',
            'tanggal_kunjungan.date'     => 'Tanggal kunjungan tidak valid.',
            'tanggal_kunjungan.after_or_equal' => 'Tanggal kunjungan tidak boleh di masa lalu.',
            'jam_kunjungan.required'    => 'Jam kunjungan wajib dipilih.',
            'jam_kunjungan.in'          => 'Jam kunjungan harus di luar jam istirahat & sesuai jam operasional.',
            'keperluan.required'        => 'Maksud & keperluan kunjungan wajib diisi.',
            'jabatan_ditemui.required'  => 'Jabatan yang ditemui wajib dipilih.',
            'jabatan_ditemui.max'       => 'Jabatan yang ditemui maksimal :max karakter.',
            'orang_ditemui.required'    => 'Nama orang yang ditemui wajib diisi.',
            'orang_ditemui.max'         => 'Nama orang yang ditemui maksimal :max karakter.',
        ]);

        if ($validator->fails()) {
            // Dokumen baru yang valid tetap disimpan sementara meskipun
            // field lain gagal, agar user tidak perlu memilih ulang berkas.
            if ($hasNewFile && ! $validator->errors()->has('dokumen')) {
                try {
                    $this->simpanDokumenSementara($request, $request->file('dokumen'));
                } catch (\Throwable $e) {
                    report($e);

                    return back()
                        ->withInput($request->except(['dokumen', '_token']))
                        ->withErrors(array_merge($validator->errors()->toArray(), [
                            'dokumen' => ['Berkas gagal disimpan. Silakan unggah ulang.'],
                        ]));
                }
            }

            return back()
                ->withInput($request->except(['dokumen', '_token']))
                ->withErrors($validator);
        }

        $validated = $validator->validated();

        /* =========================================================
           2. SIMPAN BERKAS PENDUKUNG ke DISK PRIVATE
              (storage/app/private/documents — disajikan lewat controller
              ber-auth TamuDocumentController; kolom DB tetap
              bernama `dokumen_zip` — legacy name). Berkas dapat berasal
              dari upload baru atau lampiran sementara yang dipindahkan.
           ========================================================= */
        $dokumen_zip = null;

        // Kegagalan menyimpan (disk penuh / izin) tidak boleh menjadi 500
        // mentah, dan tamu tidak boleh tersimpan tanpa dokumen yang diminta.
        if ($hasNewFile) {
            try {
                $dokumen_zip = $request->file('dokumen')->store('dokumen', 'private');
            } catch (\Throwable $e) {
                report($e);

                return back()
                    ->withInput($request->except(['dokumen', '_token']))
                    ->withErrors(['dokumen' => 'Berkas gagal disimpan. Silakan unggah ulang.']);
            }

            // Berkas baru menggantikan lampiran sementara lama (bila ada).
            $this->buangDokumenSementara($request);
        } elseif ($tempDipakai !== null) {
            $ext = strtolower((string) ($tempDipakai['ext'] ?? pathinfo((string) $tempDipakai['path'], PATHINFO_EXTENSION)));
            $tujuan = 'dokumen/' . Str::random(40) . ($ext !== '' ? '.' . $ext : '');
            $disk = Storage::disk('private');

            try {
                if (! $disk->directoryExists('dokumen')) {
                    $disk->makeDirectory('dokumen');
                }

                if (! $disk->copy($tempDipakai['path'], $tujuan)) {
                    throw new \RuntimeException('Gagal menyalin berkas sementara.');
                }

                $disk->delete($tempDipakai['path']);
                $dokumen_zip = $tujuan;
            } catch (\Throwable $e) {
                report($e);

                return back()
                    ->withInput($request->except(['dokumen', '_token']))
                    ->withErrors(['dokumen' => 'Berkas gagal disimpan. Silakan unggah ulang.']);
            }

            $request->session()->forget(self::TEMP_DOKUMEN_SESSION);
        }

        /* =========================================================
           3. INSERT DATA — gabungkan tanggal + jam menjadi datetime
           ========================================================= */
        $tamu = Tamu::create([
            'nik'            => $validated['nik'],
            'nama'           => $validated['nama'],
            'instansi'       => $validated['instansi'],
            'no_hp'          => $validated['no_hp'],
            'email'          => $validated['email'],
            'dokumen_zip'    => $dokumen_zip,
            'tujuan_ditemui' => $validated['tujuan_ditemui'],
            'jabatan_ditemui' => $validated['jabatan_ditemui'],
            'orang_ditemui'  => $validated['orang_ditemui'],
            'jumlah_tamu'    => $validated['jumlah_tamu'],
            'tanggal_kunjungan' => $validated['tanggal_kunjungan'] . ' ' . $validated['jam_kunjungan'],
            'keperluan'      => $validated['keperluan'],
        ]);

        // Tautkan ke akun (bukan hanya nama) agar otorisasi portal
        // karyawan tidak bisa dibajak lewat perubahan nama profil.
        // Field ini di luar $fillable sehingga diisi eksplisit via forceFill.
        $tamu->forceFill([
            'orang_ditemui_user_id' => Tamu::resolveOrangDitemuiUserId(
                $validated['orang_ditemui'],
                null,
                $request->input('karyawan_id')
            ),
        ])->save();

        return redirect()
            ->route('layanan.registrasi-tamu')
            ->with('success', 'Pendaftaran tamu berhasil! Silakan menuju front office untuk check-in.');
    }

    /** Ambil metadata dokumen sementara dari session bila berkasnya masih ada. */
    private function ambilDokumenSementara(Request $request): ?array
    {
        $meta = $request->session()->get(self::TEMP_DOKUMEN_SESSION);

        if (! is_array($meta) || empty($meta['path']) || empty($meta['token'])) {
            return null;
        }

        if (! Storage::disk('private')->exists($meta['path'])) {
            $request->session()->forget(self::TEMP_DOKUMEN_SESSION);

            return null;
        }

        return $meta;
    }

    /** Pastikan token dari form cocok dengan dokumen sementara di session. */
    private function dokumenSementaraDipakai(Request $request, ?array $meta): ?array
    {
        if ($meta === null) {
            return null;
        }

        $token = (string) $request->input('dokumen_temp_token', '');

        if ($token === '' || ! hash_equals((string) $meta['token'], $token)) {
            return null;
        }

        return $meta;
    }

    /** Simpan berkas yang valid ke folder sementara + catat di session. */
    private function simpanDokumenSementara(Request $request, UploadedFile $file): void
    {
        $this->buangDokumenSementara($request);

        $ext = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
        $token = Str::random(48);
        $namaSimpan = $token . ($ext !== '' ? '.' . $ext : '');
        $path = $file->storeAs(self::TEMP_DOKUMEN_DIR, $namaSimpan, 'private');

        if (! $path) {
            throw new \RuntimeException('Gagal menyimpan berkas sementara.');
        }

        $request->session()->put(self::TEMP_DOKUMEN_SESSION, [
            'token' => $token,
            'path'  => $path,
            'name'  => $file->getClientOriginalName(),
            'size'  => (int) $file->getSize(),
            'ext'   => $ext,
        ]);
    }

    /** Hapus berkas sementara + metadata session. */
    private function buangDokumenSementara(Request $request): void
    {
        $meta = $request->session()->pull(self::TEMP_DOKUMEN_SESSION);

        if (is_array($meta) && ! empty($meta['path'])) {
            Storage::disk('private')->delete($meta['path']);
        }
    }

    /** Housekeeping: bersihkan berkas sementara yang terlalu lama. */
    private function bersihkanTempoKedaluwarsa(): void
    {
        $disk = Storage::disk('private');
        $batas = now()->subHours(6)->getTimestamp();

        try {
            foreach ($disk->files(self::TEMP_DOKUMEN_DIR) as $path) {
                if ($disk->lastModified($path) < $batas) {
                    $disk->delete($path);
                }
            }
        } catch (\Throwable $e) {
            // Pembersihan bersifat housekeeping — jangan ganggu alur utama.
        }
    }
}
