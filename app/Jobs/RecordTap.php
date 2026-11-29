<?php

namespace App\Jobs;

use App\Actions\Events\EventForCard;
use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\Tap;
use App\Models\TeamMember;
use App\Support\Analytics\CardDims;
use App\Support\Notify;
use App\Support\Queues;
use App\Support\Webhooks\WebhookPayload;
use App\Support\Webhooks\Webhooks;
use App\Tenancy\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** Antrean `taps` (BSD §7.3): simpan tap, perbarui last_tap_at, notifikasi pemegang. */
class RecordTap implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public function __construct(
        public int $tenantId,
        public int $cardId,
        public TapContext $ctx,
    ) {
        $this->onQueue(Queues::TAPS);
    }

    public function handle(): void
    {
        $this->enterTenant();
        $card = Card::find($this->cardId);
        if (! $card) {
            return;
        }
        $at = Carbon::parse($this->ctx->at);
        // job lama di antrean (sebelum ada id) tetap jalan; percobaan ulang setelah tap tersimpan → berhenti, tanpa dobel
        $requestId = isset($this->ctx->id) ? $this->ctx->id : null;
        if ($requestId && Tap::where('request_id', $requestId)->where('created_at', $at)->exists()) {
            return;
        }

        // event kartu (di-assign & sedang berlangsung) atau Mode Event pemegang
        $eventId = EventForCard::at($this->tenantId, $card->id, $card->holder_user_id, $at)?->id;
        $teamId = $card->holder_user_id
            ? TeamMember::where('user_id', $card->holder_user_id)->orderBy('created_at')->value('team_id')
            : null;

        try {
            $tap = Tap::create([
                'request_id' => $requestId,
                'tenant_id' => $this->tenantId,
                'card_id' => $card->id,
                'profile_id' => $card->profile_id,
                'holder_user_id' => $card->holder_user_id,
                'team_id' => $teamId,
                'source' => $this->ctx->source,
                'sun_result' => $this->ctx->sunResult,
                'event_id' => $eventId,
                'ip_hash' => $this->ctx->ipHash,
                'visitor_hash' => $this->ctx->visitorHash,
                'country' => $this->ctx->country,
                'city' => $this->ctx->city,
                'device' => $this->ctx->device,
                'browser' => $this->ctx->browser,
                'channel' => $channel = $this->ctx->channel ?? CardDims::channel($this->ctx->source, false, $card->isDigital()),
                'utm_source' => $this->ctx->utmSource ?? null,
                'utm_medium' => $this->ctx->utmMedium ?? null,
                'utm_campaign' => $this->ctx->utmCampaign ?? null,
                'created_at' => $at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // dua worker menjalankan job yang sama bersamaan
        }

        Card::whereKey($card->id)->update(['last_tap_at' => $at]);
        // analitik lanjutan: ringkasan harian per dimensi (hanya tap yang lolos filter bot & dedupe sampai ke sini)
        CardDims::add($this->tenantId, $card->id, $at, [
            'channel' => $channel, 'device' => $this->ctx->device, 'city' => $this->ctx->city,
            'utm_source' => $this->ctx->utmSource ?? null, 'utm_medium' => $this->ctx->utmMedium ?? null, 'utm_campaign' => $this->ctx->utmCampaign ?? null,
        ]);
        Webhooks::emit($this->tenantId, 'tap.recorded', fn () => ['card' => WebhookPayload::cardRef($card), 'holder' => WebhookPayload::user($card->loadMissing('holder')->holder),
            'source' => $this->ctx->source, 'city' => $this->ctx->city, 'country' => $this->ctx->country,
            'device' => $this->ctx->device, 'browser' => $this->ctx->browser, 'at' => $at->toIso8601String()]);

        if (! $card->holder_user_id) {
            return;
        }
        $data = ['card' => $card->card_token, 'label' => $card->label, 'city' => $this->ctx->city, 'source' => $this->ctx->source, 'tap_id' => $tap->id, 'at' => $at->toIso8601String()];
        match ($card->status) {
            CardStatus::Active => Notify::tap($card->holder_user_id, $this->tenantId, $data), // digabung per kartu per 60 menit
            CardStatus::Lost => Notify::user($card->holder_user_id, $this->tenantId, 'lost_card_tapped', $data),
            default => null,
        };
    }
}
