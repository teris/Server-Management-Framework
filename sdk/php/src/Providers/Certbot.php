<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Http\Response;

final class Certbot
{
    public function __construct(private readonly array $config) {}

    public function request(string $method, string $endpoint, mixed $payload): Response
    {
        $path = explode('?', $endpoint, 2)[0];
        $parameters = is_array($payload) ? $payload : [];
        $name = $parameters['certificateId'] ?? null;
        if (preg_match('~^/certificates/([a-zA-Z0-9][a-zA-Z0-9_.-]*)(/archive)?$~D', $path, $match)
            && $path !== '/certificates/archive') {
            $name = $match[1];
        }
        if ($name !== null && (!is_string($name) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,99}$/D', $name))) {
            return Response::failure('Invalid certificate name');
        }

        if ($method === 'GET' && $path === '/certificates/archive') {
            $directory = $this->config['archive_dir'];
            $files = is_dir($directory) ? @scandir($directory) : [];
            if ($files === false) {
                return Response::failure('Cannot read the certificate archive');
            }
            $certificates = array_filter($files, static fn (string $file): bool =>
                str_ends_with($file, '.pem') && is_file("$directory/$file"));
            return new Response(true, 200, array_values($certificates));
        }
        if ($method === 'POST' && isset($match[2])) {
            $chain = @file_get_contents(rtrim($this->config['config_dir'], '/') . "/live/$name/fullchain.pem");
            $directory = $this->config['archive_dir'];
            if ($chain === false || (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory))) {
                return Response::failure('Cannot archive the public certificate chain');
            }
            $file = $name . '-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.pem';
            $temporary = tempnam($directory, '.chain-');
            if ($temporary === false) {
                return Response::failure('Cannot create archive file');
            }
            try {
                if (file_put_contents($temporary, $chain) !== strlen($chain) || !rename($temporary, "$directory/$file")) {
                    return Response::failure('Cannot write archive file');
                }
                return new Response(true, 201, ['file' => $file]);
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        }

        if ($method === 'GET' && ($path === '/api/public/sentry/inventory' || (isset($match[1]) && !isset($match[2])))) {
            $reply = $this->run(['certificates']);
            $result = $reply->jsonSerialize();
            if (!$result['success']) {
                return $reply;
            }
            $raw = is_string($result['data'] ?? null) ? $result['data'] : (string) ($result['raw'] ?? '');
            return new Response(true, 200, ['certificates' => self::inventory($raw)], null, $raw);
        } elseif ($method === 'POST' && $path === '/api/public/sentry/renewal' && $name !== null) {
            $args = ($parameters['dryRun'] ?? false) === true ? ['renew', '--dry-run'] : ['renew'];
        } elseif ($method === 'DELETE' && isset($match[1]) && !isset($match[2])) {
            $args = ['delete'];
        } elseif ($method === 'POST' && $path === '/certificates' && $name !== null) {
            $domains = $parameters['domains'] ?? [];
            $email = $parameters['email'] ?? '';
            if (!is_array($domains) || !$domains || !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || ($parameters['agreeTos'] ?? false) !== true) {
                return Response::failure('Issuance requires domains, email and agreement to the terms');
            }
            $args = ['certonly', '--standalone', '--agree-tos', '--email', $email];
            foreach ($domains as $domain) {
                if (!is_string($domain) || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($domain, '.')) {
                    return Response::failure('Invalid certificate domain');
                }
                array_push($args, '-d', $domain);
            }
        } else {
            return Response::failure('Unsupported local Certbot operation');
        }
        if ($name !== null) {
            array_push($args, '--cert-name', $name);
        }
        return $this->run($args);
    }

    /** @return list<array{name:string,expires_at:?string,days_left:?int}> */
    public static function inventory(string $output): array
    {
        $certificates = [];
        foreach (preg_split('/(?=^\s*Certificate Name:\s*)/m', $output) ?: [] as $block) {
            if (!preg_match('/^\s*Certificate Name:\s*(\S+)\s*$/m', $block, $name)) {
                continue;
            }
            $expires = null;
            $days = null;
            if (preg_match('/Expiry Date:\s*([^\n(]+)/', $block, $expiry)) {
                $stamp = strtotime(trim($expiry[1]));
                if ($stamp !== false) {
                    $expires = gmdate('c', $stamp);
                    $days = (int) floor(($stamp - time()) / 86400);
                }
            }
            $certificates[$name[1]] = ['name' => $name[1], 'expires_at' => $expires, 'days_left' => $days];
        }
        return array_values($certificates);
    }

    private function run(array $args): Response
    {
        $command = array_merge(['certbot'], $args, [
            '--non-interactive', '--config-dir', $this->config['config_dir'],
        ]);
        $output = tmpfile();
        if ($output === false) {
            return Response::failure('Cannot capture Certbot output');
        }
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $output], $pipes);
        if (!is_resource($process)) {
            return Response::failure('Cannot start Certbot');
        }
        $deadline = microtime(true) + ($this->config['timeout'] ?? 30);
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                proc_close($process);
                return Response::failure('Certbot process timed out');
            }
            usleep(20000);
        } while (true);
        $exit = $status['exitcode'];
        proc_close($process);
        rewind($output);
        $raw = stream_get_contents($output, 1024 * 1024);
        fclose($output);
        return new Response($exit === 0, $exit === 0 ? 200 : 0, $raw, $exit === 0 ? null : "Certbot exited with $exit", $raw);
    }
}
