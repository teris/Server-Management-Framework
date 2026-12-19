# Server Management Framework (SMF)

**Your infrastructure. One interface.**  
Open-source, self-hosted infrastructure management with a modular WebUI and independent PHP, Python and Rust SDKs.

[Project website](https://smf-server-management-framework.terisc.chatgpt.site) · [Deutsch](README.de.md) · [Documentation (EN)](docs/en/index.html) · [Documentation (DE)](docs/de/index.html) · [Discussions](https://github.com/teris/Server-Management-Framework/discussions) · [Issues](https://github.com/teris/Server-Management-Framework/issues)

![License: Apache 2.0](https://img.shields.io/badge/license-Apache--2.0-blue)
![SDK 5.0.1](https://img.shields.io/badge/SDK-5.0.1-blue)
![WebUI 5.7.0](https://img.shields.io/badge/WebUI-5.7.0-0cae9a)

![SMF dashboard — screenshot from an earlier WebUI version](Overview.webp)

## Live demo

Try the public demo instance (fictional provider data, resets periodically):

- **URL:** [https://demo.orga-consult.eu](https://demo.orga-consult.eu)
- **Username:** `Demo`
- **Password:** `Demo`

## Why SMF?

Infrastructure often spans several independent services, each with its own API and administration interface. SMF brings nine providers into a common configuration and workspace while keeping the underlying SDKs usable independently.

- **Unified WebUI:** configurable widgets, time-series views, guided provider setup, local accounts, connection management and raw API console.
- **Independent SDKs:** PHP, Python and Rust with a shared provider schema and operation catalog.
- **Self-hosted:** Docker Compose or Debian/Ubuntu installation, local runtime data, no default administrator password.
- **Open source:** Apache-2.0, bilingual documentation and CI checks.

## Supported providers

All listed providers are available in the three SDKs and WebUI. Operations and permissions vary by provider and version; see [provider documentation](docs/providers.md).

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

## Get started with Docker Compose

Start in an isolated test environment. Docker and Docker Compose are required. The provided Compose stack builds the PHP WebUI and Nginx sidecar.

```bash
git clone https://github.com/teris/Server-Management-Framework.git
cd Server-Management-Framework/deploy/php-webui/docker
cp .env.example .env
docker compose up -d --build
```

Create a local administrator with a unique password of at least 12 characters (Bash):

```bash
read -r -s -p 'SMF admin password: ' SMF_PASSWORD
printf '\n'
printf '%s' "$SMF_PASSWORD" | docker compose exec -T php php /opt/smf/webui/setup/create-user.php admin admin
unset SMF_PASSWORD
```

Open [http://127.0.0.1:8080/](http://127.0.0.1:8080/) and use the connection wizard. Change port and database settings in `.env` as needed. The Docker socket is not mounted by default. Follow the [Docker guide](docs/en/php-webui-docker.html) before exposing the service to a network.

Other installation options: [Debian/Ubuntu setup](docs/en/php-webui-setup.html) · [Debian 13](docs/en/debian13.html) · [Local WebUI](docs/webui.md).

## Use the SDKs independently

From the repository root:

```sh
umask 077
cp config/providers.example.json config/providers.json
```

Enable only the providers you need, configure the API URL and use secret references such as an environment variable. The example configuration starts with providers disabled.

### PHP 8.3–8.5

```php
<?php
require 'sdk/php/autoload.php';

$registry = Smf\Sdk\Registry\ProviderRegistry::fromFile('config/providers.json');
$docker = $registry->get('docker');
if ($docker instanceof Smf\Sdk\Providers\Docker) {
    echo json_encode($docker->listContainers(), JSON_PRETTY_PRINT);
}
```

Requires ext-curl, plus ext-soap for ISPConfig SOAP. [PHP SDK](docs/php.md)

### Python 3.11+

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
```

[Python SDK](docs/python.md)

### Rust

Use the local crate via `smf-sdk = { path = "sdk/rust" }` in a Cargo project located at the repository root. [Rust SDK](docs/rust.md)

## Architecture

The three SDKs share a provider configuration and operation specification. The WebUI calls providers through the PHP SDK. This means SDK users need not run the dashboard.

- [Provider schema](sdk/spec/providers.schema.json)
- [Operations catalog](sdk/spec/operations.json)
- [OpenAPI: WebUI](docs/openapi-webui-v1.yaml) · [SDK](docs/openapi-sdk-v1.yaml)
- [Getting started](docs/en/getting-started.html) · [Swagger WebUI](docs/en/swagger-webui.html) · [Swagger SDK](docs/en/swagger-sdk.html)
- [Dashboard & workbench](docs/en/dashboard-workbench.html) · [Infrastructure management](docs/en/infrastructure-management.html)

## Test SMF and tell us what works

We're looking for administrators, homelab enthusiasts and developers to try SMF and share practical feedback.

- [Start a discussion](https://github.com/teris/Server-Management-Framework/discussions) about your use case.
- [Report an issue](https://github.com/teris/Server-Management-Framework/issues) with version, provider, reproducible steps and sanitized logs.
- Read [CONTRIBUTING.md](CONTRIBUTING.md) to contribute code, documentation or tests.
- Report security vulnerabilities according to [SECURITY.md](SECURITY.md); never publish credentials.

## Project information

Framework Next: SDK **5.0.1**, WebUI **5.7.0** ([VERSIONS.json](VERSIONS.json)).  
[Release policy](docs/en/release-policy.html) · [Changelog](CHANGELOG.md) · [CI workflow](.github/workflows/security.yml) · [Migration](docs/migration.md) · [Detailed German documentation and test commands](README.de.md)

Licensed under [Apache-2.0](LICENSE).
