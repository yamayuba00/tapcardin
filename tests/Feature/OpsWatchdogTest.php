<?php

namespace Tests\Feature;

use App\Console\Commands\Health;
use App\Jobs\WorkerBeat;
use App\Support\Ops\Beat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Detak scheduler/worker, pemeriksaan kesehatan, dan penjaga cron (tapcard:watchdog). */
class OpsWatchdogTest extends TestCase
{
    use RefreshDatabase;

    public function test_checks_are_off_unless_watching(): void
    {
        config(['tapcard.ops.watch' => false]);
        $this->assertSame([], Beat::checks());
        $this->assertNotContains('Scheduler', array_column(Health::collect()['checks'], 'label'));
    }

    public function test_stale_or_missing_beats_fail_and_fresh_beats_pass(): void
    {
        config(['tapcard.ops.watch' => true, 'reverb.apps.apps.0.key' => null]);
        $by = fn () => collect(Beat::checks())->keyBy('label');

        $this->assertFalse($by()['Scheduler']['ok'], 'belum pernah berdetak');
        Beat::stamp(Beat::SCHEDULER);
        Beat::stamp(Beat::WORKER);
        $this->assertTrue($by()['Scheduler']['ok']);
        $this->assertTrue($by()['Worker antrean']['ok']);

        $this->travel(10)->minutes();
        $this->assertFalse($by()['Scheduler']['ok']);
        $this->assertFalse($by()['Worker antrean']['ok']);
    }

    public function test_worker_beat_job_stamps(): void
    {
        $this->assertNull(Beat::age(Beat::WORKER));
        (new WorkerBeat)->handle();
        $this->assertSame(0, Beat::age(Beat::WORKER));
    }

    public function test_watchdog_pings_heartbeat_when_healthy_and_fails_when_not(): void
    {
        Http::fake();
        config(['tapcard.ops.watch' => true, 'tapcard.ops.heartbeat_url' => 'https://hc.example.com/abc', 'reverb.apps.apps.0.key' => null]);

        Beat::stamp(Beat::SCHEDULER);
        Beat::stamp(Beat::WORKER);
        $this->artisan('tapcard:watchdog')->assertSuccessful();
        Http::assertSent(fn ($r) => $r->url() === 'https://hc.example.com/abc');

        Cache::flush();
        Http::fake();
        $this->artisan('tapcard:watchdog')->assertFailed();
        Http::assertSent(fn ($r) => $r->url() === 'https://hc.example.com/abc/fail');
        Http::assertNotSent(fn ($r) => $r->url() === 'https://hc.example.com/abc');
    }
}
