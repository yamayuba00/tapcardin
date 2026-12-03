<?php

/**
 * Bagi tes PHP ke beberapa pecahan agar CI berjalan paralel (tiap pecahan = job + database sendiri).
 *   php scripts/phpunit-shard.php 2 4      → tulis phpunit.shard.xml berisi pecahan ke-2 dari 4
 *   vendor/bin/phpunit -c phpunit.shard.xml
 * Pembagian menyeimbangkan ukuran file (file besar dibagikan dulu ke pecahan yang paling ringan).
 */
[$index, $total] = [(int) ($argv[1] ?? 1), (int) ($argv[2] ?? 1)];
if ($index < 1 || $index > $total) {
    fwrite(STDERR, "Pecahan tidak valid\n");
    exit(1);
}
$root = dirname(__DIR__);
$files = [];
foreach (['tests/Unit', 'tests/Feature'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
        if (str_ends_with($f->getFilename(), 'Test.php')) {
            $files[substr($f->getPathname(), strlen($root) + 1)] = $f->getSize();
        }
    }
}
arsort($files);
$load = array_fill(1, $total, 0);
$mine = [];
foreach ($files as $path => $size) {
    asort($load);
    $to = array_key_first($load);
    $load[$to] += $size;
    if ($to === $index) {
        $mine[] = str_replace('\\', '/', $path);
    }
}
sort($mine);

$dom = new DOMDocument;
$dom->preserveWhiteSpace = false;
$dom->formatOutput = true;
$dom->load("$root/phpunit.xml");
$suites = $dom->getElementsByTagName('testsuites')->item(0);
while ($suites->firstChild) {
    $suites->removeChild($suites->firstChild);
}
$suite = $dom->createElement('testsuite');
$suite->setAttribute('name', "shard-$index-of-$total");
foreach ($mine as $path) {
    $suite->appendChild($dom->createElement('file', $path));
}
$suites->appendChild($suite);
$dom->documentElement->setAttribute('bootstrap', 'vendor/autoload.php');
$dom->save("$root/phpunit.shard.xml");
echo count($mine)." file tes di pecahan $index/$total\n";
