<?php

$x = simplexml_load_file('._cov84/coverage-php-8.4.xml');
$files = [];

$visit = static function (SimpleXMLElement $node) use (&$files, &$visit): void {
    foreach ($node->file as $f) {
        $n = str_replace('\\', '/', (string) $f['name']);
        if (! str_contains($n, '/modules/Identity/')) {
            continue;
        }
        $s = 0;
        $c = 0;
        foreach ($f->line as $l) {
            if ((string) $l['type'] === 'stmt') {
                $s++;
                if ((int) $l['count'] > 0) {
                    $c++;
                }
            }
        }
        if ($s > 0) {
            $m = $s - $c;
            if ($m > 0) {
                $files[] = [$m, $s, $c, basename($n), $n];
            }
        }
    }
    foreach ($node->package as $p) {
        $visit($p);
    }
};

$visit($x->project);
usort($files, fn ($a, $b) => $b[0] <=> $a[0]);
echo 'files with misses: '.count($files).PHP_EOL;
$totalMiss = array_sum(array_column($files, 0));
echo "total miss stmts: {$totalMiss}".PHP_EOL;
foreach (array_slice($files, 0, 40) as $r) {
    echo sprintf("%3d miss / %4d (%5.1f%%) %s\n", $r[0], $r[1], 100 * $r[2] / $r[1], $r[3]);
}
