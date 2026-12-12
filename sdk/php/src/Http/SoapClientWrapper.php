<?php
declare(strict_types=1);

namespace Smf\Sdk\Http;

use Smf\Sdk\Contracts\TransportInterface;

final class SoapClientWrapper
{
    public function __construct(
        private readonly array $config,
        private readonly TransportInterface $transport,
    ) {}

    public function call(string $operation, array $parameters): Response
    {
        if (!class_exists(\SoapClient::class)) {
            return Response::failure('The PHP SOAP extension is required');
        }
        $status = 0;
        $raw = '';
        $client = new class ($this->config, $this->transport, $status, $raw) extends \SoapClient {
            public function __construct(
                array $config,
                private readonly TransportInterface $transport,
                private int &$status,
                private string &$raw,
            ) {
                parent::__construct(null, [
                    'location' => $config['endpoint'],
                    'uri' => $config['soap_uri'] ?? 'urn:ISPConfig',
                    'soap_version' => SOAP_1_1,
                    'style' => SOAP_RPC,
                    'use' => SOAP_ENCODED,
                    'exceptions' => true,
                ]);
            }

            // PHP 8.5 adds uriParserClass; URL handling stays with the injected transport.
            public function __doRequest(
                string $request,
                string $location,
                string $action,
                int $version,
                bool $oneWay = false,
                ?string $uriParserClass = null,
            ): ?string {
                $response = $this->transport->send('POST', $location, $request, [
                    'content-type' => 'text/xml; charset=utf-8',
                    'soapaction' => '"' . $action . '"',
                ]);
                $result = $response->jsonSerialize();
                $this->status = $result['status_code'];
                return $this->raw = $result['raw'];
            }
        };
        try {
            $arguments = [];
            foreach ($parameters as $key => $value) {
                $arguments[] = is_string($key) ? new \SoapParam($value, $key) : $value;
            }
            $data = $client->__soapCall($operation, $arguments);
            return new Response($status >= 200 && $status < 300, $status, $data, $status >= 200 && $status < 300 ? null : "HTTP $status", $raw);
        } catch (\SoapFault) {
            return new Response(false, $status, error: 'ISPConfig SOAP request failed', raw: $raw);
        }
    }
}
