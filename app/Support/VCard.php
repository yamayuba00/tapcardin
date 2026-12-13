<?php

namespace App\Support;

use App\Actions\Cards\CardView;
use App\Support\Contacts\ContactTypes;
use App\Support\Contacts\ContactValue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * TRD §10.1 — vCard 3.0: CRLF, line folding 75 oktet, escape `\` `,` `;` newline.
 */
final class VCard
{
    /** @var list<string> */
    private array $lines = [];

    public function __construct(private readonly string $fullName)
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [$fullName];
        $family = count($parts) > 1 ? array_pop($parts) : '';
        $given = implode(' ', $parts);
        $this->add('N', self::escape($family).';'.self::escape($given).';;;');
        $this->add('FN', self::escape($fullName));
    }

    /** vCard dari tampilan kartu (dipakai /c/{token}/vcard dan paket offline aplikasi): hanya field `in_vcard`; foto bila diminta. */
    public static function fromView(CardView $view, bool $withPhoto = true): self
    {
        $p = $view->profile;
        $vcard = (new self($p['display_name']))->org($p['company'])->title($p['title']);
        foreach ($view->fields as $f) {
            if (! $f['in_vcard']) {
                continue;
            }
            $type = ContactTypes::get($f['type']);
            if (! $type) {
                continue;
            }
            match ($type['vcard']) {
                'tel' => $vcard->phone($f['value'], str_starts_with($f['type'], 'whatsapp') ? 'CELL,WHATSAPP' : 'CELL'),
                'email' => $vcard->email($f['value']),
                'url', 'social' => $vcard->url(ContactValue::href($type, $f['value'], $f['meta'] ?? []) ?? $f['value']),
                'adr' => $vcard->address($f['value']),
                default => null,
            };
        }
        $vcard->note('Profil: '.config('tapcard.resolver_url').'/c/'.$view->token);
        if ($withPhoto && $p['vcard_photo_path'] && Storage::disk('public')->exists($p['vcard_photo_path'])) {
            $vcard->photoJpeg(Storage::disk('public')->get($p['vcard_photo_path']));
        }

        return $vcard;
    }

    public function org(?string $org): self
    {
        return $org ? $this->add('ORG', self::escape($org)) : $this;
    }

    public function title(?string $title): self
    {
        return $title ? $this->add('TITLE', self::escape($title)) : $this;
    }

    public function phone(string $e164, string $type = 'CELL'): self
    {
        return $this->add("TEL;TYPE=$type", self::escape($e164));
    }

    public function email(string $email): self
    {
        return $this->add('EMAIL;TYPE=INTERNET', self::escape($email));
    }

    public function url(string $url): self
    {
        return $this->add('URL', self::escape($url));
    }

    public function address(string $address): self
    {
        // ADR: PO box;extended;street;locality;region;postal;country — alamat bebas ke kolom street.
        return $this->add('ADR;TYPE=WORK', ';;'.self::escape($address).';;;;');
    }

    public function note(string $note): self
    {
        return $this->add('NOTE', self::escape($note));
    }

    public function photoJpeg(string $binary): self
    {
        return $this->add('PHOTO;ENCODING=b;TYPE=JPEG', base64_encode($binary));
    }

    public function render(): string
    {
        $out = ['BEGIN:VCARD', 'VERSION:3.0', ...$this->lines, 'END:VCARD'];

        return implode("\r\n", array_map(self::fold(...), $out))."\r\n";
    }

    /** Nama file = nama orangnya ("Rina Saputra.vcf") agar unduhan tidak terlihat mencurigakan. */
    public function filename(): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $this->fullName) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '', " .\t");
        $name = rtrim(mb_substr($name, 0, 60), ' .');

        return ($name !== '' ? $name : 'kontak').'.vcf';
    }

    /** RFC 6266: `filename` ASCII untuk peramban lama + `filename*` UTF-8 untuk nama ber-aksen. */
    public function contentDisposition(): string
    {
        $utf8 = $this->filename();
        $ascii = trim(preg_replace('/[^\x20-\x7E]|["\\\\]/', '', Str::ascii($utf8)) ?? '');

        return 'inline; filename="'.($ascii !== '' && $ascii !== '.vcf' ? $ascii : 'kontak.vcf').'"; filename*=UTF-8\'\''.rawurlencode($utf8);
    }

    private function add(string $name, string $value): self
    {
        $this->lines[] = "$name:$value";

        return $this;
    }

    public static function escape(string $v): string
    {
        return str_replace(['\\', ',', ';', "\r\n", "\n", "\r"], ['\\\\', '\\,', '\\;', '\\n', '\\n', '\\n'], $v);
    }

    /** Lipat baris > 75 oktet tanpa memotong karakter UTF-8 multi-byte. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $chunks = [];
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $chunks[] = $current;
                $current = '';
                $limit = 74; // baris lanjutan diawali satu spasi
            }
            $current .= $char;
        }
        $chunks[] = $current;

        return implode("\r\n ", $chunks);
    }
}
