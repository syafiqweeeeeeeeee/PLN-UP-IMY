@extends('layouts.karyawan')

@push('vendor_styles')
    <link rel="stylesheet" data-page href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" data-page href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
@endpush
@push('vendor_scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
@endpush

@section('title', 'Edit Pengguna — ' . ($user->name ?? '') . ' — Portal PLTU Indramayu')
@section('page-title', 'Edit Pengguna')

@php
    $isEdit          = $user !== null;

    $actor          = auth()->user();
    $actorRoleRaw  = ($actor && $actor->role) ? trim((string) $actor->role) : '';
    $actorRoleName = strtolower($actorRoleRaw);
    $actorIsSuperUser = ($actorRoleName === 'super admin' || $actorRoleName === 'admin' || ($actor->role_id ?? null) == 1);

    $targetRoleRaw = ($user && $user->role) ? trim((string) $user->role) : '';
    $isEditingSuperAdmin = ($isEdit && ($targetRoleRaw === 'Super Admin' || $targetRoleRaw === 'Admin' || ($user->role_id ?? null) == 1));

    // Tujuan tombol Kembali / Batal
    // - Edit akun yang ada: kembali ke DETAIL pengguna yang bersangkutan
    //   (halaman Edit dibuka dari ikon mata di halaman detail — Kembali
    //   bawa pengguna kembali ke sana).
    // - Super Admin / Admin utama pada mode Tambah Akun: kembali ke daftar.
    // - Admin Bidang / Non-Super Admin (self-edit): kembali ke profil sendiri.
    // - Sisa kasus: kembali ke halaman sebelumnya.
    if ($isEdit && $user?->id) {
        $backUrl   = route('karyawan.users.show', $user);
        $cancelUrl = $backUrl;
    } elseif ($actorIsSuperUser) {
        $backUrl   = route('karyawan.users.index');
        $cancelUrl = $backUrl;
    } elseif ($user?->id === $actor?->id) {
        $backUrl   = route('karyawan.users.show', $user);
        $cancelUrl = $backUrl;
    } else {
        $backUrl   = url()->previous();
        $cancelUrl = $backUrl;
    }
@endphp

@push('styles')
    <style data-page>
        .form-section { padding: 1.5rem; }
        @media (max-width: 767.98px) {
            .form-section { padding: 1rem; }
        }
    </style>
@endpush

@section('content')
    <div class="space-y-6">
        @include('karyawan.users._form', [
            'user'                  => $user,
            'roles'                 => $roles,
            'menuMatrix'            => $menuMatrix ?? [],
            'userPermissionIds'     => $userPermissionIds ?? [],
            'bidangs'               => $bidangs ?? collect(),
            'jabatans'              => $jabatans ?? collect(),
            'isEditingSuperAdmin'   => $isEditingSuperAdmin,
            'backUrl'               => $backUrl,
            'cancelUrl'             => $cancelUrl,
            'actorIsSuperUser'      => $actorIsSuperUser,
        ])
    </div>
@endsection
