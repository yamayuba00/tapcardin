<?php

/**
 * Buat docs/mobile/openapi.yaml (dan salinan ke mobile-app-kit/openapi.yaml bila foldernya ada) dari docs/mobile/openapi.json.
 * Sumber kanonik = JSON (server melayaninya di GET /api/mobile/v1/openapi.json; tidak ada pustaka YAML di vendor/).
 *
 *   php docs/mobile/json-to-yaml.php
 *
 * String ditulis sebagai string berkutip gaya JSON (sah di YAML 1.2), kunci sederhana tanpa kutip.
 */
$dir = __DIR__;
$spec = json_decode((string) file_get_contents("$dir/openapi.json"), false, 512, JSON_THROW_ON_ERROR);

function y_scalar(mixed $v): string
{
    return match (true) {
        $v === null => 'null',
        is_bool($v) => $v ? 'true' : 'false',
        is_int($v), is_float($v) => (string) $v,
        default => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    };
}

function y_key(string $k): string
{
    return preg_match('~^[A-Za-z_/][A-Za-z0-9_/.{}\-]*$~', $k) && ! in_array(strtolower($k), ['true', 'false', 'null', 'yes', 'no', 'on', 'off', 'y', 'n'], true)
        ? $k : json_encode($k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function y_node(mixed $v, int $indent): string
{
    $pad = str_repeat('  ', $indent);
    if ($v instanceof stdClass) {
        $v = (array) $v;
        if (! $v) {
            return " {}\n";
        }
        $out = "\n";
        foreach ($v as $k => $item) {
            $out .= $pad.y_key((string) $k).':'.y_value($item, $indent + 1);
        }

        return $out;
    }
    if (is_array($v)) {
        if (! $v) {
            return " []\n";
        }
        $out = "\n";
        foreach ($v as $item) {
            if ($item instanceof stdClass && (array) $item) {
                $body = y_node($item, $indent + 1);
                $out .= $pad.'- '.ltrim(substr($body, 1), ' ');
            } else {
                $out .= $pad.'-'.y_value($item, $indent + 1);
            }
        }

        return $out;
    }

    return ' '.y_scalar($v)."\n";
}

function y_value(mixed $v, int $indent): string
{
    return y_node($v, $indent);
}

$yaml = "# Dibuat dari docs/mobile/openapi.json — jangan sunting di sini. Jalankan: php docs/mobile/json-to-yaml.php\n";
foreach ((array) $spec as $k => $v) {
    $yaml .= y_key($k).':'.y_value($v, 1);
}
file_put_contents("$dir/openapi.yaml", $yaml);
echo "docs/mobile/openapi.yaml\n";
$kit = dirname($dir, 2).'/mobile-app-kit';
if (is_dir($kit)) {
    file_put_contents("$kit/openapi.yaml", $yaml);
    echo "mobile-app-kit/openapi.yaml\n";
}
