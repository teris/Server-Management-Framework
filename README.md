# Server Management Framework

Aktiver Stand: **4.0.0**. Der separate Ordner **Version 3.2.7** ist ein Backup. Für GitHub gehört der Inhalt von `Version 4.0.0` direkt in die Repository-Wurzel, einschließlich `.github/`.

HTML-Dokumentation und CI-Details: [Deutsch](docs/de/index.html) · [English](docs/en/index.html). Der [Workflow](.github/workflows/security.yml) prüft die drei SDKs und das vorhandene WebUI und baut native SDK-Pakete. Der aktuelle [Architekturstand](docs/de/index.html#limits) benennt die noch fehlende Datenbank- und XML-Sprachintegration.

Dieses Monorepo bündelt drei eigenständige Headless-SDKs und ein modulares WebUI. PHP, Python und Rust verwenden dieselbe Provider-Konfiguration. Das WebUI ruft alle Provider über das PHP-SDK auf.

| Provider | PHP | Python | Rust | WebUI |
| --- | :---: | :---: | :---: | :---: |
| Proxmox VE | ✓ | ✓ | ✓ | ✓ |
| ISPConfig 3 | ✓ | ✓ | ✓ | ✓ |
| Open Game Panel | ✓ | ✓ | ✓ | ✓ |
| OVHcloud | ✓ | ✓ | ✓ | ✓ |
| OpenSearch | ✓ | ✓ | ✓ | ✓ |
| Nextcloud | ✓ | ✓ | ✓ | ✓ |
| Docker Engine | ✓ | ✓ | ✓ | ✓ |
| Portainer | ✓ | ✓ | ✓ | ✓ |
| Let's Encrypt / Certbot | ✓ | ✓ | ✓ | ✓ |

## Konfiguration

```sh
git clone https://github.com/teris/Server-Management-Framework.git
cd Server-Management-Framework
umask 077
cp config/providers.example.json config/providers.json
```

Setze beim gewünschten Provider `enabled` auf `true`, trage seine API-Basis-URL ein und hinterlege die benötigten Zugangsdaten. Ein Wert wie `${SMF_PVE_TOKEN_SECRET}` verweist auf eine Umgebungsvariable des SDK-Prozesses. Beim Docker-Beispiel genügt lokal ein erreichbarer Unix-Socket mit den passenden Berechtigungen. Die Vorlage startet mit allen Providern deaktiviert.

Das [Schema](sdk/spec/providers.schema.json) beschreibt die Konfiguration und das Resultat. Der [Operationskatalog](sdk/spec/operations.json) enthält die Fachmethoden und ihre Endpunkte. [Provider und Protokolle](docs/providers.md) erläutert Authentifizierung, TLS und versionsabhängige Funktionen.

## PHP 8.3+

Benötigt `ext-curl` und für ISPConfig über SOAP zusätzlich `ext-soap`. Standalone genügt die mitgelieferte Autoload-Datei. Composer-Projekte können `sdk/php` als Path-Repository mit dem Paketnamen `teris/smf-sdk` einbinden.

```php
<?php
require 'sdk/php/autoload.php';

$registry = Smf\Sdk\Registry\ProviderRegistry::fromFile('config/providers.json');
$docker = $registry->get('docker');
if ($docker instanceof Smf\Sdk\Providers\Docker) {
    echo json_encode($docker->listContainers(), JSON_PRETTY_PRINT);
    $version = $docker->request('GET', '/version');
}
```

[PHP-SDK](docs/php.md)

## Python 3.11+

```sh
python3 -m venv .venv
. .venv/bin/activate
pip install ./sdk/python
```

```python
from smf_sdk import ProviderRegistry
from smf_sdk.providers import Docker

with ProviderRegistry.from_file("config/providers.json") as registry:
    docker = registry.get("docker")
    if isinstance(docker, Docker):
        print(docker.list_containers().data)
        version = docker.request("GET", "/version")
```

[Python-SDK](docs/python.md)

## Rust

Binde `smf-sdk = { path = "sdk/rust" }` in die `Cargo.toml` eines Projekts im Repository-Root ein. Die Crate bietet asynchrone Aufrufe und eine synchrone Registry.

```rust
use smf_sdk::BlockingRegistry;

fn main() -> Result<(), Box<dyn std::error::Error>> {
    let registry = BlockingRegistry::from_file("config/providers.json")?;
    if let Some(docker) = registry.providers().docker() {
        println!("{:?}", registry.run(docker.list_containers(None)));
        let version = registry.request("docker", "GET", "/version", None, None, None);
        println!("{}", version.data);
    }
    Ok(())
}
```

[Rust-SDK](docs/rust.md)

## WebUI

Lege einen Administrator an und starte den lokalen Entwicklungsserver. Das Passwort wird über die Standardeingabe an PHP übergeben.

```bash
umask 077
printf 'WebUI-Passwort: ' >&2
read -r -s SMF_LOCAL_WEBUI_PASSWORD
printf '\n' >&2
printf '%s' "$SMF_LOCAL_WEBUI_PASSWORD" | php webui/setup/create-user.php admin admin
unset SMF_LOCAL_WEBUI_PASSWORD
php -S 127.0.0.1:8080 -t webui/public
```

Öffne [das lokale WebUI](http://127.0.0.1:8080/) und melde dich an. Unter **Einrichtung** lassen sich Provider einzeln konfigurieren. Administratoren können die JSON-Konfiguration bearbeiten und HTTP- oder RPC-Anfragen in der **Raw-API-Konsole** ausführen.

[WebUI-Betrieb und Modulentwicklung](docs/webui.md)

## Prüfung und Migration

```sh
find sdk/php webui -name '*.php' -print0 | xargs -0 -n1 php -l
composer --working-dir=sdk/php validate --strict
php --ri soap
composer --working-dir=sdk/php test
python3 -m unittest discover -s webui/tests -v

pip install -e './sdk/python[dev]'
python -m compileall -q sdk/python/smf_sdk
ruff check sdk/python webui/tests tests
ruff format --check sdk/python webui/tests tests
mypy --python-version 3.11 sdk/python/smf_sdk
python -m pytest -q sdk/python/tests tests
python -m build sdk/python

cargo fmt --manifest-path sdk/rust/Cargo.toml --check
cargo check --locked --manifest-path sdk/rust/Cargo.toml
cargo clippy --locked --manifest-path sdk/rust/Cargo.toml --all-targets -- -D warnings
cargo test --locked --manifest-path sdk/rust/Cargo.toml
```

Die [Migrationsnotizen](docs/migration.md) ordnen die bisherigen Provider-Anbindungen den neuen SDKs zu und beschreiben den Umstieg von Version 3.11.6.

Apache-2.0. Siehe [LICENSE](LICENSE).
