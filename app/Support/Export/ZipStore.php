<?php

namespace App\Support\Export;

use RuntimeException;

/** Penulis zip minimal (tanpa ext-zip): entri di-deflate (bila zlib ada) atau disimpan apa adanya; cukup untuk paket XLSX. */
final class ZipStore
{
    /** \var resource */
    private $fh;

    /** \var list<array{name:string, crc:int, csize:int, size:int, method:int, offset:int}> */
    private array $entries = [];

    private int $offset = 0;

    public function __construct(string $path)
    {
        $fh = fopen($path, 'wb');
        if (! $fh) {
            throw new RuntimeException('Tidak bisa menulis berkas ekspor.');
        }
        $this->fh = $fh;
    }

    public function addString(string $name, string $data): void
    {
        $this->entry($name, $data);
    }

    /** Isi entri = $head + isi berkas + $tail (dibaca sekaligus; sheet ekspor dibatasi ukurannya). */
    public function addStream(string $name, string $file, string $head = '', string $tail = ''): void
    {
        $this->entry($name, $head.file_get_contents($file).$tail);
    }

    public function close(): void
    {
        $start = $this->offset;
        foreach ($this->entries as $e) {
            $name = $e['name'];
            $this->put(pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0x0800, $e['method'], 0, 0x21, $e['crc'], $e['csize'], $e['size'], strlen($name), 0, 0, 0, 0, 0, $e['offset']).$name);
        }
        $size = $this->offset - $start;
        $this->put(pack('VvvvvVVv', 0x06054B50, 0, 0, count($this->entries), count($this->entries), $size, $start, 0));
        fclose($this->fh);
    }

    private function entry(string $name, string $data): void
    {
        $crc = crc32($data);
        $size = strlen($data);
        $method = 0;
        $body = $data;
        if (function_exists('gzdeflate') && $size > 64 && ($z = gzdeflate($data, 6)) !== false && strlen($z) < $size) {
            $method = 8;
            $body = $z;
        }
        $offset = $this->offset;
        // 0x0800 = nama berkas UTF-8; waktu/tanggal DOS tetap (0x21 = 1980-01-01) agar keluaran deterministik
        $this->put(pack('VvvvvvVVVvv', 0x04034B50, 20, 0x0800, $method, 0, 0x21, $crc, strlen($body), $size, strlen($name), 0).$name.$body);
        $this->entries[] = ['name' => $name, 'crc' => $crc, 'csize' => strlen($body), 'size' => $size, 'method' => $method, 'offset' => $offset];
    }

    private function put(string $bytes): void
    {
        fwrite($this->fh, $bytes);
        $this->offset += strlen($bytes);
    }
}
