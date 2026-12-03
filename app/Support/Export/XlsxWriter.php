<?php

namespace App\Support\Export;

use RuntimeException;

/**
 * Penulis XLSX tanpa dependensi (tidak butuh ext-zip): tiap sheet ditulis bertahap ke berkas sementara (hemat memori untuk puluhan ribu baris),
 * lalu dirakit menjadi paket OOXML (zip). Teks disimpan sebagai inline string, jadi nilai berawalan = + - \ tidak pernah dianggap rumus.
 * Baris judul tebal & dibekukan; lebar kolom menyesuaikan isi (maks. 48 karakter).
 */
final class XlsxWriter
{
    private const MAX_ROWS = 1_048_000; // batas baris Excel 1.048.576

    /** \var list<array{name:string, path:string, rows:int, widths:array<int,int>}> */
    private array $sheets = [];

    public function __destruct()
    {
        foreach ($this->sheets as $s) {
            \unlink($s['path']);
        }
    }

    /**
     * \param  list<string>  $headers
     * \param  iterable<array<int, scalar|null>>  $rows
     */
    public function addSheet(string $name, array $headers, iterable $rows): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $fh = fopen($path, 'wb');
        $widths = [];
        $n = 0;
        $write = function (array $row, bool $head) use ($fh, &$widths, &$n): void {
            $n++;
            $xml = '<row r="'.$n.'">';
            foreach (array_values($row) as $i => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $ref = self::col($i).$n;
                if (is_int($v) || is_float($v)) {
                    $xml .= '<c r="'.$ref.'"><v>'.(is_float($v) ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : $v).'</v></c>';
                    $len = strlen((string) $v);
                } else {
                    $t = self::xml((string) $v);
                    $xml .= '<c r="'.$ref.'" t="inlineStr"'.($head ? ' s="1"' : '').'><is><t xml:space="preserve">'.$t.'</t></is></c>';
                    $len = mb_strlen((string) $v);
                }
                if ($n <= 200) {
                    $widths[$i] = min(48, max($widths[$i] ?? 8, $len + 2));
                }
            }
            fwrite($fh, $xml.'</row>');
        };
        $write($headers, true);
        foreach ($rows as $row) {
            if ($n >= self::MAX_ROWS) {
                break;
            }
            $write($row, false);
        }
        fclose($fh);
        $this->sheets[] = ['name' => $this->uniqueName($name), 'path' => $path, 'rows' => $n, 'widths' => $widths];
    }

    public function save(string $path): void
    {
        if (! $this->sheets) {
            throw new RuntimeException('Tidak ada sheet.');
        }
        $zip = new ZipStore($path);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach ($this->sheets as $i => $_) {
            $ct .= '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $zip->addString('[Content_Types].xml', $ct.'</Types>');
        $zip->addString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');

        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $s) {
            $id = $i + 1;
            $wb .= '<sheet name="'.self::xml($s['name']).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
            $rels .= '<Relationship Id="rId'.$id.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $zip->addString('xl/workbook.xml', $wb.'</sheets></workbook>');
        $zip->addString('xl/_rels/workbook.xml.rels', $rels);
        $zip->addString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');

        foreach ($this->sheets as $i => $s) {
            $cols = '';
            foreach ($s['widths'] as $c => $w) {
                $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';
            }
            $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                .($cols ? '<cols>'.$cols.'</cols>' : '').'<sheetData>';
            $zip->addStream('xl/worksheets/sheet'.($i + 1).'.xml', $s['path'], $head, '</sheetData></worksheet>');
        }
        $zip->close();
    }

    /** Nama sheet Excel: maks. 31 karakter, tanpa []:*?/\\, unik tanpa memedulikan huruf besar/kecil. */
    private function uniqueName(string $name): string
    {
        $base = trim(mb_substr(preg_replace('#[\[\]:*?/\\\\]#u', ' ', $name), 0, 28)) ?: 'Sheet';
        $taken = array_map(fn ($s) => mb_strtolower($s['name']), $this->sheets);
        $out = $base;
        for ($i = 2; in_array(mb_strtolower($out), $taken, true); $i++) {
            $out = $base.' '.$i;
        }

        return $out;
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    /** Escape XML + buang karakter kontrol yang tidak sah di XML 1.0. */
    private static function xml(string $v): string
    {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v) ?? '';

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
