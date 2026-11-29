<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\PengamanKoneksiUji;

abstract class TestCase extends BaseTestCase
{
    /** Pengaman dijalankan sesudah aplikasi dibangun dan SEBELUM trait seperti RefreshDatabase menyentuh database. */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        $config = $this->app['config'];
        PengamanKoneksiUji::periksa(
            (array) $config->get('database.connections.'.$config->get('database.default')),
            (array) $config->get('udd.db_test_diizinkan', []),
            PengamanKoneksiUji::portDiizinkan()
        );
    }
}
