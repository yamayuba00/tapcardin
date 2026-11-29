<?php

namespace Tests\Feature;

use App\Jobs\BroadcastNotification;
use App\Jobs\DeliverWebhook;
use App\Jobs\FinalizeBatchBundle;
use App\Jobs\GenerateBatchChunk;
use App\Jobs\ImportLeadsCsv;
use App\Jobs\RebuildFormStats;
use App\Jobs\RecordTap;
use App\Jobs\SendAnnouncement;
use App\Jobs\SendBlastBatch;
use App\Jobs\SendEmailBlast;
use App\Jobs\TapContext;
use App\Jobs\VerifyDomain;
use App\Mail\NotificationMail;
use App\Support\Queues;
use Tests\TestCase;

/** Setiap job/mailable antre menyebut antreannya sendiri; antrean massal tidak berbagi worker dengan notifikasi. */
class QueuePriorityTest extends TestCase
{
    public function test_every_job_lands_on_its_priority_queue(): void
    {
        $ctx = new TapContext('nfc', null, 'ip', 'v', null, null, 'mobile', null, now()->toIso8601String());
        $mail = fn (string $type) => new NotificationMail($type, [], 'Rina', 'https://app.example.test');
        $expect = [
            [new RecordTap(1, 1, $ctx), 'taps', null],
            [$mail('password_reset'), 'critical', null],
            [$mail('lost_card_tapped'), 'critical', null],
            [$mail('lead_new'), 'notify', null],
            [new VerifyDomain(1), 'default', null],
            [new BroadcastNotification(1, 'u', null), 'broadcast', null],
            [new DeliverWebhook(1), 'webhooks', null],
            [new SendEmailBlast(1), 'mail', 'long'],
            [new SendBlastBatch(1, [1]), 'mail', 'long'],
            [new ImportLeadsCsv(1, 1), 'low', 'long'],
            [new GenerateBatchChunk(1, 1, 50), 'low', 'long'],
            [new FinalizeBatchBundle(1), 'low', 'long'],
            [new SendAnnouncement(1), 'low', 'long'],
            [new RebuildFormStats('01J00000000000000000000001'), 'low', 'long'],
        ];
        foreach ($expect as [$job, $queue, $connection]) {
            $this->assertSame($queue, $job->queue, $job::class);
            $this->assertSame($connection, $job->connection, $job::class);
        }
    }

    public function test_workers_keep_bulk_queues_apart_from_notifications(): void
    {
        $workers = config('tapcard.queues.workers');
        $main = $workers['tapcard-queue'];
        $this->assertSame(['critical', 'taps', 'notify', 'default'], $main, 'urutan = prioritas');
        foreach (['mail', 'low', 'webhooks', 'broadcast'] as $bulk) {
            $this->assertNotContains($bulk, $main, "$bulk punya worker sendiri");
        }
        $this->assertContains('mail', $workers['tapcard-mail']);

        // supervisor mengikuti config
        $conf = file_get_contents(base_path('deploy/supervisor/tapcard.conf'));
        $this->assertStringContainsString('--queue=critical,taps,notify,default ', $conf);
        $this->assertStringContainsString('queue:work long --queue=mail ', $conf);
        $this->assertStringContainsString('queue:work long --queue=low,leads,render ', $conf);
        $this->assertContains('critical', Queues::all());
        $this->assertContains('leads', Queues::all(), 'antrean lama tetap dipantau');
    }
}
