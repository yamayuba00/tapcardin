<?php

use App\Jobs\WorkerBeat;
use App\Support\Ops\Beat;
use Illuminate\Support\Facades\Schedule;

/* BSD §7.5 — jadwal (WIB). Dijalankan oleh `php artisan schedule:work` di Supervisor. */
Schedule::command('tapcard:aggregate-stats')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tapcard:reminders')->everyMinute()->withoutOverlapping();
Schedule::command('tapcard:expire-invoices')->everyMinute()->withoutOverlapping();
Schedule::command('tapcard:expire-orders')->hourly()->withoutOverlapping();
Schedule::command('tapcard:payments-reconcile')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tapcard:payments-stuck')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tapcard:subscriptions')->dailyAt('01:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:aggregate-stats --days=2')->dailyAt('00:30')->timezone('Asia/Jakarta');
Schedule::command('tapcard:partitions')->dailyAt('02:00')->timezone('Asia/Jakarta');
Schedule::command('tapcard:uptime')->everyTenSeconds()->withoutOverlapping(2);
Schedule::command('tapcard:alert')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tapcard:backup')->dailyAt('02:15')->timezone('Asia/Jakarta')->withoutOverlapping()->when(fn () => (bool) config('tapcard.backup.disk'));
Schedule::command('tapcard:prune')->dailyAt('03:30')->timezone('Asia/Jakarta');
Schedule::command('tapcard:card-periods')->dailyAt('01:20')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:checkouts-prune')->dailyAt('03:40')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:domains-recheck')->dailyAt('04:10')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:tickets-autoclose')->dailyAt('03:00')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:orders-autodeliver')->dailyAt('03:20')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('tapcard:blasts')->everyMinute()->withoutOverlapping();
Schedule::command('tapcard:webhooks-sweep')->everyFiveMinutes()->withoutOverlapping();

// detak proses latar → dibaca tapcard:health & tapcard:watchdog (cron sistem)
Schedule::call(fn () => Beat::stamp(Beat::SCHEDULER))->everyMinute()->name('ops-beat-scheduler');
Schedule::job(new WorkerBeat)->everyMinute()->name('ops-beat-worker');
