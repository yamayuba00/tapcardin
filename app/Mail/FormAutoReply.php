<?php

namespace App\Mail;

use App\Support\Blast\BlastUnsubscribe;
use App\Support\Mail\MailLayout;
use App\Support\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Balasan otomatis formulir bio link (Pro+) ke email yang diisi pengunjung. Subjek & isi buatan pemilik kartu adalah
 * teks biasa: dirender di-escape (mail.layout `plain`, baris baru dipertahankan), tidak pernah sebagai HTML/Markdown.
 * Pengirim tampil sebagai "{nama pemilik} via TapCard"; footer menjelaskan kenapa email ini diterima + tautan berhenti.
 */
class FormAutoReply extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $email,
        public string $ownerName,
        public string $replySubject,
        public string $replyBody,
        public string $formTitle,
        public string $pageUrl,
        public ?string $respondentName = null,
    ) {
        $this->onQueue(Queues::NOTIFY);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), mb_substr($this->ownerName, 0, 60).' via TapCard'),
            subject: $this->replySubject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-replied', 'X-Auto-Response-Suppress' => 'All',
            'List-Unsubscribe' => '<'.BlastUnsubscribe::url($this->email).'>']);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.form-autoreply', text: 'mail.form-autoreply-text', with: ['mail' => $this->body()]);
    }

    public function body(): array
    {
        $paragraphs = array_values(array_filter(array_map('trim', preg_split("/\n{2,}/", $this->replyBody) ?: []), fn ($p) => $p !== ''));

        return [
            'subject' => $this->replySubject,
            'preheader' => mb_strimwidth(str_replace("\n", ' ', $this->replyBody), 0, 120, '…'),
            'title' => $this->replySubject,
            'tone' => 'default',
            'name' => $this->respondentName,
            'lines' => [],
            'plain' => $paragraphs,
            'facts' => [['Dari', $this->ownerName], ['Formulir', $this->formTitle]],
            'items' => [],
            'action' => null,
            'notes' => [],
            'footer' => MailLayout::footer($this->email, null,
                'Anda menerima email ini karena mengisi formulir "'.$this->formTitle.'" di '.$this->ownerName.' ('.$this->pageUrl.').',
                BlastUnsubscribe::url($this->email), 'Berhenti menerima email'),
        ];
    }
}
