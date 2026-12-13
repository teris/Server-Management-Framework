<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class CodeGenerator
{
    public static function examples(string $provider, string $method, string $endpoint, mixed $payload, array $query = [], array $headers = []): array
    {
        $payload = is_string($payload) ? '[redacted raw body]' : RequestHistory::redact($payload);
        $query = RequestHistory::redact($query);
        $headers = RequestHistory::redact($headers);
        $export = static fn ($value) => var_export($value, true);
        $php = "<?php\ndeclare(strict_types=1);\nrequire 'sdk/php/autoload.php';\n\n\$registry = \\Smf\\Sdk\\Registry\\ProviderRegistry::fromFile('config/providers.json');\n\$provider = \$registry->get(" . $export($provider) . ");\n";
        $php .= $method === 'RPC'
            ? '\$result = \$provider->rpc(' : '\$result = \$provider->request(';
        $php = str_replace('\\$', '$', $php);
        $php .= $method === 'RPC' ? $export($endpoint) . ', ' . $export($payload ?? []) . ");\n"
            : $export($method) . ', ' . $export($endpoint) . ', ' . $export($payload) . ', ' . $export($query) . ', ' . $export($headers) . ");\n";
        $php .= "echo json_encode(\$result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);\n";
        $quote = static fn (string $value): string => "'" . str_replace("'", "'\\''", $value) . "'";
        $path = $endpoint . ($query ? (str_contains($endpoint, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $curl = '# ' . t('codegen_placeholder_notice') . "\n";
        if ($method === 'RPC') {
            $curl .= '# ' . t('codegen_rpc_notice') . "\n";
            $curl .= 'curl --request POST "$SMF_ENDPOINT?' . rawurlencode($endpoint) . '" --header ' . $quote('Content-Type: application/json') . ' --data ' . $quote(json_encode(['session_id'=>'${SMF_RPC_SESSION}'] + (array) $payload, JSON_THROW_ON_ERROR));
        } else {
            $curl .= 'curl --request ' . $method . ' "${SMF_ENDPOINT}' . str_replace(['"','`','$','\\'],['%22','%60','%24','%5C'],$path) . '"';
            $curl .= ' --header "Authorization: ${SMF_AUTHORIZATION}"';
            foreach ($headers as $key => $value) if (is_scalar($value)) $curl .= ' --header ' . $quote($key . ': ' . $value);
            if ($payload !== null) $curl .= ' --header ' . $quote('Content-Type: application/json') . ' --data ' . $quote(is_string($payload) ? '[redacted raw body]' : json_encode($payload, JSON_THROW_ON_ERROR));
        }
        return ['php'=>$php,'curl'=>$curl];
    }
}
