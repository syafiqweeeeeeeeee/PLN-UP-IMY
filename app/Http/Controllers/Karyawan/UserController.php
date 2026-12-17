<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Admin\UserController as BaseUserController;

/**
 * UserController (Portal Karyawan) — konteks akses Portal Karyawan untuk
 * manajemen Pengguna. Seluruh logic dipakai ulang dari
 * Admin\UserController; subclass ini hanya mengganti view
 * (layouts.karyawan) dan tujuan redirect ke route karyawan.users.*.
 */
class UserController extends BaseUserController
{
    protected function viewPrefix(): string
    {
        return 'karyawan';
    }

    protected function routePrefix(): string
    {
        return 'karyawan';
    }
}
