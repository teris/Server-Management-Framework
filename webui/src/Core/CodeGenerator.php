<?php
declare(strict_types=1);

namespace Smf\WebUi\Core;

final class CodeGenerator
{
    public static function examples(string $provider, string $method, string $endpoint, mixed $payload, array $query = [], array $headers = []): array
    {
        $payload = is_string($payload) ? '[redacted raw body]' : RequestHistory::redact($payload);
        $query = RequestHistory::redact($query);
        $headers = RequestHistory::redactHeaders($headers);
        $json = static fn (mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $export = static fn ($value) => var_export($value, true);

        $php = "<?php\ndeclare(strict_types=1);\nrequire 'sdk/php/autoload.php';\n\n\$registry = \\Smf\\Sdk\\Registry\\ProviderRegistry::fromFile('config/providers.json');\n\$provider = \$registry->get(" . $export($provider) . ");\n";
        $php .= $method === 'RPC' ? '\$result = \$provider->rpc(' : '\$result = \$provider->request(';
        $php = str_replace('\\$', '$', $php);
        $php .= $method === 'RPC'
            ? $export($endpoint) . ', ' . $export($payload ?? []) . ");\n"
            : $export($method) . ', ' . $export($endpoint) . ', ' . $export($payload) . ', ' . $export($query) . ', ' . $export($headers) . ");\n";
        $php .= "echo json_encode(\$result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);\n";

        $python = "import json\nfrom smf_sdk import ProviderRegistry\n\nregistry = ProviderRegistry.from_file('config/providers.json')\nprovider = registry.get(" . $json($provider) . ")\n";
        if ($method === 'RPC') {
            $python .= 'result = provider.rpc(' . $json($endpoint) . ', json.loads(' . $json($json($payload ?? [])) . "))\n";
        } else {
            $pythonPayload = $payload === null ? 'None' : 'json.loads(' . $json($json($payload)) . ')';
            $python .= 'result = provider.request(' . $json($method) . ', ' . $json($endpoint) . ', ' . $pythonPayload
                . ', json.loads(' . $json($json($query)) . '), json.loads(' . $json($json($headers)) . "))\n";
        }
        $python .= "print(result)\n";

        $rustPayload = $payload === null || $payload === '[redacted raw body]'
            ? 'None'
            : 'Some(serde_json::from_str(r#"' . self::rustRaw($json($payload)) . '"#)?)';
        $rust = "use smf_sdk::{BlockingRegistry, Headers, Parameters};\n\nfn main() -> Result<(), Box<dyn std::error::Error>> {\n";
        $rust .= "    let registry = BlockingRegistry::from_file(\"config/providers.json\")?;\n";
        if ($method === 'RPC') {
            $rust .= '    let parameters: Parameters = serde_json::from_str(r#"' . self::rustRaw($json($payload ?? [])) . '"#)?;' . "\n";
            $rust .= '    let result = registry.rpc(' . $json($provider) . ', ' . $json($endpoint) . ", parameters);\n";
        } else {
            $hasQuery = $query !== [];
            $hasHeaders = $headers !== [];
            if ($hasQuery) {
                $rust .= '    let query: Parameters = serde_json::from_str(r#"' . self::rustRaw($json($query)) . '"#)?;' . "\n";
            }
            if ($hasHeaders) {
                $rust .= '    let headers: Headers = serde_json::from_str(r#"' . self::rustRaw($json($headers)) . '"#)?;' . "\n";
            }
            $rust .= '    let result = registry.request(' . $json($provider) . ', ' . $json($method) . ', ' . $json($endpoint) . ', '
                . $rustPayload . ', '
                . ($hasQuery ? 'Some(&query)' : 'None') . ', '
                . ($hasHeaders ? 'Some(&headers)' : 'None') . ");\n";
        }
        $rust .= "    println!(\"{}\", serde_json::to_string_pretty(&result)?);\n    Ok(())\n}\n";

        $quote = static fn (string $value): string => "'" . str_replace("'", "'\\''", $value) . "'";
        $path = $endpoint . ($query ? (str_contains($endpoint, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $curl = '# ' . t('codegen_placeholder_notice') . "\n";
        if ($method === 'RPC') {
            $curl .= '# ' . t('codegen_rpc_notice') . "\n";
            $curl .= 'curl --request POST "$SMF_ENDPOINT?' . rawurlencode($endpoint) . '" --header ' . $quote('Content-Type: application/json') . ' --data ' . $quote(json_encode(['session_id' => '${SMF_RPC_SESSION}'] + (array) $payload, JSON_THROW_ON_ERROR));
        } else {
            $curl .= 'curl --request ' . $method . ' "${SMF_ENDPOINT}' . str_replace(['"', '`', '$', '\\'], ['%22', '%60', '%24', '%5C'], $path) . '"';
            $curl .= ' --header "Authorization: ${SMF_AUTHORIZATION}"';
            foreach ($headers as $key => $value) {
                if (is_scalar($value)) {
                    $curl .= ' --header ' . $quote($key . ': ' . $value);
                }
            }
            if ($payload !== null) {
                $curl .= ' --header ' . $quote('Content-Type: application/json') . ' --data ' . $quote(is_string($payload) ? '[redacted raw body]' : json_encode($payload, JSON_THROW_ON_ERROR));
            }
        }

        return ['php' => $php, 'python' => $python, 'rust' => $rust, 'curl' => $curl];
    }

    private static function rustRaw(string $json): string
    {
        return str_replace('#"', '#\\"', $json);
    }
}
