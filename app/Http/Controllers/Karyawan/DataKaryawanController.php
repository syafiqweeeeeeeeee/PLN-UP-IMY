<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Admin\DataKaryawanController as BaseDataKaryawanController;

/**
 * DataKaryawanController (Portal Karyawan) — konteks akses Portal
 * Karyawan untuk master Data Karyawan. Seluruh logic dipakai ulang dari
 * Admin\DataKaryawanController; subclass ini hanya mengganti view
 * (layouts.karyawan) dan tujuan redirect ke route
 * karyawan.karyawan_data.*.
 */
class DataKaryawanController extends BaseDataKaryawanController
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
