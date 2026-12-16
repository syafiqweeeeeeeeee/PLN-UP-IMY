<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\VerifiesTamu;
use App\Http\Controllers\Controller;
use App\Models\Tamu;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * TamuController (Admin) — manajemen buku registrasi pengunjung.
 *
 * index()    : daftar tamu + filter (search, rentang tanggal kunjungan,
 *              status kunjungan) + stats widget.
 * store()    : tambah tamu manual oleh admin (dokumen pendukung opsional).
 * update()   : perubahan data tamu via modal edit (dokumen opsional).
 * verifikasi(): setujui / tolak pendaftaran kunjungan tamu. Setelahnya
 *              admin diarahkan ke WhatsApp tamu (wa.me click-to-chat)
 *              dengan pesan konfirmasi yang sudah terisi otomatis.
 * checkout() : tandai tamu selesai berkunjung (isi checked_out_at).
 * checkin()  : tandai tamu tiba di front office (isi checked_in_at) —
 *              prasyarat check-out agar status "Berkunjung" valid.
 * destroy()  : hapus data tamu beserta file dokumennya.
 * print()    : halaman cetak resmi "Laporan Buku Registrasi Tamu" (kop
 *              surat, tabel 8 kolom, blok tanda tangan) via dialog print
 *              browser — mengikuti filter aktif, mengabaikan pagination.
 */
class TamuController extends Controller
{
    use VerifiesTamu;

    /* =========================================================
       KONTEKS AKSES — halaman ini dipakai dua konteks:
       Panel Admin (admin.tamu.*) dan Portal Karyawan
       (karyawan.tamu.*, via subclass App\Http\Controllers\Karyawan\TamuController
       yang override tiga method di bawah). Logic CRUD, validasi &
       scoping TETAP SATU di sini — yang berbeda hanya tujuan
       redirect, nama view, dan URL unduh dokumen.
       ========================================================= */

    /** Nama route index sesuai konteks (redirect setelah aksi). */
    protected function indexRouteName(): string
    {
        return 'admin.tamu.index';
    }

    /** Nama view index sesuai konteks (layout admin / karyawan). */
    protected function indexView(): string
    {
        return 'admin.tamu.index';
    }

    /** URL unduh dokumen privat sesuai konteks akses. */
    protected function dokumenUrl(Tamu $tamu): ?string
    {
        return $tamu->dokumen_zip_url;
    }

    /** Route tujuan setelah keputusan verifikasi (satu baris di bawah index). */
    protected function verifikasiRedirectRoute(): string
    {
        return $this->indexRouteName();
    }

    /* HALAMAN DETAIL (admin/tamu/detail.blade.php) DIHAPUS — seluruh isi
       halaman itu (identitas, jadwal, keperluan, dokumen, kartu
       check-in/out & kartu log aktivitas) kini hidup di MODAL pop-up
       parsial admin.tamu.detail-tamu-modal, yang dibuka dari baris tabel
       (openDetailModal). Aksi status tetap dari tombol tabel -> modal
       verifikasi, lalu kembali ke daftar. */

    public function index(Request $request)
    {
        // Column projection: hanya kolom yang dibaca tabel & payload modal.
        // Relasi `verifier` di-eager-load beserta role-nya supaya log
        // aktivitas di modal tidak menembak query per baris (N+1).
        $query = $this->filteredQuery($request)
            ->select([
                'tamus.id',
                'tamus.nik',
                'tamus.nama',
                'tamus.instansi',
                'tamus.no_hp',
                'tamus.email',
                'tamus.dokumen_zip',
                'tamus.tujuan_ditemui',
                'tamus.jabatan_ditemui',
                'tamus.orang_ditemui',
                'tamus.orang_ditemui_user_id',
                'tamus.jumlah_tamu',
                'tamus.tanggal_kunjungan',
                'tamus.keperluan',
                'tamus.status_verifikasi',
                'tamus.verified_at',
                'tamus.verified_by',
                'tamus.checked_in_at',
                'tamus.checked_out_at',
                'tamus.created_at',
            ])
            ->with(['verifier' => fn ($verifier) => $verifier
                ->select('id', 'name', 'role', 'role_id')
                ->with(['roles:id,name', 'role:id,name,status'])]);

        // Statistik widget: SATU query agregat untuk tiga hitungan.
        // Sebelumnya 3 count terpisah menyalin seluruh filter.
        $awalHari  = now()->startOfDay();
        $akhirHari = $awalHari->copy()->addDay();
        $awalBulan = now()->startOfMonth();

        $batasAktif = now()->subHour()->toDateTimeString();

        $statRow = $this->filteredQuery($request)
            ->reorder()
            ->selectRaw(
                'SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS hari_ini, '
                . 'SUM(CASE WHEN status_verifikasi = ? AND checked_out_at IS NULL AND (tanggal_kunjungan IS NULL OR tanggal_kunjungan > ?) THEN 1 ELSE 0 END) AS aktif, '
                . 'SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) AS bulan_ini',
                [
                    $awalHari->toDateTimeString(),
                    $akhirHari->toDateTimeString(),
                    Tamu::STATUS_DISETUJUI,
                    $batasAktif,
                    $awalBulan->toDateTimeString(),
                    $awalBulan->copy()->addMonth()->toDateTimeString(),
                ]
            )
            ->first();

        $stats = [
            'hari_ini'  => (int) ($statRow->hari_ini ?? 0),
            'aktif'     => (int) ($statRow->aktif ?? 0),
            'bulan_ini' => (int) ($statRow->bulan_ini ?? 0),
        ];

        $tamus = $query->paginate(15)->withQueryString();

        // Payload ringkas untuk modal detail di sisi klien (per halaman).
        $tamuData = collect($tamus->items())->map(fn (Tamu $t) => [
            'id'        => $t->id,
            'nama'      => $t->nama,
            'nik'       => $t->nik,
            'no_hp'     => $t->no_hp,
            'wa'        => $t->wa_number, // format internasional 62...
            'email'     => $t->email,
            'instansi'  => $t->instansi,
            'tujuan'    => $t->tujuan_ditemui,
            // Jabatan orang yang ditemui (integarsi master jabatans;
            // NULL untuk data lama sebelum integrasi)
            'jabatan'   => $t->jabatan_ditemui,
            // Nama orang yang ditemui (teks bebas)
            'orang'     => $t->orang_ditemui,
            'keperluan' => $t->keperluan,
            'jumlah'    => $t->jumlah_tamu,
            'tanggal'   => $t->tanggal_kunjungan?->format('Y-m-d H:i'),
            'daftar'    => $t->created_at->format('Y-m-d H:i'),
            // Status badge kartu status di modal detail — kunjungan yang
            // waktunya sudah berakhir tampil "Selesai" (sama dgn tabel).
            'verifikasi' => $t->isSelesai() && $t->status_verifikasi === Tamu::STATUS_DISETUJUI
                ? 'selesai'
                : $t->status_verifikasi,
            // Nilai mentah utk <input type="datetime-local"> pada modal edit
            'tanggal_input' => $t->tanggal_kunjungan?->format('Y-m-d\\TH:i'),
            // URL unduh dokumen ZIP (null bila tanpa lampiran)
            'dokumen'   => $this->dokumenUrl($t),
            // Untuk kompatibilitas dengan modal edit (JS mengakses model Carbon)
            'tanggal_kunjungan' => $t->tanggal_kunjungan,
            // Info singkat pada kartu status kunjungan di modal detail:
            // siapa & kapan verifikasi terakhir, atau catatan "belum ada
            // perubahan" untuk kunjungan yang masih menunggu.
            'log' => ($t->verified_at && $t->verified_by)
                ? 'Terakhir diperbarui oleh ' . $t->verifier_name
                    . ' (' . $t->verifier_role_label . ') pada '
                    . $t->verified_at->format('Y-m-d')
                    . ' jam ' . $t->verified_at->format('H.i')
                    . ' — status verifikasi saat ini ' . $t->verifikasi_label . '.'
                : 'Belum ada perubahan status — kunjungan menunggu verifikasi.',
        ])->keyBy('id');

        // Data lengkap untuk JavaScript (sudah diformat, aman untuk @json)
        $tamuFullDataForJs = collect($tamus->items())->map(fn (Tamu $t) => [
            'id' => $t->id,
            'nik' => $t->nik,
            'nama' => $t->nama,
            'instansi' => $t->instansi,
            'no_hp' => $t->no_hp,
            'email' => $t->email,
            'tujuan_ditemui' => $t->tujuan_ditemui,
            'jabatan_ditemui' => $t->jabatan_ditemui,
            'orang_ditemui' => $t->orang_ditemui,
            'jumlah_tamu' => $t->jumlah_tamu,
            'keperluan' => $t->keperluan,
            'tanggal_input' => $t->tanggal_kunjungan ? $t->tanggal_kunjungan->format('Y-m-d\\TH:i') : null,
            'dokumen_zip_url' => $t->dokumen_zip_url,
        ])->toArray();

        return view($this->indexView(), compact('tamus', 'stats', 'tamuData', 'tamuFullDataForJs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'digits:16', 'unique:tamus,nik'],
            'nama' => ['required', 'string', 'max:150', new \App\Rules\PersonName()],
            // Selaras form registrasi publik: instansi & email wajib
            'instansi' => ['required', 'string', 'max:150', new \App\Rules\OrganizationName()],
            'no_hp' => ['required', 'string', 'max:25', new \App\Rules\PhoneNumber()],
            'email' => ['required', 'email', 'max:150'],
            // Input manual admin: satu berkas pendukung (opsional) dengan
            // format gabungan — selaras form registrasi publik
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png', 'max:10240'],
            'tujuan_ditemui' => ['required', 'string', 'max:150'],
            // Jabatan orang yang ditemui — opsional, tetapi bila diisi
            // divalidasi terhadap master jabatan selaras form publik.
            'jabatan_ditemui' => [
                'nullable',
                'string',
                'max:150',
                new \App\Rules\OrganizationName(),
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if (trim((string) $value) === '') {
                        return;
                    }

                    $divisi = trim((string) $request->input('tujuan_ditemui'));

                    if ($divisi === '') {
                        return;
                    }

                    $jabatan = \App\Models\Jabatan::query()
                        ->where('nama', $value)
                        ->whereHas('bidang', fn ($q) => $q->where('nama', $divisi))
                        ->first();

                    if ($jabatan === null) {
                        $fail("Jabatan \"{$value}\" bukan jabatan pada bidang \"{$divisi}\". Silakan pilih ulang bidang dan jabatan yang ditemui.");

                        return;
                    }

                    if (\App\Models\Jabatan::tamuLevel($jabatan->nama) === null) {
                        $level = implode(', ', array_values(\App\Models\Jabatan::TAMU_LEVELS));
                        $fail("Jabatan \"{$value}\" tidak tersedia untuk pendaftaran tamu. Pilih jabatan level {$level}.");
                    }
                },
            ],
            // Nama orang yang ditemui — opsional (teks bebas)
            'orang_ditemui' => ['nullable', 'string', 'max:150', new \App\Rules\PersonName()],
            'jumlah_tamu' => ['required', 'integer', 'min:1', 'max:100'],
            'tanggal_kunjungan' => ['required', 'date'],
            'jam_kunjungan' => $this->jamRules(),
            'keperluan' => ['required', 'string', 'max:2000', new \App\Rules\SafeText()],
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus tepat :digits digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar sebelumnya.',
            'instansi.required' => 'Perusahaan / instansi wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'no_hp.regex' => 'Format No. WhatsApp / HP tidak valid.',
            'nama.regex' => "Nama lengkap hanya boleh berisi huruf, angka, spasi, tanda strip (-), dan tanda petik ('). Karakter simbol lainnya tidak diperbolehkan.",
            'dokumen.mimes' => 'Dokumen harus berformat PDF, DOC, DOCX, XLS, XLSX, ZIP, RAR, JPG, JPEG, atau PNG.',
            'dokumen.max' => 'Ukuran dokumen maksimal :max kilobyte (10MB).',
            'tanggal_kunjungan.required' => 'Tanggal kunjungan wajib diisi.',
            'tanggal_kunjungan.date' => 'Tanggal kunjungan tidak valid.',
            'jam_kunjungan.required' => 'Jam kunjungan wajib dipilih.',
            'jam_kunjungan.in' => 'Jam kunjungan harus di luar jam istirahat & sesuai jam operasional.',
        ]);

        if ($request->hasFile('dokumen')) {
            // Input manual admin: satu berkas pendukung (opsional)
            $validated['dokumen_zip'] = $request->file('dokumen')->store('dokumen', 'private');
        }

        // Tanggal (input date) + jam (dropdown slot) digabung jadi datetime,
        // sama seperti form registrasi publik.
        $validated['tanggal_kunjungan'] =
            \Carbon\Carbon::parse($validated['tanggal_kunjungan'])->format('Y-m-d')
            . ' ' . $validated['jam_kunjungan'];
        unset($validated['jam_kunjungan']);

        // Simpan tautan akun "orang yang ditemui" (dasar otorisasi portal).
        $orangDitemuiUserId = Tamu::resolveOrangDitemuiUserId(
            $validated['orang_ditemui'] ?? null
        );
        unset($validated['orang_ditemui_user_id']);

        $tamu = Tamu::create($validated);

        // Field penautan akun di luar $fillable — isi eksplisit.
        $tamu->forceFill(['orang_ditemui_user_id' => $orangDitemuiUserId])->save();

        ActivityLogger::log('create', null, [
            'module' => 'tamu',
            'description' => "menambahkan tamu manual \"{$tamu->nama}\" (NIK {$tamu->nik})",
            'subject' => $tamu,
        ]);

        return redirect()->route($this->indexRouteName())
            ->with('success', "Data tamu \"{$tamu->nama}\" berhasil ditambahkan.");
    }

    /**
     * Jadwal Tamu — kalender kunjungan tamu per bulan (tampilan
     * minimalis, selaras halaman admin lain).
     *
     * Bulan tampilan via query ?bulan=YYYY-MM (fallback bulan berjalan).
     * Grid mulai Senin sebelum tanggal 1, berakhir Minggu setelah akhir
     * bulan. Tiap sel menampilkan jumlah tamu per status (Menunggu /
     * Disetujui / Ditolak), dan klik tanggal membuka pop-up berisi
     * detail data tamu pada tanggal tersebut (dipasok $perHari via JSON).
     */
    public function jadwal(Request $request)
    {
        $bulan = now()->startOfMonth();
        $queryBulan = (string) $request->query('bulan');

        if (preg_match('/^\d{4}-\d{2}$/', $queryBulan)) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat('Y-m', $queryBulan);
                if ($parsed !== false) {
                    $bulan = $parsed->startOfMonth();
                }
            } catch (\Throwable) {
                $bulan = now()->startOfMonth();
            }
        }

        /* Rentang grid kalender 7 kolom (Senin-first): mundur ke Senin
           sebelum tanggal 1, maju ke Minggu setelah akhir bulan. */
        $mulai = $bulan->copy();
        $mulai->subDays($mulai->dayOfWeekIso - 1);

        $akhir = $bulan->copy()->endOfMonth();
        $akhir->addDays((7 - $akhir->dayOfWeekIso) % 7);

        $tamus = Tamu::query()
            ->whereBetween('tanggal_kunjungan', [
                $mulai->copy()->startOfDay(),
                $akhir->copy()->endOfDay(),
            ])
            ->orderBy('tanggal_kunjungan')
            ->orderBy('id')
            ->get();

        /* Kelas + label status utk chip/popup — alur sama dengan tabel
           index: Ditolak, Selesai (disetujui + sudah check-out),
           Disetujui, Menunggu. */
        $statusOf = static function (Tamu $t): array {
            return match (true) {
                $t->status_verifikasi === Tamu::STATUS_DITOLAK => ['Ditolak', 'ditolak'],
                $t->status_verifikasi === Tamu::STATUS_DISETUJUI && $t->isSelesai() => ['Selesai', 'selesai'],
                $t->status_verifikasi === Tamu::STATUS_DISETUJUI => ['Disetujui', 'disetujui'],
                default => ['Menunggu', 'menunggu'],
            };
        };

        $perHari = [];      // tanggal (Y-m-d) => jumlah per status + daftar tamu
        $statBulan = ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0];

        foreach ($tamus as $t) {
            if (! $t->tanggal_kunjungan) {
                continue; // data lama tanpa jadwal tidak dapat dipetakan ke kalender
            }

            [$label, $kelas] = $statusOf($t);
            $key = $t->tanggal_kunjungan->toDateString();

            // Hitung kalender: Selesai tetap satu grup dengan Disetujui
            // (sama-sama kunjungan yang sudah diizinkan admin).
            $kelHitung = $kelas === 'selesai' ? 'disetujui' : $kelas;
            $perHari[$key][$kelHitung] = ($perHari[$key][$kelHitung] ?? 0) + 1;
            $statBulan[$kelHitung]++;

            $perHari[$key]['tamu'][] = [
                'id'           => $t->id,
                'nama'         => $t->nama,
                'nik'          => $t->nik,
                'no_hp'        => $t->no_hp,
                'wa_url'       => $t->wa_chat_url,
                'email'        => $t->email,
                'instansi'     => $t->instansi,
                'jumlah_tamu'  => $t->jumlah_tamu,
                'jam'          => $t->tanggal_kunjungan->format('H:i'),
                'tujuan'       => $t->tujuan_ditemui,
                'jabatan'      => $t->jabatan_ditemui,
                'orang'        => $t->orang_ditemui,
                'keperluan'    => $t->keperluan,
                'status_label' => $label,
                'status'       => $kelas,
                'dokumen'      => $this->dokumenUrl($t),
            ];
        }

        /* Sel kalender: nomor hari + flag di-luar-bulan/hari-ini +
           jumlah tamu per status (utk chip di sel). */
        $hariIni = now()->toDateString();
        $sel = [];
        for ($d = $mulai->copy(); $d->lessThanOrEqualTo($akhir); $d->addDay()) {
            $key = $d->toDateString();
            $info = $perHari[$key] ?? [];
            $sel[] = [
                'tanggal_key' => $key,
                'nomor'       => $d->day,
                'bulan_lain'  => $d->month !== $bulan->month,
                'hari_ini'    => $key === $hariIni,
                'menunggu'    => (int) ($info['menunggu'] ?? 0),
                'disetujui'   => (int) ($info['disetujui'] ?? 0),
                'ditolak'     => (int) ($info['ditolak'] ?? 0),
                'punya_data'  => isset($perHari[$key]['tamu']),
            ];
        }

        return view('admin.tamu.jadwal', compact(
            'bulan', 'mulai', 'akhir', 'sel', 'perHari', 'statBulan'
        ));
    }

    /**
     * Perbarui data tamu (dipakai modal edit).
     * NIK unik diabaikan untuk data tamu ini sendiri; dokumen pendukung hanya
     * diganti bila admin mengunggah file baru.
     */
    public function update(Request $request, Tamu $tamu)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'digits:16', 'unique:tamus,nik,' . $tamu->id],
            'nama' => ['required', 'string', 'max:150', new \App\Rules\PersonName()],
            // Selaras form registrasi publik: instansi & email wajib
            'instansi' => ['required', 'string', 'max:150', new \App\Rules\OrganizationName()],
            'no_hp' => ['required', 'string', 'max:25', new \App\Rules\PhoneNumber()],
            'email' => ['required', 'email', 'max:150'],
            'dokumen' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png', 'max:10240'],
            'tujuan_ditemui' => ['required', 'string', 'max:150'],
            // Jabatan orang yang ditemui — opsional, tetapi bila diisi
            // divalidasi terhadap master jabatan selaras form publik.
            'jabatan_ditemui' => [
                'nullable',
                'string',
                'max:150',
                new \App\Rules\OrganizationName(),
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if (trim((string) $value) === '') {
                        return;
                    }

                    $divisi = trim((string) $request->input('tujuan_ditemui'));

                    if ($divisi === '') {
                        return;
                    }

                    $jabatan = \App\Models\Jabatan::query()
                        ->where('nama', $value)
                        ->whereHas('bidang', fn ($q) => $q->where('nama', $divisi))
                        ->first();

                    if ($jabatan === null) {
                        $fail("Jabatan \"{$value}\" bukan jabatan pada bidang \"{$divisi}\". Silakan pilih ulang bidang dan jabatan yang ditemui.");

                        return;
                    }

                    if (\App\Models\Jabatan::tamuLevel($jabatan->nama) === null) {
                        $level = implode(', ', array_values(\App\Models\Jabatan::TAMU_LEVELS));
                        $fail("Jabatan \"{$value}\" tidak tersedia untuk pendaftaran tamu. Pilih jabatan level {$level}.");
                    }
                },
            ],
            // Nama orang yang ditemui — opsional (teks bebas)
            'orang_ditemui' => ['nullable', 'string', 'max:150', new \App\Rules\PersonName()],
            'jumlah_tamu' => ['required', 'integer', 'min:1', 'max:100'],
            'tanggal_kunjungan' => ['required', 'date'],
            // Jam lamanya (meski di luar slot) tetap boleh dipertahankan
            // saat edit agar data lama tidak hilang.
            'jam_kunjungan' => $this->jamRules($tamu->tanggal_kunjungan?->format('H:i')),
            'keperluan' => ['required', 'string', 'max:2000', new \App\Rules\SafeText()],
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus tepat :digits digit angka.',
            'nik.unique' => 'NIK ini sudah terdaftar sebelumnya.',
            'instansi.required' => 'Perusahaan / instansi wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'no_hp.regex' => 'Format No. WhatsApp / HP tidak valid.',
            'nama.regex' => "Nama lengkap hanya boleh berisi huruf, angka, spasi, tanda strip (-), dan tanda petik ('). Karakter simbol lainnya tidak diperbolehkan.",
            'dokumen.mimes' => 'Dokumen harus berformat PDF, DOC, DOCX, XLS, XLSX, ZIP, RAR, JPG, JPEG, atau PNG.',
            'dokumen.max' => 'Ukuran dokumen maksimal :max kilobyte (10MB).',
            'tanggal_kunjungan.required' => 'Tanggal kunjungan wajib diisi.',
            'tanggal_kunjungan.date' => 'Tanggal kunjungan tidak valid.',
            'jam_kunjungan.required' => 'Jam kunjungan wajib dipilih.',
        ]);

        if ($request->hasFile('dokumen')) {
            // Hapus file lama agar tidak menumpuk; unggahan baru
            // menggantikan dokumen tamu ini.
            if ($tamu->dokumen_zip) {
                Storage::disk('private')->delete($tamu->dokumen_zip);
            }
            $validated['dokumen_zip'] = $request->file('dokumen')->store('dokumen', 'private');
        }

        // Tanggal (input date) + jam (dropdown slot) digabung jadi datetime
        $validated['tanggal_kunjungan'] =
            \Carbon\Carbon::parse($validated['tanggal_kunjungan'])->format('Y-m-d')
            . ' ' . $validated['jam_kunjungan'];
        unset($validated['jam_kunjungan']);

        // Nama orang yang ditemui bisa berubah saat edit — tautan akun ikut
        // disegarkan agar scoping portal tetap konsisten.
        $orangDitemuiUserId = Tamu::resolveOrangDitemuiUserId(
            $validated['orang_ditemui'] ?? null
        );
        unset($validated['orang_ditemui_user_id']);

        $tamu->update($validated);
        $tamu->forceFill(['orang_ditemui_user_id' => $orangDitemuiUserId])->save();

        ActivityLogger::log('update', null, [
            'module' => 'tamu',
            'description' => "mengubah data tamu \"{$tamu->nama}\" (NIK {$tamu->nik})",
            'subject' => $tamu,
        ]);

        return redirect()->route($this->indexRouteName())
            ->with('success', "Data tamu \"{$tamu->nama}\" berhasil diperbarui.");
    }

    /**
     * Rule validasi "Jam Kunjungan" — selaras form registrasi publik:
     * wajib salah satu slot operasional (di luar jam istirahat).
     *
     * @param  string|null  $jamLama  Jam lama milik rekornya sendiri — masih
     *                               diterima saat edit agar data lama yang
     *                               di luar slot operasional tetap bisa disimpan.
     * @return array<int, mixed>
     */
    protected function jamRules(?string $jamLama = null): array
    {
        return [
            'required',
            'date_format:H:i',
            function (string $attribute, mixed $value, \Closure $fail) use ($jamLama) {
                // Harus slot operasional — kecuali tidak berubah dari nilai lama
                if (! in_array($value, Tamu::SLOT_JAM, true) && $value !== $jamLama) {
                    $fail('Jam kunjungan harus di luar jam istirahat & sesuai jam operasional.');
                }
            },
        ];
    }

    /* Keputusan verifikasi ("setuju" / "tolak") ada di trait
       Concerns\VerifiesTamu — aturan revisi status bebas, pencatatan
       verified_by/verified_at & log aktivitas dipakai bersama oleh
       panel Admin dan Portal Karyawan. */

    /*
     * CHECK-IN / CHECK-OUT — alur front office (satpam).
     *
     * Keduanya satu gerbang permission (tamu.checkout). Modal Detail Tamu
     * kini HANYA menampilkan status verifikasi + info singkat (tanpa box
     * jam/aksi check-in/out), namun endpoint tetap tersedia untuk kebutuhan
     * front office. Bila request datang dari AJAX (Accept: json) handler
     * mengembalikan JSON berisi state terbaru.
     */
    public function checkin(Request $request, $id)
    {
        // Lookup eksplisit (BUKAN route model binding) — ID yang tidak
        // cocok dengan data mana pun tidak membuat exception/404, tapi
        // kembali ke halaman sebelumnya dengan pesan error yang jelas.
        $tamu = Tamu::find($id);

        if (!$tamu) {
            return $this->tamuTidakDitemukan($request);
        }

        if ($tamu->status_verifikasi !== Tamu::STATUS_DISETUJUI) {
            return $this->kunjunganResult($request, $tamu, 'error',
                "Kunjungan tamu \"{$tamu->nama}\" belum disetujui — check-in hanya untuk kunjungan yang sudah disetujui.");
        }

        if ($tamu->checked_out_at !== null) {
            return $this->kunjunganResult($request, $tamu, 'error',
                "Tamu \"{$tamu->nama}\" sudah check-out sebelumnya.");
        }

        if ($tamu->checked_in_at !== null) {
            return $this->kunjunganResult($request, $tamu, 'error',
                "Tamu \"{$tamu->nama}\" sudah check-in pada {$tamu->checked_in_at->format('Y-m-d H:i')}.");
        }

        $tamu->forceFill(['checked_in_at' => now()])->save();

        ActivityLogger::log('checkin', null, [
            'module'      => 'tamu',
            'description' => "check-in tamu \"{$tamu->nama}\" (NIK {$tamu->nik})",
            'subject'     => $tamu,
        ]);

        return $this->kunjunganResult($request, $tamu, 'success',
            "Tamu \"{$tamu->nama}\" ditandai tiba (check-in).");
    }

    public function checkout(Request $request, $id)
    {
        // Lookup eksplisit — ID null/kosong/tidak valid -> pesan error,
        // bukan "No query results for model [App\Models\Tamu] ...".
        $tamu = Tamu::find($id);

        if (!$tamu) {
            return $this->tamuTidakDitemukan($request);
        }

        // Validasi anti dobel: data yang sudah check-out tidak bisa diklik ulang.
        if ($tamu->checked_out_at !== null) {
            return $this->kunjunganResult($request, $tamu, 'error',
                "Tamu \"{$tamu->nama}\" sudah check-out sebelumnya.");
        }

        // Tombol check-out hanya untuk tamu yang SEDANG berkunjung
        // (sudah check-in) — dijaga di server, bukan hanya di tampilan.
        if ($tamu->checked_in_at === null) {
            return $this->kunjunganResult($request, $tamu, 'error',
                "Tamu \"{$tamu->nama}\" belum check-in — lakukan check-in dulu sebelum check-out.");
        }

        $tamu->forceFill(['checked_out_at' => now()])->save();

        ActivityLogger::log('checkout', null, [
            'module' => 'tamu',
            'description' => "check-out tamu \"{$tamu->nama}\" (NIK {$tamu->nik})",
            'subject' => $tamu,
        ]);

        return $this->kunjunganResult($request, $tamu, 'success',
            "Tamu \"{$tamu->nama}\" ditandai selesai berkunjung.");
    }

    /**
     * Respons saat ID tidak ditemukan / tidak valid.
     *
     * Tidak pernah melempar 404/500: request AJAX (kartu check-in/out)
     * menerima JSON { ok:false, message }, request biasa kembali ke
     * halaman sebelumnya dengan flash 'error'.
     */
    protected function tamuTidakDitemukan(Request $request)
    {
        $pesan = 'Data tamu tidak ditemukan atau ID tidak valid.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $pesan], 404);
        }

        return redirect()->back()->with('error', $pesan);
    }

    /**
     * Respons aksi check-in/check-out: JSON untuk AJAX (tampilan
     * real-time tanpa reload) atau redirect + flash untuk form biasa.
     *
     * @param  string  $type  'success' | 'error'
     */
    protected function kunjunganResult(Request $request, Tamu $tamu, string $type, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok'      => $type === 'success',
                'message' => $message,
                'tamu'    => $tamu->kunjunganState() + ['id' => $tamu->id],
            ], $type === 'success' ? 200 : 422);
        }

        return redirect()->route($this->indexRouteName())->with($type, $message);
    }

    public function destroy(Tamu $tamu)
    {
        $nama = $tamu->nama;

        // Hapus file dokumen ZIP milik tamu ini
        if ($tamu->dokumen_zip) {
            Storage::disk('private')->delete($tamu->dokumen_zip);
        }

        $tamu->delete();

        ActivityLogger::log('delete', null, [
            'module' => 'tamu',
            'description' => "menghapus data tamu \"{$nama}\"",
        ]);

        return redirect()->route($this->indexRouteName())
            ->with('success', "Data tamu \"{$nama}\" berhasil dihapus.");
    }

    /**
     * Bangun query daftar tamu sesuai filter aktif (dipakai index,
     * export & print agar perilakunya konsisten).
     */
    private function filteredQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return Tamu::query()
            ->search($request->string('q')->toString())
            ->tanggalAntara($request->input('dari'), $request->input('sampai'))
            ->status($request->string('status')->toString())
            // Selaras index: urut jadwal kunjungan terbaru (export & print
            // harus mengikuti urutan halaman daftar).
            ->orderByDesc('tanggal_kunjungan')
            ->orderByDesc('id');
    }

    /**
     * Halaman cetak daftar tamu (dibuka di tab baru, lalu memicu dialog
     * print browser — bisa disimpan sebagai PDF). Semua URL gaya cetak
     * menghasilkan satu dokumen resmi "Laporan Buku Registrasi Tamu".
     */
    public function print(Request $request, string $style = 'excel')
    {
        $style = in_array($style, ['excel', 'pdf'], true) ? $style : 'excel';

        $tamus = $this->filteredQuery($request)->get();

        ActivityLogger::log('print', null, [
            'module'      => 'tamu',
            'description' => "mencetak data tamu gaya {$style} (" . $tamus->count() . ' baris)',
        ]);

        return view('admin.tamu.print', [
            'tamus'  => $tamus,
            'style'  => $style,
            'filter' => [
                'q'      => $request->string('q')->toString(),
                'dari'   => $request->input('dari'),
                'sampai' => $request->input('sampai'),
                'status' => $request->string('status')->toString(),
            ],
        ]);
    }

}
