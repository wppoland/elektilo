<?php
/**
 * Run: php tests/config-island-check.php
 * The quiz must take its config only from the template's own <script type="application/json">
 * island and must refuse a REST address on another origin. Both guard the same thing: whoever can
 * place markup on the page must not be able to choose where the quiz sends its nonce and from
 * where it takes the HTML it writes into the page.
 */

declare(strict_types=1);

$root  = dirname(__DIR__);
$js    = (string) file_get_contents($root . '/assets/js/finder.js');
$tpl   = (string) file_get_contents($root . '/templates/finder.php');
$fails = 0;

if (! str_contains($js, "querySelector('script[type=\"application/json\"][data-finder-config]')")) {
    $fails++;
    echo "FAIL the config is read from any element carrying the attribute, not only the script island\n";
}
if (! str_contains($js, 'restUrl.origin !== window.location.origin')) {
    $fails++;
    echo "FAIL the REST address is used without checking it points at this site\n";
}
if (str_contains($js, "config.restUrl + (config.restUrl.indexOf('?')")) {
    $fails++;
    echo "FAIL the request is still built by gluing the raw config value together\n";
}
// The template has to keep producing what the script now insists on.
if (! str_contains($tpl, '<script type="application/json" data-finder-config>')) {
    $fails++;
    echo "FAIL the template no longer prints the script island the quiz looks for\n";
}

echo $fails === 0 ? "ok\n" : "FAILS: $fails\n";
exit($fails === 0 ? 0 : 1);
