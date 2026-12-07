<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tagihan (BSD `invoices`): langganan paket; pesanan kartu/lanyard menyusul modul pesanan. */
class Invoice extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lines' => 'array', 'billing_snapshot' => 'array',
            'issued_at' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime', 'expires_at' => 'datetime',
            'payment_url_expires_at' => 'datetime', 'payment_attempts' => 'integer', 'payment_returned_at' => 'datetime',
        ];
    }

    /** Link bayar yang masih hidup (≥ 2 menit lagi); null = harus dibuat baru. Simulator tidak berumur. */
    public function livePaymentUrl(): ?string
    {
        if (! $this->payment_url || ! $this->isPayable()) {
            return null;
        }
        if ($this->payment_provider === 'simulator') {
            return $this->payment_url;
        }

        return $this->payment_url_expires_at?->isAfter(now()->addMinutes(2)) ? $this->payment_url : null;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    /**
     * Pengguna sudah kembali dari halaman bayar gateway tetapi kabar lunas belum masuk: jangan bayar ulang, batalkan, atau
     * kedaluwarsakan invoice ini. Jendela dibatasi (payment.confirm_window_minutes) agar tidak menggantung selamanya.
     */
    public function awaitingConfirmation(): bool
    {
        return $this->payment_returned_at !== null && $this->status !== 'paid'
            && $this->payment_returned_at->gt(now()->subMinutes((int) config('payment.confirm_window_minutes', 60)));
    }

    /** Tandai kembali dari gateway (hanya bila pembayaran memang pernah dimulai & belum lunas). */
    public function markReturned(): void
    {
        if ($this->payment_ref && in_array($this->status, ['issued', 'overdue'], true) && ! $this->awaitingConfirmation()) {
            $this->update(['payment_returned_at' => now()]);
        }
    }

    /**
     * Pengguna meninggalkan pembayaran (batal / kedaluwarsa di halaman gateway): invoice yang belum dibayar langsung `void`,
     * tidak menunggu batas waktu. Tidak menyentuh invoice yang sudah lunas atau yang pembayarannya sedang dikonfirmasi.
     * Aman: bila uang ternyata masuk lewat tautan lama, ApplyPayment mengantrekannya sebagai "perlu tinjauan" (bukan hilang).
     */
    public function abandon(): bool
    {
        if (! in_array($this->status, ['issued', 'overdue'], true) || $this->awaitingConfirmation()) {
            return false;
        }

        return (bool) static::acrossTenants()->whereKey($this->id)->whereIn('status', ['issued', 'overdue'])->update(['status' => 'void']);
    }

    public function isPayable(): bool
    {
        // lewat batas waktu bayar = tidak berlaku walau tapcard:expire-invoices belum sempat membatalkannya
        return in_array($this->status, ['issued', 'overdue'], true) && ! $this->expires_at?->isPast();
    }
}
