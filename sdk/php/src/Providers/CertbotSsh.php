<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Host\HostExecution;
use Smf\Sdk\Http\Response;

/** Remote Certbot over the shared SSH host runtime; public chain only. */
final class CertbotSsh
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
            return Response::failure('Remote archive listing requires local archive_dir on the SMF host');
        }
        if ($method === 'POST' && isset($match[2])) {
            return Response::failure('Remote archive copy is not supported over SSH');
        }

        if ($method === 'GET' && ($path === '/api/public/sentry/inventory' || (isset($match[1]) && !isset($match[2])))) {
            $args = ['certificates'];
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
            return Response::failure('Unsupported remote Certbot operation');
        }
        if ($name !== null) {
            array_push($args, '--cert-name', $name);
        }
        return $this->run($args);
    }

    private function run(array $args): Response
    {
        $auth = $this->config['auth'] ?? [];
        $port = filter_var($auth['port'] ?? '22', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false || !isset($auth['host'], $auth['username'], $auth['fingerprint'])) {
            return Response::failure('SSH host, username and fingerprint are required');
        }
        if (($auth['password'] ?? '') === '' && ($auth['private_key'] ?? '') === '') {
            return Response::failure('SSH password or private key is required');
        }
        $options = [
            'host' => $auth['host'],
            'port' => $port,
            'username' => $auth['username'],
            'fingerprint' => $auth['fingerprint'],
            'config_dir' => $this->config['config_dir'],
            'args' => $args,
            'timeout' => (int) ($this->config['timeout'] ?? 120),
        ];
        if (($auth['private_key'] ?? '') !== '') {
            $options['private_key'] = $auth['private_key'];
            if (($auth['passphrase'] ?? '') !== '') {
                $options['passphrase'] = $auth['passphrase'];
            }
        } else {
            $options['password'] = $auth['password'];
        }
        $reply = HostExecution::request('certbot', $options);
        $result = $reply->jsonSerialize();
        if (!$result['success']) {
            return $reply;
        }
        $output = is_array($result['data'] ?? null) ? (string) ($result['data']['output'] ?? '') : '';
        if ($args[0] === 'certificates') {
            return new Response(true, 200, ['certificates' => Certbot::inventory($output)], null, $output);
        }
        return new Response(true, 200, $output, null, $output);
    }
}
