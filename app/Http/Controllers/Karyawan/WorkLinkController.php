<?php

namespace App\Http\Controllers\Karyawan;

use App\Http\Controllers\Admin\WorkLinkController as BaseWorkLinkController;

/**
 * WorkLinkController (Portal Karyawan) — konteks akses Portal Karyawan
 * untuk manajemen Link Kerja. Seluruh logic dipakai ulang dari
 * Admin\WorkLinkController; subclass ini hanya mengganti view
 * (layouts.karyawan) dan tujuan redirect ke route karyawan.work-links.*.
 */
class WorkLinkController extends BaseWorkLinkController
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
