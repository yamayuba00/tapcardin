<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Unduhan paket Konektor NFC USB dari halaman Stasiun encode. */
class NfcConnectorDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function file(): string
    {
        return storage_path('app/nfc-bridge/TapCard-NFC-Konektor.zip');
    }

    protected function setUp(): void
    {
        parent::setUp();
        @unlink($this->file());
    }

    protected function tearDown(): void
    {
        @unlink($this->file());
        parent::tearDown();
    }

    public function test_download_needs_production_permission_and_the_uploaded_file(): void
    {
        $this->actingAs($this->makeStaff('finance', 'fin@tapcard.test', 'Fin'), 'staff');
        $this->json('GET', $this->host('panel', '/api/stations/connector'))->assertForbidden();

        $this->actingAs($this->makeStaff('production', 'prod@tapcard.test', 'Produksi'), 'staff');
        $this->json('GET', $this->host('panel', '/api/stations/connector'))->assertNotFound();

        @mkdir(dirname($this->file()), 0775, true);
        file_put_contents($this->file(), 'PK-fake');
        $this->get($this->host('panel', '/api/stations/connector'))->assertOk()->assertDownload('TapCard-NFC-Konektor.zip');
    }
}
