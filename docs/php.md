# PHP-SDK

Interaktive API-Referenz (alle Provider-Methoden, Klassen, Raw-`request`): [Swagger SDK](de/swagger-sdk.html) · Spec [`openapi-sdk-v1.yaml`](openapi-sdk-v1.yaml). Katalog: [`sdk/spec/operations.json`](../sdk/spec/operations.json).

Voraussetzungen sind PHP 8.3+, cURL und JSON. ISPConfig über SOAP benötigt zusätzlich die SOAP-Erweiterung. Für ein Composer-Projekt mit einem Checkout unter `vendor-local/Server-Management-Framework` kann man ein Path-Paket einbinden.

Der SOAP-Transport unterstützt PHP 8.3, 8.4 und 8.5. Seine interne `SoapClient::__doRequest`-Überschreibung akzeptiert auch den seit PHP 8.5 optionalen Parameter `uriParserClass`; die öffentlichen SDK-Methoden und Provider-Einstellungen bleiben unverändert. CI prüft die geladene SOAP-Erweiterung mit `php --ri soap` und testet erfolgreiche Sitzungen, SOAP-Faults und Logout. [PHP-Handbuch](https://www.php.net/manual/en/soapclient.dorequest.php)

```sh
composer config repositories.smf path vendor-local/Server-Management-Framework/sdk/php
composer require teris/smf-sdk:@dev
```

Standalone registriert `require 'sdk/php/autoload.php';` den PSR-4-Autoloader für `Smf\Sdk\`.

```php
use Smf\Sdk\Providers\Proxmox;
use Smf\Sdk\Registry\ProviderRegistry;

$registry = ProviderRegistry::fromFile('config/providers.json');
$provider = $registry->get('proxmox');
if ($provider instanceof Proxmox) {
    $result = $provider->listQemu('pve01');
    $raw = $provider->request('GET', '/nodes/pve01/storage', query: ['enabled' => 1]);
    if ($result->jsonSerialize()['success']) {
        print_r($result->jsonSerialize()['data']);
    }
}
```

Fachmethoden heißen in PHP beispielsweise `startQemu`, `listContainers` und `getClient`. `ProviderRegistry` akzeptiert für Tests eine optionale Transport-Factory für `TransportInterface`. Bei ISPConfig und OGP ist `rpc()` der Zugriff auf weitere Remote-Operationen. [Provider-Verträge](providers.md)
