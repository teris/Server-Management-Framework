# Mitwirken

Änderungen an Provider-Pfaden und -Protokollen brauchen passende Methoden in den drei SDKs und einen Eintrag im [Operationskatalog](sdk/spec/operations.json). Vor dem Push: `python sdk/spec/check_parity.py --strict` (CI-Job `sdk_parity`). Konfigurationsänderungen gehören zusätzlich in das Schema, die Vorlage und die [Provider-Dokumentation](docs/providers.md).

## Versionen und Changelog (Framework Next)

Quelle der Wahrheit: [`VERSIONS.json`](VERSIONS.json). Policy: [DE](docs/de/release-policy.html) · [EN](docs/en/release-policy.html).

- **SDK** und **WebUI** haben getrennte SemVer und dürfen divergieren. Patch-Schema: `5.0.0`…`5.0.9` → `5.1.0`.
- SDK-Bump: `VERSIONS.json` → `sdk`, `Smf\Sdk\SdkVersion`, `smf_sdk.__version__`, `smf_sdk::VERSION` / `Cargo.toml` – immer PHP+Python+Rust+Spec zusammen.
- WebUI-Bump: `VERSIONS.json` → `webui`, `WebUiVersion::VERSION`, Docker-Tags falls betroffen.
- `CHANGELOG.md` (ab WebUI 5.2.1): neues Format `Version: SDK … / WebUI … / Client_…` mit `Add` / `Remove` / `Bugfixes`. Historische `[SDK - …]` / `[WebUI - …]` belassen.
- **Connection Sync (CS1):** Breaking nur mit Envelope `smf.connections.sync.v2` — nie stillschweigend v1 brechen. Vertrag: `docs/contracts/connections-sync-v1.json`.

## PHP-Laufzeitmatrix (WebUI)

| Version | Status |
| --- | --- |
| **8.3** | Pflicht – lokale Entwicklung und CI |
| **8.4** | Pflicht – CI und Referenz-Deploy |
| **8.5** | Pflicht – CI |
| **8.6** | Vorbereitung – keine abgekündigten APIs nutzen; CI-Job folgt, sobald Images stabil verfügbar sind |

WebUI und `sdk/php` müssen unter 8.3, 8.4 und 8.5 grün laufen. Vermeide Konstrukte, die in 8.5/8.6 warnen oder entfallen (z. B. veraltete String-Interpolation, entfernte Extensions-Annahmen). SOAP bleibt für ISPConfig erforderlich (`ext-soap`).

Die GitHub-Action [`.github/workflows/security.yml`](.github/workflows/security.yml) prüft PHP in der Matrix `8.3` / `8.4` / `8.5`. Browser- und DB-Jobs nutzen aktuell 8.4 als Referenz.

## WebUI-Module

Neue Module:

```sh
php webui/bin/create-module.php my_module [provider_id] ["Anzeigename"]
php webui/bin/create-module.php --check-parity
php webui/bin/create-module.php --help
```

Vorlage: `webui/src/Modules/_template/` (vom `ModuleLoader` ignoriert). Enthält CSRF/Confirm-Boilerplate in `controller.php`/`view.php` sowie `lang/de.xml` + `lang/en.xml`-Stubs. Jedes Modul braucht `module.json`, `routes.php`, bilingual XML. Docs-Snippet DE/EN im selben Arbeitsgang (`docs/de|en/module-architecture.html`). Optional N12-Hooks: siehe [Extensions](docs/de/extensions.html) (`settings_panel`, `api_route` unter `api/v1/ext/…` — kein Remote-Download).

`--check-parity` vergleicht enabled Provider aus `config/providers.example.json` (oder `--providers`) mit `Modules/*/module.json` → `provider`.

Einstieg: `FrontController` (`webui/src/Core/FrontController.php`), aufgerufen aus `webui/public/index.php`.

HTTP-Charaktertests: `webui/tests/test_router_characterization.py`. Manifest-Contract: `webui/tests/modules_manifest_contract.php`.
Provider-Home-Smoke (HTTP): `webui/tests/test_provider_homes.py`. Optional Playwright-Matrix: `webui/browser_tests/test_provider_homes_browser.py`.
Die PHP-Fixture (`workspace_fixture.py`) schließt `php.log` vor dem Temp-Cleanup – erforderlich für Windows.

## Docs DX (N14)

Portal: [Getting Started](docs/de/getting-started.html) · [Architektur](docs/de/architecture.html) · [Clients](docs/de/clients.html) · [Swagger SDK](docs/de/swagger-sdk.html) · [Swagger WebUI](docs/de/swagger-webui.html) (EN unter `docs/en/`).

- DE/EN-HTML müssen denselben Basename-Satz haben.
- Nach WebUI-Bump: `VERSIONS.json`, README, `WebUiVersion`, Index-Header, Docker-Tags und Build-Beispiele in `php-webui-docker.html` angleichen.
- SDK-OpenAPI nach Katalog-Änderung: `python sdk/spec/generate_openapi_sdk.py` (CI: `--check`).
- Admin-Link „Dokumentation“ erscheint nur, wenn `docs/de/index.html` + `docs/en/index.html` im Release liegen (`DocsPortal`); nginx liefert `/docs/`.
- CI: `php webui/tests/docs_dx_contract.php` + `docs_portal_contract.php` (auch über `run.php`).

Modul-Scaffold: `php webui/bin/create-module.php --help`.

## Quality Gates (N13)

Dokumentation: [DE](docs/de/quality-gates.html) · [EN](docs/en/quality-gates.html).

| Ebene | Einstieg | CI-Job |
| --- | --- | --- |
| Unit / Contract | `php webui/tests/run.php` (inkl. Orphan-Contracts, Budget-Smoke) | `php` |
| HTTP | `python -m unittest discover -s webui/tests` · Public API: `test_public_api_http.py` | `php`, `performance_smoke` |
| Browser Smoke | `webui/browser_tests/` (Playwright, Fixtures) | `webui_browser` |
| SDK-Parität | `python sdk/spec/check_parity.py --strict` | `sdk_parity` |
| Performance | `performance_budget_smoke.php` (Hit-Quote ≥ 0,5, Health &lt; 250 ms) | `performance_smoke` |

PHP-Matrix nicht absenken. Flaky Keep-Alive am PHP-Built-in-Server: Retry in `workspace_fixture.py` und `test_http.py`.

## Prüfung

Führe vor einem Pull Request die [Prüfungen im README](README.md#prüfung-und-migration) aus. Verwende für Tests lokale Fixtures und getrennte Testzugänge. Playwright-Browser-Tests liegen unter `webui/browser_tests/`. CI hält die Suite auf PHP **8.3 / 8.4 / 8.5** (8.6 vorbereitet).
