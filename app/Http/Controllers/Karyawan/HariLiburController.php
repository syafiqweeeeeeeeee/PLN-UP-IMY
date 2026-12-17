<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Admin\HariLiburController as BaseHariLiburController;

/**
 * HariLiburController (Portal Karyawan) — konteks akses Portal Karyawan
 * untuk manajemen Hari Libur. Seluruh logic dipakai ulang dari
 * Admin\HariLiburController; subclass ini hanya mengganti view
 * (layouts.karyawan) dan tujuan redirect ke route karyawan.hari-libur.*.
 */
class HariLiburController extends BaseHariLiburController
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
