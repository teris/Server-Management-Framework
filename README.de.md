# Server Management Framework

Produktlinie **Framework Next**: **SDK 5.0.1**, **WebUI 5.5.6** (Quelle [`VERSIONS.json`](VERSIONS.json)). Release-Policy: [DE](docs/de/release-policy.html) · [EN](docs/en/release-policy.html). Changelog ab 5.0: `[SDK - x.y.z]` / `[WebUI - x.y.z]`.

![SMF WebUI Overview](Overview.webp)

## Live-Demo

Öffentliche Demo-Instanz (fiktive Provider-Daten, setzt sich regelmäßig zurück):

- **URL:** [https://demo.orga-consult.eu](https://demo.orga-consult.eu)
- **Benutzername:** `Demo`
- **Passwort:** `Demo`

HTML-Dokumentation und CI-Details: [Deutsch](docs/de/index.html) · [English](docs/en/index.html). Der [Workflow](.github/workflows/security.yml) prüft die drei SDKs, WebUI-Assistenten, Browser und Datenbankadapter und baut native SDK-Pakete. Die [gemeinsame Verwaltungsoberfläche](docs/de/workspace.html) verbindet Proxmox, Portainer, ISPConfig, Nextcloud und OVH mit geführten Abläufen, DE/EN-XML-Sprache und portabler lokaler Datenhaltung.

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

Proxmox-/ISPConfig-Verwaltung und Community-Script-Aufträge: [DE](docs/de/infrastructure-management.html) · [EN](docs/en/infrastructure-management.html). SSH-Zugangsdaten werden je Auftrag neu eingegeben.

## Konfiguration

```sh
git clone https://github.com/teris/Server-Management-Framework.git
cd Server-Management-Framework
umask 077
cp config/providers.example.json config/providers.json
```

Setze beim gewünschten Provider `enabled` auf `true`, trage seine API-Basis-URL ein und hinterlege die benötigten Zugangsdaten. Ein Wert wie `${SMF_PVE_TOKEN_SECRET}` verweist auf eine Umgebungsvariable des SDK-Prozesses. Beim Docker-Beispiel genügt lokal ein erreichbarer Unix-Socket mit den passenden Berechtigungen. Die Vorlage startet mit allen Providern deaktiviert.

Das [Schema](sdk/spec/providers.schema.json) beschreibt die Konfiguration und das Resultat. Der [Operationskatalog](sdk/spec/operations.json) enthält die Fachmethoden und ihre Endpunkte. [Provider und Protokolle](docs/providers.md) erläutert Authentifizierung, TLS und versionsabhängige Funktionen.

Phase 1 des modernen PHP-Dashboards: anpassbare Widgets, echte Zeitreihen, Verbindungen und Raw-/Query-Workbench ohne Node-Build. Anleitung und Grenzen: [DE](docs/de/dashboard-workbench.html) · [EN](docs/en/dashboard-workbench.html).

## PHP 8.3 / 8.4 / 8.5 (WebUI & PHP-SDK)

Pflichtlaufzeiten für WebUI und `sdk/php`: **8.3**, **8.4** und **8.5** (CI-Matrix). **8.6** wird vorbereitet – keine abgekündigten APIs. Benötigt `ext-curl` und für ISPConfig über SOAP zusätzlich `ext-soap`. Standalone genügt die mitgelieferte Autoload-Datei. Composer-Projekte können `sdk/php` als Path-Repository mit dem Paketnamen `teris/smf-sdk` einbinden. Siehe [CONTRIBUTING.md](CONTRIBUTING.md).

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

Öffne [das lokale WebUI](http://127.0.0.1:8080/) und melde dich an. Unter **Dienst einrichten** (`?route=providersetup`) gibt es Install-/Anbinde-Leitfäden für alle Provider; unter **Verbindungen** die Credential-Wizard. Administratoren können die JSON-Konfiguration bearbeiten und HTTP- oder RPC-Anfragen in der **Raw-API-Konsole** ausführen. Einrichtung: [DE](docs/de/setup-guide.html) / [EN](docs/en/setup-guide.html).

[WebUI-Betrieb und Modulentwicklung](docs/webui.md)

Produktions-Grundsetup (Debian/Ubuntu): [`deploy/php-webui/setup.sh`](deploy/php-webui/setup.sh) – Anleitung [DE](docs/de/php-webui-setup.html) · [EN](docs/en/php-webui-setup.html). Trockenlauf: `./deploy/php-webui/setup.sh --dry-run`.

Für einen eigenständigen Debian-13-LXC mit Nginx und PHP-FPM stehen geprüfte Server-Vorlagen bereit: [Deutsch](docs/de/debian13.html) · [English](docs/en/debian13.html). Nur `webui/public` wird ausgeliefert; Laufzeitdaten liegen außerhalb der Quellversion.

## Docker (PHP-WebUI)

Offizieller PHP-WebUI-Weg neben debian13/`setup.sh`. Compose unter [`deploy/php-webui/docker/`](deploy/php-webui/docker/): **php-fpm 8.4** + **nginx**-Sidecar, Image-Tags `smf-php-webui-*:5.2.0`, optional Profil `postgres`, Volumes für Config/State, Healthchecks, kein Default-Admin-Passwort. Betrieb/Backup: [DE](docs/de/operations.html) · [EN](docs/en/operations.html). Events/Jobs: [DE](docs/de/events-jobs.html) · [EN](docs/en/events-jobs.html). Notifications: [DE](docs/de/notifications.html) · [EN](docs/en/notifications.html). Identity: [DE](docs/de/identity.html) · [EN](docs/en/identity.html). Extensions: [DE](docs/de/extensions.html) · [EN](docs/en/extensions.html). Quality Gates: [DE](docs/de/quality-gates.html) · [EN](docs/en/quality-gates.html). Getting Started: [DE](docs/de/getting-started.html) · [EN](docs/en/getting-started.html). Public API: [DE](docs/de/public-api.html) · [EN](docs/en/public-api.html) · [OpenAPI](docs/openapi-webui-v1.yaml) · [Swagger WebUI](docs/de/swagger-webui.html). SDK-API: [Swagger SDK](docs/de/swagger-sdk.html) · [openapi-sdk-v1.yaml](docs/openapi-sdk-v1.yaml). Python- und Rust-SDKs bleiben headless; dieses Image ist nur die PHP-WebUI. Anleitung [DE](docs/de/php-webui-docker.html) · [EN](docs/en/php-webui-docker.html).

```sh
cd deploy/php-webui/docker
cp .env.example .env
docker compose up -d --build
```

Admin anlegen (Passwort über STDIN, mindestens 12 Zeichen):

```sh
# Linux / macOS
printf '%s' 'dein-sicheres-passwort' | docker compose exec -T php php /opt/smf/webui/setup/create-user.php admin admin
```

```powershell
# Windows PowerShell
'dein-sicheres-passwort' | docker compose exec -T php php /opt/smf/webui/setup/create-user.php admin admin
```

Danach [http://127.0.0.1:8080/](http://127.0.0.1:8080/) öffnen. Port und DB über `.env` (`SMF_WEBUI_HTTP_PORT`, `SMF_WEBUI_DB_DSN`, …). Docker-Socket wird nicht standardmäßig gemountet.

## Prüfung und Migration

```sh
find sdk/php webui -name '*.php' -print0 | xargs -0 -n1 php -l
composer --working-dir=sdk/php validate --strict
php --ri soap
composer --working-dir=sdk/php test
php webui/tests/run.php
python3 -m unittest discover -s webui/tests -v

pip install -e './sdk/python[dev]'
python -m compileall -q sdk/python/smf_sdk
ruff check sdk/python webui/tests webui/browser_tests tests
ruff format --check sdk/python webui/tests webui/browser_tests tests
mypy --python-version 3.11 sdk/python/smf_sdk
python -m pytest -q sdk/python/tests tests
python -m build sdk/python

python -m pip install -r webui/browser_tests/requirements.txt
python -m playwright install chromium
python -m unittest discover -s webui/browser_tests -v

cargo fmt --manifest-path sdk/rust/Cargo.toml --check
cargo check --locked --manifest-path sdk/rust/Cargo.toml
cargo clippy --locked --manifest-path sdk/rust/Cargo.toml --all-targets -- -D warnings
cargo test --locked --manifest-path sdk/rust/Cargo.toml
```

Die [Migrationsnotizen](docs/migration.md) ordnen die bisherigen Provider-Anbindungen den neuen SDKs zu und beschreiben den Umstieg von Version 3.11.6.

Apache-2.0. Siehe [LICENSE](LICENSE).

Die WebUI bietet lokale Benutzerverwaltung und persönliche Profile (Kontaktdaten, Sprache, Zeitzone, Passwort). Die Startseite lädt Providerdaten im Hintergrund; ein gemeinsamer Lesecache reduziert wiederholte API-Aufrufe. Anleitung: [DE](docs/de/accounts-performance.html) / [EN](docs/en/accounts-performance.html). `SMF_WEBUI_READ_ONLY=0` erlaubt bestätigte Provider-Änderungen.

OpenSearch Analytics: [DE](docs/de/opensearch-analytics-design.html) / [EN](docs/en/opensearch-analytics-design.html) – tenant sources, ten widgets, saved layouts, drilldowns and private CSV export worker (SQL schema 6; Analytics tables since schema 3).

