<?php
declare(strict_types=1);

/**
 * N13 Quality Gates aggregator – wires orphan contracts into the CI entry path.
 */

use Smf\WebUi\Core\WebUiVersion;

require dirname(__DIR__) . '/bootstrap.php';

function qgCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "quality_gates_contract failed: {$why}\n");
        exit(1);
    }
}

$project = dirname(__DIR__, 2);
qgCheck(version_compare(WebUiVersion::VERSION, '5.1.4', '>='), 'webui >= 5.1.4');
$versions = json_decode((string) file_get_contents($project . '/VERSIONS.json'), true, flags: JSON_THROW_ON_ERROR);
qgCheck(version_compare((string) ($versions['webui'] ?? '0'), '5.1.4', '>='), 'VERSIONS.json webui >= 5.1.4');
qgCheck(($versions['sdk'] ?? '') === '5.0.1', 'SDK unchanged');
qgCheck(is_file($project . '/docs/de/quality-gates.html') && is_file($project . '/docs/en/quality-gates.html'), 'quality docs');
qgCheck(is_file($project . '/docs/de/getting-started.html') && is_file($project . '/docs/en/getting-started.html'), 'getting-started');
qgCheck(is_file($project . '/CONTRIBUTING.md'), 'CONTRIBUTING');

$workflow = (string) file_get_contents($project . '/.github/workflows/security.yml');
qgCheck(str_contains($workflow, 'sdk_parity'), 'CI sdk_parity job');
qgCheck(str_contains($workflow, 'performance_smoke') || str_contains($workflow, 'performance_budget_smoke.php'), 'CI performance smoke');
qgCheck(str_contains($workflow, "'8.3'") && str_contains($workflow, "'8.4'") && str_contains($workflow, "'8.5'"), 'PHP matrix 8.3–8.5');
qgCheck(!str_contains($workflow, "'8.2'"), 'PHP matrix not lowered');

$run = (string) file_get_contents(__DIR__ . '/run.php');
qgCheck(str_contains($run, 'performance_cache_contract.php'), 'run.php includes performance_cache');
qgCheck(str_contains($run, 'performance_budget_smoke.php'), 'run.php includes budget smoke');
qgCheck(str_contains($run, 'extensions_contract.php'), 'run.php includes extensions');
qgCheck(str_contains($run, 'observability_contract.php'), 'run.php includes observability');
qgCheck(str_contains($run, 'events_jobs_contract.php'), 'run.php includes events_jobs');
qgCheck(str_contains($run, 'schema_governance_contract.php'), 'run.php includes schema_governance');
qgCheck(str_contains($run, 'fleet_contract.php'), 'run.php includes fleet');
qgCheck(str_contains($run, 'docker_deepening_contract.php'), 'run.php includes docker_deepening');
qgCheck(str_contains($run, 'modules_manifest_contract.php'), 'run.php includes modules_manifest');
qgCheck(str_contains($run, 'docs_dx_contract.php'), 'run.php includes docs_dx');

echo "quality_gates_contract: ok\n";
