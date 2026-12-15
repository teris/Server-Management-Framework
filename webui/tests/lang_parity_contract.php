<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

function langKeys(string $path): array
{
    $xml = simplexml_load_file($path, 'SimpleXMLElement', LIBXML_NONET);
    if ($xml === false) {
        throw new RuntimeException('xml_unreadable:' . $path);
    }
    $keys = [];
    foreach ($xml->children() as $child) {
        $keys[$child->getName()] = true;
    }
    $list = array_keys($keys);
    sort($list);
    return $list;
}

function langParityCheck(bool $ok, string $why): void
{
    if (!$ok) {
        throw new RuntimeException($why);
    }
}

$root = dirname(__DIR__);
$coreDe = langKeys($root . '/lang/de.xml');
$coreEn = langKeys($root . '/lang/en.xml');
$missingEn = array_values(array_diff($coreDe, $coreEn));
$missingDe = array_values(array_diff($coreEn, $coreDe));
langParityCheck($missingEn === [] && $missingDe === [], 'core lang key mismatch de→en=' . implode(',', $missingEn) . ' en→de=' . implode(',', $missingDe));
langParityCheck(count($coreDe) > 100, 'core lang has keys');

$modules = 0;
foreach (glob($root . '/src/Modules/*/lang') ?: [] as $langDir) {
    $module = basename(dirname($langDir));
    if (str_starts_with($module, '_')) {
        continue;
    }
    $deFile = $langDir . '/de.xml';
    $enFile = $langDir . '/en.xml';
    langParityCheck(is_file($deFile) && is_file($enFile), $module . ' missing de/en xml');
    $de = langKeys($deFile);
    $en = langKeys($enFile);
    $missEn = array_values(array_diff($de, $en));
    $missDe = array_values(array_diff($en, $de));
    langParityCheck($missEn === [] && $missDe === [], $module . ' lang key mismatch de→en=' . implode(',', $missEn) . ' en→de=' . implode(',', $missDe));
    $modules++;
}
langParityCheck($modules >= 5, 'module lang sets checked');

echo "Language DE/EN key parity passed ({$modules} modules + core).\n";
