<?php
$file = __DIR__ . '/sunplex-premium-sliders.php';
$lines = file($file);

$matches = [];
foreach ($lines as $i => $line) {
    if (strpos($line, 'sp_live_search') !== false || strpos($line, 'sp-search-field') !== false) {
        $matches[] = ($i + 1) . ": " . trim($line);
    }
}

echo "Found matches: " . count($matches) . "\n";
print_r(array_slice($matches, 0, 50));
