@extends('layouts.karyawan')

@push('vendor_styles')
    <link rel="stylesheet" data-page href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" data-page href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}">
@endpush
@push('vendor_scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
@endpush

@section('title', 'Tambah Pengguna — Portal PLTU Indramayu')
@section('page-title', 'Tambah Pengguna')

@push('styles')
    <style data-page>
        /* Password strength bar — hanya aktif di halaman form pengguna */
        #passwordStrength {
            height: 4px;
            border-radius: 2px;
            background: #e5e7eb;
            margin-top: 0.5rem;
            transition: width 0.2s ease, background 0.2s ease;
        }
        .strength-text {
            font-size: 0.72rem;
            min-height: 1rem;
        }
        .perm-matrix-block { display: block; }
        .perm-matrix-wrap { overflow-x: auto; }
        .perm-matrix { min-width: 680px; }
        @media (max-width: 767.98px) {
            .form-section { padding: 1rem; }
        }
    </style>
@endpush

@section('content')
    <div class="space-y-6">
        @include('karyawan.users._form', [
            'user'              => null,
            'roles'             => $roles,
            'menuMatrix'        => $menuMatrix ?? [],
            'userPermissionIds' => [],
            'bidangs'           => $bidangs ?? collect(),
            'jabatans'          => $jabatans ?? collect(),
        ])
    </div>
@endsection
