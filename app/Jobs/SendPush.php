<?php

namespace App\Jobs;

use App\Models\MobileToken;
use App\Support\Push\Fcm;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Kirim satu notifikasi sebagai push ke semua perangkat pengguna. Token yang sudah mati dihapus; gangguan sementara diulang. */
class SendPush implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @param  array<string,string>  $data */
    public function __construct(public int $userId, public string $title, public string $body, public array $data = [])
    {
        $this->onQueue(Queues::NOTIFY);
    }

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(): void
    {
        $retry = false;
        MobileToken::where('user_id', $this->userId)->whereNull('revoked_at')->whereNotNull('push_token')->each(function (MobileToken $t) use (&$retry) {
            $r = Fcm::send($t->push_token, $this->title, $this->body, $this->data);
            if ($r === Fcm::INVALID) {
                $t->update(['push_token' => null, 'push_platform' => null]);
            } elseif ($r === Fcm::RETRY) {
                $retry = true;
            }
        });
        if ($retry) {
            $this->release($this->backoff()[min($this->attempts() - 1, 1)]);
        }
    }
}
