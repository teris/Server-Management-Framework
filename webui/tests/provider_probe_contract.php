<?php
declare(strict_types=1);

use Smf\Sdk\Contracts\TransportInterface;
use Smf\Sdk\Http\Response;
use Smf\Sdk\Registry\ProviderRegistry;
use Smf\WebUi\Core\ProviderProbe;

require dirname(__DIR__) . '/bootstrap.php';

function probeCheck(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "provider_probe_contract failed: {$why}\n");
        exit(1);
    }
}

$hits = 0;
$transport = new class($hits) implements TransportInterface {
    public function __construct(private int &$hits) {}
    public function send(string $method, string $url, ?string $body, array $headers): Response
    {
        $this->hits++;
        $data = ['Version' => 'fixture'];
        return new Response(true, 200, $data, raw: json_encode($data, JSON_THROW_ON_ERROR));
    }
};
$config = ['providers' => [
    'docker' => ['enabled' => true, 'endpoint' => 'https://fixture.test/docker', 'auth' => []],
]];
$registry = new ProviderRegistry($config, static fn () => $transport);
ProviderProbe::reset();
$a = ProviderProbe::check('docker', $registry);
$b = ProviderProbe::check('docker', $registry);
probeCheck($a['ok'] === true && $b['ok'] === true, 'probe ok');
probeCheck($hits === 1, 'memoized within request');
$c = ProviderProbe::check('docker', $registry, true);
probeCheck($hits === 2 && $c['ok'] === true, 'fresh bypasses memo');
ProviderProbe::reset();
echo "provider_probe_contract: ok\n";
