<?php
/**
 * Run: php tests/block-registration-check.php
 * Both block folders must describe a block the editor can load: the new name and the one pages
 * written before the rename still carry. A missing or renamed file breaks those pages silently.
 */

declare(strict_types=1);

$root  = dirname(__DIR__);
$fails = 0;
$want  = ['elektilo' => 'plogins/elektilo', 'finder' => 'plogins/finder'];

foreach ($want as $dir => $name) {
    $path = $root . '/blocks/' . $dir;
    $json = $path . '/block.json';
    if (! is_file($json)) {
        $fails++;
        echo "FAIL blocks/$dir/block.json missing\n";
        continue;
    }
    $meta = json_decode((string) file_get_contents($json), true);
    if (($meta['name'] ?? '') !== $name) {
        $fails++;
        echo "FAIL blocks/$dir names " . var_export($meta['name'] ?? null, true) . ", want $name\n";
    }
    $script = (string) ($meta['editorScript'] ?? '');
    $file   = $path . '/' . substr($script, strlen('file:./'));
    if (! str_starts_with($script, 'file:./') || ! is_file($file)) {
        $fails++;
        echo "FAIL blocks/$dir editorScript $script does not point at a file in the block folder\n";
        continue;
    }
    if (! str_contains((string) file_get_contents($file), "registerBlockType( '$name'")) {
        $fails++;
        echo "FAIL blocks/$dir editor.js does not register $name\n";
    }
    if (! is_file($path . '/editor.asset.php')) {
        $fails++;
        echo "FAIL blocks/$dir has no editor.asset.php, so the editor gets no dependencies\n";
    }
}

// The old name must stay out of the inserter: it exists for pages that already use it.
$old = json_decode((string) file_get_contents($root . '/blocks/finder/block.json'), true);
if (($old['supports']['inserter'] ?? true) !== false) {
    $fails++;
    echo "FAIL the old block name is still offered in the inserter\n";
}

// The service has to register both, or the pages show nothing.
$service = (string) file_get_contents($root . '/src/Service/FinderService.php');
if (! str_contains($service, "foreach (['elektilo', 'finder'] as \$block)")) {
    $fails++;
    echo "FAIL FinderService does not register both block folders\n";
}

echo $fails === 0 ? "ok\n" : "FAILS: $fails\n";
exit($fails === 0 ? 0 : 1);
