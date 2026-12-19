# 📋 Changelog

Alle wichtigen Änderungen am Server Management Framework werden in dieser Datei dokumentiert.

## Versionsformat (ab Framework Next / 5.0.0)

Ab **jedem neuen Bump** (seit WebUI 5.2.1) gilt ausschließlich:

```text
Version: SDK <semver> / WebUI <semver> / Client_<sprache>_<OS> <semver>
Add: <hinzugefügtes>
Remove: <entferntes>
Bugfixes: <fehlerbehebungen>
```

- Nur betroffene Linien aufführen (SDK / WebUI / Client). Linien dürfen divergieren.
- Patch-Schema: `x.y.0` … `x.y.9` → `x.(y+1).0` (Quelle: `VERSIONS.json`).
- SDK-Bump: `sdk/php`, `sdk/python`, `sdk/rust`, `sdk/spec` gemeinsam.
- WebUI-Bump: `webui/`, PHP-WebUI-Deploy/Docker, UI-Docs/XML, UI-relevantes Schema.
- Client-Bump: Artefakt unter `Clients-Output/` (`Client_<sprache>_<OS>`).
- **Historische Einträge belassen** (`## [SDK - x.y.z]`, `## [WebUI - x.y.z]`, vor 5.0 `[WebUI 4.x.y]`).

## Version: SDK 5.0.1 / WebUI 5.7.1

Add: Public API `GET v1/inventory/{runtimeKey}` (oder `inventory/detail?id=`) mit Ressourcen (Proxmox Nodes/Guests, Portainer-Container+Node, OpenSearch Cluster/Nodes/Indices, LE-Zertifikate inkl. Ablauf, OVH-VPS, ISPConfig-Dienste, Nextcloud online/offline); Inventory-Karten um `issues`, `capacities`, `utilization`; `GET v1/metrics`; Notifications `mark_provider_read`.
Remove: —
Bugfixes: Companion-Clients konnten keine Provider-Details und keine Quittierung laden.

## Version: SDK 5.0.1 / WebUI 5.7.0

Add: Dashboard-Messwert-Widgets zeigen während des Ladens einen Spinner statt Leertext.
Remove: —
Bugfixes: Messwert-Karten zeigten „Noch keine Messwerte…“ schon während Inventory/Metrics noch luden.

## Version: SDK 5.0.1 / WebUI 5.6.9

Add: Einstellungen → Module als kompakte Tabelle (Status, Öffnen, Bestätigen/Aktion in einer Zeile).
Remove: —
Bugfixes: Optionale-Module-Ansicht zu lang zum Scrollen (große Einzelblöcke).

## Version: SDK 5.0.1 / WebUI 5.6.8

Add: Profil – Auge/Copy für API-Token (Klartext nur einmal; Liste zeigt Präfix); registrierte Sync-Programme (CS1) unter Mobile Geräte; optionale Kernmodule Statusmonitor, Audit & Jobs, State-Backup, Tickets, Flotte; Statusmonitor zeigt öffentliche Adressen (Seite/Embed/JSON, `SMF_WEBUI_PUBLIC_URL`); Lesecache-Statistik als Kennzahlen-Raster je Provider.
Remove: Extra-Bestätigung beim Leeren des Lesecaches (CSRF bleibt).
Bugfixes: Sync-Geräte-Löschen lieferte unklaren Fehlercode; Optionale-Module-Liste zeigte nur Playbooks/Wartungsfenster.

## Version: SDK 5.0.1 / WebUI 5.6.7

Add: Ruhezeiten-Sektion mit Zeitzonen-Auswahl (IANA-Select); gestapeltes Benachrichtigungs-Layout.
Remove: —
Bugfixes: Ruhezeiten/Digest im 2-Spalten-Grid verschoben; Zeitzone nur als Freitext ohne Auswahl.

## Version: SDK 5.0.1 / WebUI 5.6.6

Add: Lesbare Mute-Labels (DE/EN) statt technischer Event-Typen.
Remove: —
Bugfixes: Benachrichtigungs-Einstellungen scheiterten an HTML-`time`-Werten mit Sekunden; Toasts blieben nach Aktivieren stumm; Speichern zeigte keinen Erfolgshinweis.

## Version: SDK 5.0.1 / WebUI 5.6.5

Add: SMTP-Funktionsprüfung (EHLO/STARTTLS/AUTH) vor Testmail; getrennte Aktionen Prüfen / Testmail / Speichern.
Remove: Stilles Überschreiben der Verschlüsselung; DATA_KEY-Warnbanner in den Mail-Einstellungen.
Bugfixes: Testmail verlangte Änderungsbestätigung; Formularwerte wirkten beim Test wie gespeichert.

## Version: SDK 5.0.1 / WebUI 5.6.4

Add: Sichtbare Mail-Fehlerkeys in Einstellungen.
Remove: —
Bugfixes: E-Mail-Test/Versand scheiterte still (SSL auf Port 587); Settings-Seite blieb bei Mail-Fehlern leer statt Fehlermeldung.

## Version: SDK 5.0.1 / WebUI 5.6.3

Add: Q1–Q3 Abnahme-Contract (`q_acceptance_contract.php`).
Remove: —
Bugfixes: `tickets_contract` Schema-Assert auf `>= 17` (kompatibel zu Schema 18).

## Version: SDK 5.0.1 / WebUI 5.6.2

Add: F1 Zertifikats-Widget; F2 globale Schreibsperre; F3 Runbook-Hinweise; F4 Wochenreport (Mail/Webhook); F5 Inventar-Export + `api/v1/inventory/export`; F6 Provider-SLA; F7 Vier-Augen Fleet-Stop (Schema 18 `webui_approvals`, Default aus); F8 öffentliche Betreiber-Notiz.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.6.1

Add: —
Remove: —
Bugfixes: Einstellungen-Seite war leer (PHP-Parse-Fehler: ungültige Arrow-Function mit `use` in `settings.php`).

## Version: SDK 5.0.1 / WebUI 5.6.0

Add: Statusmonitor-Provider-Auswahl listet aktivierte `instances` mit lesbaren Anzeigenamen; Empty-Hint wenn keine Verbindung aktiv.
Remove: —
Bugfixes: Dropdown „Welcher Provider?“ war leer, weil nur Legacy-Top-Level-`enabled` geprüft wurde; Sync liest Cache unter Runtime-Keys (`type:instance`).

## Version: SDK 5.0.1 / WebUI 5.5.9

Add: Einstellungen in Tabs (Allgemein, Oberfläche, Benachrichtigungen, E-Mail, Daten & Cache, Module, Sicherheit); E-Mail-Versand als eigener Admin-Tab `?route=settings&tab=mail`.
Remove: —
Bugfixes: Lange Einstellungsseite aufgeteilt; Mail-Panel war in der endlosen Scroll-Liste leicht zu übersehen.

## Version: SDK 5.0.1 / WebUI 5.5.8

Add: Tickets T1–T6 — Schema 17 (`webui_ticket_*`), Modul Staff-UI + öffentliches Formular/Token, API `v1/tickets`, runtime_key-Deep-Link, Shop-Prep-Docs, Retention-Fenster tickets; Contracts + OpenAPI.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.7

Add: E-Mail-Versand als WebUI-Grundinstallation — Einstellungen (disabled/local/smtp), Testnachricht vor Speichern, Absender systemweit, Empfänger = Profil-E-Mail; SMTP-Passwort via SecretAtRest; Docs + `mail_delivery_contract`.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.6

Add: —
Remove: —
Bugfixes: Statusmonitor-Admin „Komponenten“ verständlicher — Empty-State mit 3 Schritten, Feldhilfen DE/EN, lesbare Quellen-Labels, Provider-Ref nur bei Quelle Provider.

## Version: SDK 5.0.1 / WebUI 5.5.5

Add: M4 Wartungsfenster → Statusseite — `maintenance_window` setzt öffentliche Komponenten auf `maintenance`, Banner-Text, Confirm beim Speichern, `EventBus status.changed`; Docs status-monitor DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.4

Add: M3 Status-Webhooks & Heartbeats — Events `status.changed` / `status.incident.opened|resolved` (HMAC Outbound); `POST api/v1/status/heartbeat` mit Status-Token; Rate-Limit; OpenAPI; Docs events-jobs + status-monitor.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.3

Add: M2 Status-Embed — `?route=status-embed` Badge/Panel; CORS/CSP `frame-ancestors *`; Admin Copy-Paste-Snippet; Beispiel `docs/examples/status-embed.html`.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.2

Add: M1 Public Statusmonitor — `?route=status`, `GET api/v1/status/public` (ohne Auth, Cache/Rate-Limit); Admin `?route=status-config`; Schema 16 (`webui_status_*`); OpenAPI; Contract ohne Secret-Leak.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.1

Add: D3 einheitliche Lade-/Fehlerzustände — `ui-state` CSS, `Smf.uiState`/`clearUiState`, `ui_state_*` via tMultiple, Fragment `views/ui-state.php`; Dashboard Timeout/Stale verdrahtet.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.5.0

Add: S4 Listen-/Detail-Muster — gemeinsame CSS-Klassen `list-toolbar`, `status-badge`, `detail-header`, `actions-cell` in `design.css`; Anwendung auf Proxmox/Docker/Portainer (`workspace-view`), ISPConfig, OGP (`provider-home`); Docs module-architecture DE/EN; `simplification_contract`.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.9

Add: S3 Guided Empty States — 3-Schritt-Ersteinrichtung ohne Provider; ruhiger Empty-State ohne Probleme; Getting-Started DE/EN angepasst.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.8

Add: S2 Rollenbasierte Startansicht — schlankes Status-Dashboard (Probleme zuerst, 3–6 Kacheln); Admin-„Heute“-Streifen; Preference `classic_dashboard` / `?classic=1`; Analytics unverändert OpenSearch.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.7

Add: S1 Sidebar-IA — Gruppen Übersicht | Infrastruktur | Betrieb | Verwaltung (einklappbar „Mehr“) | Konto | Entwickler; Verbindungen als Primärroute, Setup-Wizard dort; Preference `admin_nav_open`; Docs shell-dashboard DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.6

Add: G3 Retention Defaults & Admin-UI — konfigurierbare Aufbewahrungstage (Activity/Jobs/Notifications/Events/Audit/Outbox) mit Defaults und Min/Max; Settings-Formular; CLI `php webui/bin/retention.php` in schema-governance DE/EN dokumentiert; kein Schema-Bump.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.5

Add: G2 Asset-Pipeline — Cache-Busting über `WebUiVersion` (`UiAssets`); optionales Shell-Bundle (`design.css`+`ui.js`+`shell.js` via `?route=ui-shell-css|ui-shell-js`, abschaltbar mit `SMF_WEBUI_SHELL_BUNDLE=0`); Docs operations DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.4

Add: G1 FrontController-Refactor — `AuthHttpFlow`, `RuntimeProviders`, request-scoped `ProviderProbe` (DnsTargets/Dashboard/Connections/Fleet); kein API-Bruch.
Remove: —
Bugfixes: Doppelte Provider-Live-Probes im selben Request vermieden; OIDC-Callback überschrieb nicht mehr die State-Dir-Variable (`$oidcState` statt `$state`).

## Version: SDK 5.0.1 / WebUI 5.4.3

Add: F3 Modul-Scaffold DX — `bin/create-module.php` mit CSRF/Confirm-Boilerplate in `_template`, lang de/en-Stubs, Docs-Hinweis; Flag `--check-parity` (enabled Provider vs. Modul-`provider`); CONTRIBUTING + module-architecture DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.2

Add: F2 Playbook-Templates — `container-redeploy` (Docker Stop→Start, kein Pull) und `le-renew-reload` (LE-Inventar, Provider-Dry-Run standardmäßig, optionaler Reload-Hinweis ohne Service-Reload); `website-dns` bleibt ISPConfig-Site+DNS; Catalog/Engine/UI/Tests; Docs playbooks DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.1

Add: F1 Extension-Hooks — Capabilities `settings_panel` und `api_route` (nur registrierte Pfade unter `api/v1/ext/<id>/…`); Beispiel `maintenance_window` (Settings-Panel + GET status); Remote-Download weiter verboten; Docs extensions DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.4.0

Add: E4 HA Active-Passive Phase 1 — Env `SMF_WEBUI_HA_ROLE=active|standby`; Health liefert `node_role` und Shared-DB-Checklist (kein Redis-Zwang); Standby blockiert Schreibaktionen über ActionPolicy; Docs ha DE/EN (implementiert vs. Design).
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.9

Add: E3 Backup/Restore UI-Wizard — Admin-Route `?route=state-backup` (`StateBackupController`) mit Download/Upload, CSRF, doppelter Confirm und getipptem `RESTORE`; Archive-Validierung (Pfad/Größe); Pre-Restore-Sicherheitsbackup; SQLite-Live-DB wird in der UI nicht überschrieben; `WebUiStateArchive` teilt Logik mit CLI; Activity `state_backup_*`; Restore blockiert bei Read-only/HA-Standby; Docs operations DE/EN; `state_backup_contract.php`.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.8

Add: E2 OIDC/TOTP Betriebs-Polish — dedizierte OIDC-Fehlerseite (i18n), Recovery-Code-Rotation ohne TOTP-Reset, Admin-Checkliste `SMF_WEBUI_OIDC_*` in Docs identity DE/EN; keine Identity-Schema-Regression.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.7

Add: E1 Session/API Hardening — Token `last_used_at` in der Profil-UI, optionale IP-Bindung (`bound_ip`, Schema 15), 2FA-Backoff, Auth-Failure-Audit (Login/2FA/OIDC), `SecurityHeaders` (CSP/Permissions-Policy inkl. interest-cohort); Docs security DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.6 / Client_rust_Windows 0.0.20

Add: Monitoring-Referenz CS1: Button „Vom WebUI synchronisieren“ (Hintergrund-Job, Fortschritt, DE/EN-Fehler `sync_scope_required` / `sync_device_required` / `sync_plaintext_forbidden` / CS1 fehlt), Health-Refresh nach Sync, Basis-URL `http://` + `https://` (Klartext-Warnung), Mock-Bundle-Tests; Capability-Manifest `connection_sync`; Docs DE/EN `clients`.
Remove: Blockierender Sync im UI-Thread.
Bugfixes: Client-Query `connections/bundle?device_id=…` (jetzt `&device_id=…` hinter `route=`), providers.json wird gemerged statt überschrieben.

## Version: SDK 5.0.1 / WebUI 5.3.6

Add: D1 Dashboard Performance & Stale-UX — Inventory-JSON liefert `cache`/`cache_status` (Hit, Alter, TTL, Hit-Rate) über `ReadCache::lastAccess()`; Provider-Karten zeigen Cache-Badges und Stale-Alter bei Fehlern; Problem-Only-Filter persistiert `problems_only` in UiState; Quality-Gate `performance_budget_smoke.php` prüft Session-Unlock vor Snapshot, Promise.all+Timeout, Badges und lastAccess-Hit; Docs shell-dashboard und quality-gates DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.5

Add: D4 Command-Palette-Aktionen — UiApi `navigation` liefert `kind=action`-Einträge (Flotte prüfen/Sammelaktion, Lese-Cache leeren nur Admin, Start/Herunterfahren für gecachte Proxmox-Gäste/Docker-Container ab 2 Zeichen) die ausschließlich auf bestehende Bestätigungsseiten verlinken (kein stilles Mutieren), Gating über `configure`/`operate`/Admin und Schreibmodus; `shell.js` zeigt Aktions-Badge in eigener Gruppe „Aktionen“; DE/EN-Schlüssel `palette_*`; Docs shell-dashboard DE/EN; `test_command_palette.py` und `shell_contract.php` erweitert.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.4

Add: D3 Benachrichtigungskanäle — pro Benutzer Kanal-Flags `notifications_push|email|webhook` und Tages-Digest (`notifications_digest`, `notifications_digest_time`) in UiState-Preferences (Stummschaltung je Typ und Ruhezeiten bleiben); `NotificationDigest::tick` im event-worker fasst ungelesene Meldungen zu einer Inbox-Meldung zusammen (optional E-Mail über `MailDelivery` mit `SMF_WEBUI_MAIL_*`, optional Webhook-Event `notification.digest`); Push respektiert das Kanal-Flag; Public API Feed und Capabilities liefern `channels`; keine Schemaänderung (Schema 14); Docs notifications DE/EN; `notifications_contract.php` erweitert.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.3.3

Add: D2 Flotte Sammelaktion Start/Stop — Tag-/Typfilter bleiben erhalten; Review führt zuerst frischen Bulk-Probe (`FleetOverview::probe`) und Bestandslesung aus, nur Proxmox-Gäste/Docker-Container von Instanzen mit erfolgreicher Prüfung werden Ziele; doppelte Bestätigung (Entwurf mit Token, danach Commit mit Confirm) nur mit `operate`, Schreibmodus und CSRF; Audit je Ziel und Gesamtergebnis; `FleetBulkOperate`; Docs fleet DE/EN; `fleet_contract.php` erweitert.
Remove: —
Bugfixes: `FleetOverview::bulkProbe` nutzt dieselbe Probe-Logik (`probe`) ohne Verhaltensänderung.

## Version: SDK 5.0.1 / WebUI 5.3.1

Add: C6 Proxmox Snapshot/Backup-Überblick — Snapshots mit Erstellzeit/Alter/Eltern/RAM-Flag, Backups über typisiertes listBackups mit Alter, Speicherort, Format, Größe; Kennzahlen, Stale-/Kein-Backup-Hinweise, Confirm-Hinweis (Review + CSRF); ProxmoxProtection + proxmox_protection_contract; Docs infrastructure-management DE/EN.
Remove: —
Bugfixes: Ein nicht lesbarer Backup-Speicher blendet die übrigen Speicher nicht mehr aus (Warnhinweis statt Totalausfall).

## Version: SDK 5.0.1 / WebUI 5.3.0

Add: C5 Playbook guest-dns-handoff — Proxmox-Gast prüfen (read-only), DNS-Vorschläge (Zone/FQDN) und IPv4-Hinweis für OVH/ISPConfig, A-Record via dnsPlan/createDns, optional Zertifikatsinventar; Confirm+CSRF je Schritt, Read-Only respektiert; Docs hosting-cloud + playbooks DE/EN; Contract-Erweiterung.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.9

Add: C4 Nextcloud Apps/Shares — Freigabe-/Speicherhinweise im Apps-Tab (files_sharing-Fähigkeiten, Badge für Freigabe-/Speicher-Apps), Quota-Auslastungshinweis in der Benutzerdetailansicht, Freigabehinweise in Benutzer-/Gruppenansichten; App-Toggles weiter mit Confirm+CSRF; Docs nextcloud-workspace DE/EN; Contract-Erweiterung.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.8

Add: C3 Portainer/Docker Cross-Link — einheitliche Tabs Containers/Images/Volumes/Networks, Peer-Deep-Link wenn beide enabled; Portainer-Assets read-only; Docs docker-deepening DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.7

Add: C2 LetsEncrypt Ablauf-UX — Stufenfilter, Archivfilter, Protokoll-Karten, certificate.expiry Notifications inkl. Deep-Link focus; Docs workspace DE/EN.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.6

Add: C1 OpenGamePanel Workspace-Tiefe — Status-Badges, zustandsabhängige Start/Stop/Restart-Confirm, LiteFM-Logs, Instance-Switcher auf Detail, Raw-API-Link, Listen-Lifecycle; Docs workspace DE/EN; Contract-Erweiterung.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.5

Add: B2 Device-Push — Schema 14 `webui_devices`/`webui_push_outbox`, API `v1/devices`, FCM HTTP v1 via `SMF_WEBUI_FCM_*`, Quiet Hours/Mute, Profil-Geräteliste, Event-Worker-Tick.
Add: B4 optional SSE `GET v1/stream` (Flag `SMF_WEBUI_SSE`), Channels notifications + provider.health; Capabilities/OpenAPI/Docs DE+EN; Contract-Test.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.4

Add: Public API v1.1 Operate — `POST v1/actions/proxmox/{guest}/start|stop|reboot`, `POST v1/actions/docker/{id}/start|stop|restart|pause|unpause`, `GET v1/problems`; Idempotency-Key + Scope `operate` + Rate-Limit; Audit/EventBus; OpenAPI/Docs DE+EN; Contract-Test.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.3 / Client_rust_Windows 0.0.19

Add: CS1 Connection Sync (`smf.connections.sync.v1`) — Scope `sync`, `GET capabilities`, `connections/bundle|devices|unwrap`, X25519 sealed-box, Schema `webui_sync_devices`, OpenAPI/Docs DE+EN, Contract-Test; Monitoring-Referenz Sync-Settings + Manifest.
Remove: —
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.2

Add: Changelog-/AGENTS-Policy auf neues Eintragsformat; Release-Policy Docs DE/EN angepasst.
Remove: Alte Changelog-Überschriften `[SDK - …]` / `[WebUI - …]` als Vorgabe für neue Einträge (nur noch historisch).
Bugfixes: —

## Version: SDK 5.0.1 / WebUI 5.2.1

Add: Versions-/Pfad-Drift bereinigt (`VERSIONS.json` `workspace_folder` → `Version 5.2.0`, `setup.sh` Default `/opt/smf-5.2.0`, Docs/Docker/CI-Hinweise DE+EN).
Remove: Veraltete Default-Pfade `Version 4.0.0` / `/opt/smf-4.0.0` in Setup-Skript und aktueller Doku (bestehende Live-Installationen können `--install-root` nutzen).
Bugfixes: Docs-Portal-/DX-Contract akzeptiert Workspace `Version 5.2.0`; Image-Tag-Defaults und Portal-Header auf WebUI 5.2.1 synchron.

## [WebUI - 5.2.0]

- Docs-Portal neu: klare Startseite mit Karten (Swagger zuerst); lange SDK-Referenz nach `sdk-reference.html`; gruppierte Nav.
- Swagger funktioniert: lokale Assets unter `docs/assets/swagger-ui/` (kein CDN), nginx liefert `/docs/`; Spec-Drift-Check bleibt in CI.
- Admin-UI: Link **Dokumentation** unter Entwicklerwerkzeuge (Sidebar, Raw-Tabs, Command-Palette) nur wenn `docs/de|en/index.html` im Release vorhanden (`DocsPortal`).
- [Portal](docs/de/index.html) · [Swagger SDK](docs/de/swagger-sdk.html) · URL auf Deploy: `/docs/de/`.

## [WebUI - 5.1.9]

- Docs: Swagger UI für Headless-SDK (PHP/Python/Rust) und WebUI Public API; Spec `docs/openapi-sdk-v1.yaml` aus `operations.json` (Generator `sdk/spec/generate_openapi_sdk.py --check` in CI); Portal-Nav DE/EN + Links in Architektur/Public-API/php|python|rust.md.
- [Swagger SDK](docs/de/swagger-sdk.html) · [Swagger WebUI](docs/de/swagger-webui.html). SDK-Code unverändert (nur Spec/Doku).

## [WebUI - 5.1.8]

- N17 HA Design Doc (DE/EN): Shared State PDO-first ohne MongoDB, Active-Passive zuerst, Redis optional nie Pflicht; kein Multi-Node-MVP. Gates N7/N8/N1 vorausgesetzt.
- [DE](docs/de/ha.html) / [EN](docs/en/ha.html). SDK unverändert.

## [WebUI - 5.1.7]

- Fix: Persönliche API-Tokens im Profil anlegen/widerrufen (Klartext einmalig); Session-Nutzer dürfen eigene Tokens mit erlaubten Scopes erzeugen (nicht nur Admin-API). Companion braucht Scope `read`.
- Docs Public API / Clients aktualisiert. SDK unverändert.

## [WebUI - 5.1.6]

- N15 Client-Anbindung: Docs für Referenz-Slice Rust Windows Monitoring (`api/v1` Companion + Capability-Manifest); Paritätstabelle WebUI ↔ API ↔ Client. Keine neuen API-Endpunkte. SDK unverändert.
- [DE](docs/de/clients.html) / [EN](docs/en/clients.html). App: `Client-Apps/Rust Windows Monitoring` 0.0.17.

## [WebUI - 5.1.5]

- N14 Docs DX: Portal-Nav (Getting Started 15 Min, Architektur, Clients); einheitliche Index-Sidebar; Modul-Scaffold `--help` + Template/CSRF-Hinweise; CI `docs_dx_contract` (DE/EN-HTML-Parität, Versions-Drift, Docker-Tags). SDK unverändert.
- [DE](docs/de/getting-started.html) / [EN](docs/en/getting-started.html) · [Architektur](docs/de/architecture.html) · [Clients](docs/de/clients.html).

## [WebUI - 5.1.4]

- N13 Quality Gates: Orphan-Contracts in `run.php`; Performance-Budget-Smoke (Cache-Hit-Quote, Health-TTFB, Inventory-Session-Unlock); HTTP Public-API-Contract; Flaky-Retry für PHP-Built-in-Server in `test_http.py`; CI-Job `performance_smoke`; Docs CONTRIBUTING + Quality-Gates DE/EN. PHP-Matrix unverändert 8.3–8.5. SDK unverändert.
- [DE](docs/de/quality-gates.html) / [EN](docs/en/quality-gates.html).

## [WebUI - 5.1.3]

- N12 Extensions v1: Manifest-Schema (`ExtensionManifest`), path-basierter Loader/Registry, Admin-Toggle für optionale Module, Hooks nav / dashboard_widget / webhook_consumer; Beispiel-Extension `maintenance_window`. Kein Remote-Download. SDK unverändert.
- [DE](docs/de/extensions.html) / [EN](docs/en/extensions.html).

## [WebUI - 5.1.2]

- N11 Docker Deepening: Images/Volumes/Networks-Tabs (Listen + Pull/Create/Delete mit Confirm); Container Pause/Unpause; Overview-Metriken. SDK unverändert (bestehende typed Methods).
- [DE](docs/de/docker-deepening.html) / [EN](docs/en/docker-deepening.html).

## [WebUI - 5.1.1]

- N6 Fleet/Multi-Instance: Route `?route=fleet` (Vergleich, Tag-Filter, sichere Bulk-Probe); Tags via Setting `instance_tags` (+ optionale Config-`tags`); Instance-Switcher für OVH, ISPConfig, Nextcloud. Schema unverändert **12**.
- [DE](docs/de/fleet.html) / [EN](docs/en/fleet.html).

## [WebUI - 5.1.0]

- N16 Schema Governance: Sync-Contract `schema.json` ↔ SQLite/MySQL/PostgreSQL; `DataRetention` (Activity/Jobs/Notifications/Events/Audit/Outbox) im Event-Worker + CLI `retention.php`; optionales Encrypt-at-Rest für Webhook-Secrets (`SMF_WEBUI_DATA_KEY`). Schema bleibt **12**.
- [DE](docs/de/schema-governance.html) / [EN](docs/en/schema-governance.html).

## [WebUI - 5.0.9]

- N9 Security Pass: CSRF-Rotation nach Login, Session-Cookie-Lifetime/SID-Härte, `Permissions-Policy`; CI-Job `security_pass` (gitleaks, composer/pip/cargo audit); Threat-Model + Permission-Matrix DE/EN.
- [DE](docs/de/security.html) / [EN](docs/en/security.html).

## [WebUI - 5.0.8]

- TOTP-QR repariert: vendored MIT-Encoder (splitbrain/Kreative) statt fehlerhafter Eigenimplementierung; Quiet Zone (4 Module) für Scanner.

## [WebUI - 5.0.7]

- TOTP-Einrichtung: Inline-SVG-QR-Code im Profil (`QrSvg`, kein CDN); Secret/otpauth weiterhin unter „Manuell eingeben“.

## [WebUI - 5.0.6]

- N2 Identity: optional TOTP (Flag `auth:totp_enabled`, Profil-Enroll, Login-Zwischenschritt, Recovery-Codes) und optional OIDC (Flag `auth:oidc_enabled` + Env `SMF_WEBUI_OIDC_*`, Role-Map, lokaler User-Fallback).
- API-Bearer ohne TOTP; keine Schema-Bump (User-JSON + Settings-Keys). Docs DE/EN Identity.
- [DE](docs/de/identity.html) / [EN](docs/en/identity.html).

## [WebUI - 5.0.5]

- N10 Notification Center: Persistenz `webui_notifications` / `webui_notification_reads` (Schema **12**), Feed aus EventBus (Metrik-Schwellwerte, Analytics-KPI, Webhook-Tests, Provider-Health).
- Shell-Glocke mit Unread-Badge, Mute/Quiet Hours in Einstellungen, UI-Route `?route=notifications`, Public API `api/v1/notifications` (Scope read).
- [DE](docs/de/notifications.html) / [EN](docs/en/notifications.html).

## [WebUI - 5.0.4]

- N3 Events & Jobs: `EventBus` + `webui_events` / `webui_outbox` / `webui_webhook_endpoints` (Schema **11**), HMAC-Webhooks (HTTPS), Queue (`AsyncJobs::enqueue`/`claimNext`), Worker `webui/bin/event-worker.php` + debian13-Timer.
- Audit-UI Tabs Events/Webhooks; Public API `api/v1/events` und `api/v1/jobs` (admin); Activity-`record` emittiert redigierte Events.
- [DE](docs/de/events-jobs.html) / [EN](docs/en/events-jobs.html).

## [WebUI - 5.0.3]

- N7 Observability: `X-Request-Id`, erweitertes local-only `?route=health` (DB/Cache/Queues/Provider-Probe-Summary), optional `?route=metrics-prom` (Prometheus-Text), CLI `backup-state.php` / `restore-state.php` / `migrate.php`.
- N8 Docker: Entrypoint-Migrate, Compose-Profil `postgres`, Image-Tags **5.0.3**; Health-Contract in Docs angeglichen.
- [DE Betrieb](docs/de/operations.html) / [EN ops](docs/en/operations.html) · [DE Docker](docs/de/php-webui-docker.html#n8-503) / [EN Docker](docs/en/php-webui-docker.html#n8-503).

## [SDK - 5.0.1]

- N5 SDK-Parität: `sdk/spec/check_parity.py --strict` prüft `operations.json` gegen PHP/Python/Rust (282 Operationen); CI-Job `sdk_parity` in `security.yml`.
- Fehlende typisierte Methoden in Python (ISPConfig, Nextcloud, OGP) und Rust (ISPConfig, Nextcloud, OVH) nachgezogen; Namenskonvention PHP camelCase / Python+Rust snake_case.
- Docs: [providers.md](docs/providers.md#sdk-parity) · [DE](docs/de/index.html#sdk-parity) / [EN](docs/en/index.html#sdk-parity).

## [WebUI - 5.0.2]

- N4 Modul-Schnitt: OVH-Workspace von Core nach `Modules/ovh/` (Core-Shim deprecated); Modul-Architektur-Docs DE/EN.
- [DE](docs/de/module-architecture.html) / [EN](docs/en/module-architecture.html).

## [WebUI - 5.0.1]

- N1 Public API v1: Routen `api/v1/*` (Session oder Bearer `smf_…`), Scopes read/operate/admin, Token-Store (`webui_api_tokens`, Schema **10**), Endpunkte health/providers/inventory/alerts/activity/tokens.
- OpenAPI `docs/openapi-webui-v1.yaml`, Docs DE/EN; Docker-nginx-Rewrite `/api/…` + `Authorization`-Weitergabe; Contract-Test.
- [DE](docs/de/public-api.html) / [EN](docs/en/public-api.html).

## [SDK - 5.0.0]

- Framework Next: gemeinsame SDK-SemVer **5.0.0** für PHP (`Smf\Sdk\SdkVersion`), Python (`smf_sdk.__version__`) und Rust (`smf_sdk::VERSION` / `Cargo.toml`).
- Release-Policy, `VERSIONS.json`, Migrationshinweise 4.x → 5.0 und Changelog-Trennung SDK vs. WebUI.
- [DE](docs/de/release-policy.html) / [EN](docs/en/release-policy.html) · [migration.md](docs/migration.md#framework-next-5).

## [WebUI - 5.0.0]

- Framework Next: WebUI-SemVer **5.0.0** (`WebUiVersion::VERSION`); Docker-Image-Tags und Docs auf 5.0.0 angeglichen.

## [WebUI 4.8.2] - 2026-12-16

- Offizielles PHP-WebUI Docker/Compose unter `deploy/php-webui/docker/`: Multi-Target-Dockerfile (php-fpm 8.4 + nginx-Sidecar), Entrypoint ohne Default-Passwort, Volumes für Config/State, Healthchecks, `.dockerignore`, CI-Image-Build ohne Registry-Push.
- Docs DE/EN (`php-webui-docker.html`); README und Setup-Docs stellen Docker neben debian13/`setup.sh` als offiziellen PHP-WebUI-Weg; Klarstellung: Python-/Rust-SDKs bleiben headless.
- [DE](docs/de/php-webui-docker.html#docker-482) / [EN](docs/en/php-webui-docker.html#docker-482).

## [WebUI 4.8.1] - 2026-12-16

- Versionsbump auf 4.8.1 inkl. W2.10 Analytics (KPI-Alerts, Export-Worker-Status, Layout-Vorlagen) und W2.11 OGP/LE (Detail-Lifecycle, Ablaufkalender, Protokoll-Vergleich certbot/ssh/sentry).
- [DE Analytics](docs/de/opensearch-analytics-design.html#analytics-4710) / [EN Analytics](docs/en/opensearch-analytics-design.html#analytics-4710) · [DE OGP/LE](docs/de/workspace.html#ogp-le-4711) / [EN OGP/LE](docs/en/workspace.html#ogp-le-4711).
- OGP/LE (W2.11): OGP-Detail mit Instance-URLs und Lifecycle-Confirm; LE-Ablaufkalender inkl. Archivliste, Protokoll-Vergleich certbot/ssh/sentry (aktives Protokoll aus Config); CSRF/Read-only-Nachweise; Raw-API-Link behalten.
- OpenSearch Analytics (W2.10): KPI-Schwellwerte mit Toast und deduplizierter Activity; Export-Liste inkl. Worker/Timer-Hinweis; Layout-Vorlagen je Quelle mit Kopie auf das persönliche Dashboard; compare_previous und Export-Fehlerallowlist unverändert; kein Schema-Drift.
- [DE](docs/de/opensearch-analytics-design.html#analytics-4710) / [EN](docs/en/opensearch-analytics-design.html#analytics-4710).

## [WebUI 4.7.9] - 2026-12-16

- CI: Tests an `instances`-Persistenz, Single-Instance-Inventory-Keys und zweistufigen Config-Diff (`diff_ack`) angepasst; Rust Clippy `manual_clamp`; Python `ruff format`; HTTP-Fixture mit Retry bei PHP-Dev-Server-Abbruch.
- Multi-Instance: Metriken/Alerts/Nav-Status auf Dashboard-Card-Keys (`proxmox` statt `proxmox:default`); MetricCollector filtert nach Provider-Typ; Browser-Selektoren für Connections, ISPConfig-Ressourcen und Guest-Overview.
- [DE](docs/de/sessions-connections.html#ci-479) / [EN](docs/en/sessions-connections.html#ci-479).

## [WebUI 4.7.8] - 2026-12-16

- CI/Multi-Instance: leere Provider-Registry, Single-Instance-Dashboard-Keys, Inventory-Suche über Runtime-Keys, Wizard ohne Secret-Leak in Auth-Feldern; Python UP041, Rust `cargo fmt`; Tests an `instances`-Form angepasst.
- [DE](docs/de/sessions-connections.html#ci-478) / [EN](docs/en/sessions-connections.html#ci-478).

## [WebUI 4.7.7] - 2026-12-15

- PHP-WebUI Grundsetup: `deploy/php-webui/setup.sh` gehärtet (curl/rsync, fehlende Pakete melden, Secrets nicht ins Release rsyncen, Log-Rechte); Trockenlauf/ShellCheck/CI und Docs DE/EN.
- [DE](docs/de/php-webui-setup.html#setup-477) / [EN](docs/en/php-webui-setup.html#setup-477).

## [WebUI 4.7.6] - 2026-12-15

- i18n/a11y/Mobile: Profil-Zeitzone für Audit/Profil/Connections/Invites; sticky erste Tabellenspalte + Card-Fallback; erweiterte Tastaturhilfe; DE/EN-Key-Parity-Contract.
- [DE](docs/de/shell-dashboard.html#i18n-476) / [EN](docs/en/shell-dashboard.html#i18n-476).

## [WebUI 4.7.5] - 2026-12-15

- OVH: DNS-Bulk-Create (Tabellenform, ein Confirm, sequentielle Creates, ein Zone-Refresh, sichtbare Teilfehler); Reboot mit Namensbestätigung; Rescue/Reinstall nur als Docs-Hinweis; DNS-Zielvorschläge inkl. Proxmox-LXC/VM-IPs.
- [DE](docs/de/workspace.html#ovh-475) / [EN](docs/en/workspace.html#ovh-475).

## [WebUI 4.7.4] - 2026-12-15

- Raw/Workbench: Collection-Sichtbarkeit private/team ohne Header-Secrets; redaktierte History-Snapshots + Response-Diff; Query-Steps mit Concurrency-Limit 2; Schema 9.
- [DE](docs/de/dashboard-workbench.html#raw-474) / [EN](docs/en/dashboard-workbench.html#raw-474).

## [WebUI 4.7.3] - 2026-12-15

- DX: Provider-Home-Smoke-Matrix (HTTP + optional Playwright); CONTRIBUTING/docs Laufzeitmatrix und Modul-Scaffold-Hinweise geschärft; Router-/Manifest-/Fixture-Log-Closing unverändert grün.
- [DE](docs/de/php-webui-setup.html#dx-473) / [EN](docs/en/php-webui-setup.html#dx-473).

## [WebUI 4.7.2] - 2026-12-15

- Performance: Admin-Cache-Statistiken (Hits/Misses/Quote/Altersangaben/Einträge je Provider) ohne Payloads; Inventory-Timeout/Partial-UI; Metrics-Retention in Einstellungen an `MetricStore::RETENTION_SECONDS` gekoppelt.
- Docs accounts-performance DE/EN und `performance_cache_contract.php` erweitert. [DE](docs/de/accounts-performance.html#cache-472) / [EN](docs/en/accounts-performance.html#cache-472).

## [WebUI 4.7.1] - 2026-12-15

- Sidebar: ein Navigations-Eintrag pro Providertyp; bei mehreren Instanzen erscheint die Anzahl als `(x)` (kein doppelter Menüpunkt mehr auf der Übersicht). [DE](docs/de/sessions-connections.html#nav-instance-count-471) / [EN](docs/en/sessions-connections.html#nav-instance-count-471).

## [WebUI 4.7.0] - 2026-12-15

- Multi-Serving: alle 9 Providertypen unterstützen benannte Instanzen (`providers.<type>.instances.<slug>` mit `display_name`); Legacy-Einzelobjekte werden beim Lesen/Speichern nach `instances.default` migriert.
- SDK Registry (PHP/Python/Rust): Runtime-Keys `type:instance`, `get`/`byType`/`all`; Connections/Wizard mit Multi-Create, Instanz-Umschalter, Dashboard-Karte je enabled Instanz.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/sessions-connections.html#multi-instance-470) / [EN](docs/en/sessions-connections.html#multi-instance-470).

## [WebUI 4.6.6] - 2026-12-15

- Let’s Encrypt SSH: Channel-Deadlock behoben (`set_combine_stderr` + zeitbegrenztes `recv`); Fingerprint `+`/Leerzeichen; klarere Codes (`ssh_timeout`/`ssh_unreachable`) inkl. `detail=` in der Diagnose.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#le-ssh-466) / [EN](docs/en/workspace.html#le-ssh-466).

## [WebUI 4.6.5] - 2026-12-15

- Connection-Wizard: Protokollwechsel CSP-sicher über externes JS + GET (`?protocol=`), Fallback-Links; Felder (SSH/Sentry/Certbot) aktualisieren sich zuverlässig.
- Verbindungen-Übersicht aufgeräumt: Sammelaktionen und Karten-Aktionen eingeklappt; eine Dialog-Bestätigung statt dreifacher Checkboxen.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/sessions-connections.html#connections-465) / [EN](docs/en/sessions-connections.html#connections-465).

## [WebUI 4.6.4] - 2026-12-15

- Connection-Wizard: Protokoll-/Auth-Wechsel lädt Felder per `form.submit()` ohne HTML5-Validierungsblockade.
- Verbindungen: Einzel-Deaktivieren/Zurücksetzen (Leereintrag ohne Secrets) und Sammelaktionen „alle deaktivieren“ / „alle zurücksetzen“ (Confirm+CSRF).
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/sessions-connections.html#connections-464) / [EN](docs/en/sessions-connections.html#connections-464).

## [WebUI 4.6.3] - 2026-12-15

- Let’s Encrypt SSH: Remote-Certbot wieder als robustes Einzeiler-Skript (PATH + Absolute Pfade) mit `timeout`, damit hängende Snap-/Wrapper nicht als „SSH-Laufzeit fehlt“ enden.
- Klarere Fehlercodes (`pve_ssh_timeout` / `pve_ssh_failed` / `pve_ssh_dependency_missing`); UI zeigt `error=`/`exit=`/SMF_*-Diagnose.
- Fingerprint: bestätigter Probe-Wert aus der Session (Form-URL-Encoding würde `+` zu Leerzeichen machen).

## [WebUI 4.6.2] - 2026-12-15

- Let’s Encrypt SSH: Certbot-Aufruf sucht absolute Binaries (`/usr/bin/certbot`, `/snap/bin/certbot`, …) per `/bin/bash -c` ohne Login-Profil; Diagnose (PATH/SMF_*) erscheint in der Fehlermeldung.
- Fehlerzuordnung: Runtime-/SSH-Fehler nicht mehr fälschlich als „certbot fehlt“.

## [WebUI 4.6.1] - 2026-12-15

- Let’s Encrypt SSH: Remote-Certbot läuft über `bash -lc` mit erweitertem PATH (`/usr/bin`, `/snap/bin`, …) – behebt false „certbot fehlt“ trotz installiertem Certbot in der Login-Shell.
- Klarere Fehlertrennung: nicht gefunden vs. Aufruf fehlgeschlagen (DE/EN).

## [WebUI 4.6.0] - 2026-12-15

- OpenGamePanel: Status ohne Bridge (Inventar + Agent); Create-Wizard aus API (Agent/IP/Spiele/Mods); manuelle ID-Formulare entfernt; Lifecycle braucht IP/Port; Löschen nur mit optionaler Bridge.
- Connection-Wizard: OGP mit Benutzer/Passwort (Bridge optional); LE-SSH auto-probt Fingerprint beim Verbindungstest und verlangt Bestätigung.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#ogp-460) / [EN](docs/en/workspace.html#ogp-460).
- Let’s Encrypt Connection-Wizard: Protokollwechsel lädt die Bindungs-UI neu (`certbot` ohne Tokens, `ssh` mit Passwort/Schlüssel + Fingerprint-Probe/Bestätigung, `sentry` mit Tokens).
- SSH-Test baut die Verbindung auf, prüft TOFU-Fingerprint und remote `certbot --version`; klarere DE/EN-Fehler für fehlendes Certbot (lokal/remote).
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#le-wizard-4512) / [EN](docs/en/workspace.html#le-wizard-4512).
- OpenGamePanel: SDK-Parity für Agent-/Gameserver-/User-/LiteFM-/Addon-/RCON-/Workshop-RPC; WebUI Home mit Listen + Detailseite (Lifecycle inkl. Confirm).
- Let’s Encrypt: Ablaufkalender mit Warnstufen (≤7/14/30), geführte Renew/Archive/Delete; Protokoll-Hinweise certbot/ssh/sentry (DE/EN).
- Certbot-Inventar liefert Ablaufdaten; Schreibaktionen auditieren ohne Secrets und leeren den ReadCache.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#ogp-le-4511) / [EN](docs/en/workspace.html#ogp-le-4511).
- Let’s Encrypt: Connection-Wizard protocol-abhängig – `certbot` ohne Tokens (lokale Pfade), `ssh` mit Host/Benutzer/Fingerprint-Probe (TOFU), `sentry` mit Inventar-/Steuerungs-Token.
- SDK PHP/Python/Rust: `protocol=ssh` über gemeinsame Host-Runtime (`certbot`-Action, allowlistete Certbot-Args); Schema, `providers.example` und Providersetup-Variante `certbot_ssh`.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/setup-guide.html#letsencrypt) / [EN](docs/en/setup-guide.html#letsencrypt).

## [WebUI 4.5.9] - 2026-12-15

- OpenGamePanel: Auth korrigiert auf `username`/`password` mit `POST /ogp_api.php?token/create` (Feld `user`) und `token/test`; optionales statisches `auth.token`; Health über Token-Test.
- Typed Methods `createToken`/`testToken` in PHP/Python/Rust; Schema, `providers.example`, Setup-Guide und Docs DE/EN synchron.
- Synchronized contracts. [DE](docs/de/setup-guide.html#opengamepanel) / [EN](docs/en/setup-guide.html#opengamepanel).

## [WebUI 4.5.8] - 2026-12-15

- Playbooks: Katalog mit drei deklarativen Vorlagen (`lxc-dns`, `website-dns`, `dns-cert`); Verfügbarkeit nur bei aktivierten Pflicht-Providern; DNS-Providerwahl bleibt explizit.
- Lauf-UI mit Schrittstatus (aktuell/erledigt/fehlgeschlagen/abgebrochen), Teilfehler-Hinweis ohne stilles Überspringen; Zertifikatsschritt nur Lesen des Bestands.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/playbooks.html#playbooks-458) / [EN](docs/en/playbooks.html#playbooks-458).

## [WebUI 4.5.7] - 2026-12-15

- Workspace: persistente Assistenten-Drafts mit TTL und Resume nach Login (User/Revision/Scope, ohne Secrets); einheitliche Next-Action-Links; Palette um Nodes/Stacks/Zonen/NC-User aus Cache.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#workspace-457) / [EN](docs/en/workspace.html#workspace-457).

## [WebUI 4.5.6] - 2026-12-15

- Connections: Health-Historie (letzte 10 Tests), Bulk-Test enabled Provider, Pflichtfeld-Checkliste; Duplicate-Draft prominent; Wizard-Hinweise Docker-Pipe/Certbot-Pfade.
- Config-Editor: maskierte Diff-Vorschau vor dem Speichern (keine Secrets im Diff).
- Synchronized DE/EN XML, providers.example, docs and contracts. [DE](docs/de/sessions-connections.html#connections-456) / [EN](docs/en/sessions-connections.html#connections-456).

## [WebUI 4.5.5] - 2026-12-15

- Accounts: Einmal-Token Erstpasswort (`PasswordInvite`, State-Dir, TTL/umask, ungültig nach Nutzung); Audit-Filter um Aktion; redacted CSV unverändert.
- Rechte-Matrix kompakter inkl. Analytics-Hinweis; Session-UX nur eigene Sitzungen.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/accounts-performance.html#accounts-455) / [EN](docs/en/accounts-performance.html#accounts-455).

## [WebUI 4.5.4] - 2026-12-15

- OVH: Listen mit Anzeigenamen/Status/IP statt nur Service-IDs; VPS-/Dedicated-Details mit OS, Hardware, IPs und Gateway (`listVpsIps`, `getDedicatedHardware`, `getDedicatedNetwork` in PHP/Python/Rust).
- DNS: Subdomain-first-Tabelle; Zielvorschläge aus OVH-IPs und ISPConfig-Websites; Hinweis, dass Bestellungen über Manager/Raw-API laufen.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#ovh-454) / [EN](docs/en/workspace.html#ovh-454).

## [WebUI 4.5.3] - 2026-12-15

- Dashboard: Admin-Layout-Vorlagen (ohne Secrets) mit Übernahme inkl. Revisionschutz; optional Threshold-Activity mit Dedupe; Compare-previous für Zeitreihen inkl. Leerstate; Stale/Partial-Hinweise vereinheitlicht (`metrics_stale`/`metrics_partial`).
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/shell-dashboard.html#dashboard-453) / [EN](docs/en/shell-dashboard.html#dashboard-453).

## [WebUI 4.5.2] - 2026-12-15

- Shell: Favoriten in der Sidebar, speicherbare Provider-Reihenfolge (`nav_order` in UiState), Statuspunkte aus Overview-Cache (`provider-status`, max. 30 s).
- Breadcrumbs/Topbar vereinheitlicht für Proxmox, ISPConfig, OVH, Docker, Nextcloud und Analytics; Tastaturhilfe-Dialog DE/EN; Mobile-Drawer/ARIA geprüft.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/shell-dashboard.html#shell-452) / [EN](docs/en/shell-dashboard.html#shell-452).

## [WebUI 4.5.1] - 2026-12-15

- Sicherheit: CSP gehärtet (`object-src`/`connect-src`, Nonce an Script/Style-Tags, kein unsafe-inline); API-Fehler (ui-state, analytics-api, community-api, …) als JSON mit `success`/`code`/`error`.
- Read-Only-Banner mit Hilfe „Warum gesperrt?“ (DE/EN); Login-Throttle liefert 429 + `login_throttled`.
- Contracts/HTTP-Tests für CSRF-JSON, Read-Only-Write-Block und Throttle.
- Synchronized DE/EN XML, docs and contracts. [DE](docs/de/workspace.html#security-451) / [EN](docs/en/workspace.html#security-451).

## [WebUI 4.5.0] - 2026-12-15

- ISPConfig/Nextcloud First-Class-Workspaces: Metrik-Überblick, Tabs (inkl. Cron/Apps), geführte Aktionen mit CSRF/Confirm/Read-Only; PHP-SDK-Methoden + operations.json (Python/Rust unverändert).
- Globale Schnellsuche: Cache-only Navigation inkl. OVH/ISPConfig, Favoriten (Schema 8 `webui_favorites`), Provider-Badges, Dashboard-Widget.
- Audit-Log & Job-Historie: `webui_audit`/`webui_async_jobs` mit Secret-Redaction, Admin-Filteransicht, CSV/JSON-Export; Activity spiegelt ins Audit.
- ISPConfig-Hotfix: Zuordnung/Zielserver zeigen Kunden- und Website-/Servernamen statt Roh-IDs; Übersicht lädt alle Metrikzahlen über gecachte Collections.
- Provider-Setup überarbeitet: wählbare Nutzungsarten (Varianten), Software je OS, kopierbare Install-/Setup-Befehle, nummerierte Schritte; Katalog `variants` + DE/EN; Docs `setup-guide.html`.
- Synchronized DE/EN XMLs, schema 8, docs and contracts. [DE](docs/de/workspace.html#first-class-450) / [EN](docs/en/workspace.html#first-class-450).

## [WebUI 4.2.1] - 2026-12-14

- CI-Fixes: `use RuntimeException`/`Throwable` im FrontController (400 statt Uncaught-500); korruptes `metric_threshold_alert` in de/en.xml; Ruff-Format; Disabled-Provider 200 + Tests; Raw-Browser `#raw-*`; Guest-Card-Count; Wizard-Receipt erst nach Validierung konsumieren.
- Synchronized language XML and HTTP/browser contracts.

## [WebUI 4.2.0] - 2026-12-14

- Provider-Einrichtungsassistent (`providersetup`): Katalog für alle 9 Provider mit Anbinden / manuell / Auto-LXC-VM (nur bei aktivem Proxmox); JSON-Inhaltsmodell unter `catalog/`; LetsEncrypt sentry vs. certbot; Docker-Multi-Endpoint-Hinweise; Connection-Wizard + Duplicate-Draft; Read-only blockiert Provisionierung.
- Docs DE/EN `setup-guide.html`, Provider-Matrix-Spalte „Einrichtung“; Contracts + HTTP/Browser-Smoke.
- Synchronized DE/EN docs and setup contracts. [DE](docs/de/setup-guide.html) / [EN](docs/en/setup-guide.html).
- DX: HTTP-Router in `FrontController` extrahiert (Charaktertests); Modul-Scaffold `webui/bin/create-module.php` + `Modules/_template`; Manifest-Contract für `module.json`/`routes.php`/`lang`; Windows-sicheres Schließen der PHP-Testserver-Logs; Docs/CI PHP-Matrix 8.3/8.4/8.5 mit Vorbereitung 8.6.
- Synchronized CONTRIBUTING and webui.md. Keine Funktionsregression gegenüber 4.1.9.
- Performance/Betrieb: Admin kann den SDK-Lesecache je Provider oder komplett leeren (CSRF/Confirm, Kurzstatus ohne Payloads); `GET ?route=health` local-only JSON; Metrics-Retention-Hinweis in Settings an `MetricStore::RETENTION_SECONDS` und Live-DB-Zähler gekoppelt. UI-State bleibt getrennt.
- Synchronized DE/EN docs and cache/health contracts. [DE](docs/de/accounts-performance.html#cache-419) / [EN](docs/en/accounts-performance.html#cache-419).
- Raw-API/Query: History- und Export-Redaction für sensible Header/Felder (inkl. Bearer); SDK-Snippets PHP/Python/Rust (+ cURL) aus dem letzten Call; User-Collections in `webui_raw_collections` (Schema 7); Response-Vorschau mit Truncate/Expand; admin/`raw`, CSRF und Bestätigung bleiben verbindlich.
- Synchronized DE/EN docs and raw/query contracts. [DE](docs/de/dashboard-workbench.html#raw-418) / [EN](docs/en/dashboard-workbench.html#raw-418).
- OVH IPs: Blöcke inkl. Failover zeigen Typ, Zielservice, Adress- und MAC-Zähler; Detail listet alle IPv4-Adressen eines /24…/32-Blocks mit Virtual MAC vom gerouteten Dedicated-Server. SDK: `getVirtualMac`, `listVirtualMacAddresses` (PHP/Python/Rust + operations.json).
- Synchronized DE/EN docs and IP contracts. [DE](docs/de/workspace.html#ovh-417) / [EN](docs/en/workspace.html#ovh-417).
- OVH First-Class-Workspace: Tabs Überblick/VPS/Dedicated/Domains|DNS/IPs, Kacheln aus SDK-Listen, Reboot/Failover/Virtual-MAC/DNS CRUD+Refresh mit Confirm/CSRF/Read-Only und Cache-Invalidierung; Raw-API bleibt erreichbar. PHP-SDK: typisiertes `listDnsZones`.
- OpenGamePanel und LetsEncrypt: schlanke Home-Views mit Metrik-Kacheln und geführten Aktionen (Start/Stop/Restart bzw. Renew/Archive/Delete); disabled-provider-CTA auch für ovh/opengamepanel/letsencrypt/docker.
- Dashboard-Deep-Links zu OVH-Tabs; Modul- und Core-Sprachen DE/EN; Contract-Tests für Tabs/CSRF/Read-Only.
- Synchronized DE/EN docs and matrix. [DE](docs/de/workspace.html#ovh-416) / [EN](docs/en/workspace.html#ovh-416).
- OpenSearch Analytics: Schema-/Docs-Angaben auf SQL-Schema 6 angeglichen; Export-Status mit sichtbarem Fehlergrund (Allowlist, ohne Sensitive Data); optionaler Vorperioden-Vergleich im Umsatzverlauf; schlankere Navigation für Rolle `analytics`.
- Synchronized DE/EN analytics docs and contracts. [DE](docs/de/opensearch-analytics-design.html) / [EN](docs/en/opensearch-analytics-design.html).
- Docker und Portainer als First-Class-Workspaces: Container-Liste/Detail mit GET-Logs-Tail, Start/Stop/Restart/Delete mit Confirm; Portainer Environment-Switcher persistent pro Benutzer; Stack-Create über ResourceWizard verlinkt.
- Inventory-Cache für Docker/Portainer-Container wird nach Mutationen invalidiert; Read-Only und öffentliche SDK-APIs bleiben verbindlich.
- Synchronized DE/EN module languages and docs. [DE](docs/de/workspace.html#containers-414) / [EN](docs/en/workspace.html#containers-414).
- Proxmox-Erstellen: Primärbutton „VM oder LXC erstellen“; nach Node-Auswahl eigener Schritt zur Wahl von QEMU/VM oder LXC, danach Ressourcenformular. Deep-Links mit `kind=vm|lxc` bleiben gültig.
- Synchronized DE/EN docs and wizard coverage. [DE](docs/de/workspace.html#proxmox-413) / [EN](docs/en/workspace.html#proxmox-413).
- Proxmox-Config-Felder und Pending-Liste kennzeichnen Apply-Klassen: Sofort (Hotplug), Reboot ausreichend, Herunterfahren erforderlich, nur gestoppt; unsichere Keys konservativ als Shutdown.
- Review/Confirm mit Badges und Zusammenfassung; nach dem Speichern konkrete Next-Action-Notice ohne Auto-Shutdown; Pending mit Spalte „Wirksam nach“ und Shutdown-/Reboot-Hinweis.
- Synchronized DE/EN docs and contracts. [DE](docs/de/workspace.html#proxmox-412) / [EN](docs/en/workspace.html#proxmox-412).
- Proxmox-Gastliste: festes Drei-Spalten-Raster ohne verschachtelte Panel-Ränder; Karten mit Status und kombiniertem CPU-/RAM-Balken im normalen Panel-Innenabstand.
- Gastdetail-Liveübersicht am Server-Dashboard ausgerichtet: Status/CPU/RAM als Primärzeile mit Balken, Disk/Netz/Laufzeit als overview-metrics; Polling aktualisiert Texte und Progress-Bars.
- Synchronized DE/EN docs and layout contracts. [DE](docs/de/workspace.html#proxmox-411) / [EN](docs/en/workspace.html#proxmox-411).
- Proxmox-Übersicht zeigt jede VM/LXC als Grundkarte mit Status sowie kombiniertem CPU-/RAM-Balken statt dichter Tabelle; Suche, Filter und Bulk bleiben erhalten.
- Community-Script-Beschreibungen werden als Klartext bereinigt (HTML/Badges nicht als Markup, XSS-sicher); in der Gastdetailansicht bleiben Status/CPU/RAM/Disk/Netz getrennt.
- Synchronized DE/EN docs and coverage for description sanitization plus guest cards. [DE](docs/de/workspace.html#proxmox-410) / [EN](docs/en/workspace.html#proxmox-410).
- Gastbezogene Proxmox-Overview-Kacheln mit GET-Polling über das SDK, 5–300-Sekunden-Benutzerintervall, An/Aus, sichtbarem Refresh-Zustand und letztem Erfolgszeitpunkt. Hidden-Tab-/Pagehide-Pause, Abbruch, Einzelanfrage, Timeout und begrenztes Fehler-Backoff; letzte Werte bei Fehlern klar als veraltet markiert.
- Session-Lock vor Provider-Leseaufrufen freigegeben, Cache bei Polls nicht invalidiert. SDK-Statusprojektion ohne Secrets und ehrlicher Leerzustand für nicht vorhandene Gast-Zeitreihen. Keine globale Gast-Layoutvorgabe oder Änderung an SDK/SQL/Provider-Schema und bestätigten Schreibpfaden.
- DE/EN XML/HTML, PHP/HTTP/session/cache contracts and browser pause/resume coverage synchronized. [DE](docs/de/workspace.html#proxmox-409) / [EN](docs/en/workspace.html#proxmox-409).
- Proxmox-Gastdetails für QEMU und LXC: lesbare Gruppen für Identität, CPU/RAM, Laufwerke/Mountpoints, Netzwerk, Cloud-Init/Features und Startoptionen; zusätzlich bereinigte, aufklappbare Rohdaten.
- Konfiguration und Laufzeitstatus unabhängig lesbar, Rechte-/API-Warnungen statt abgebrochener Ansicht. Formatierte Laufzeit, korrekte Einheiten und Byte-Zähler; unbekannte Werte ohne erfundene Kapazitäten. Erweiterte rekursive Redaktion vertraulicher Felder.
- Synchronized DE/EN XML/HTML, PHP/HTTP contracts and keyboard/mobile/theme browser checks. SDK, configuration, SQL schema 6 and confirmed write paths unchanged. [DE](docs/de/workspace.html#proxmox-408) / [EN](docs/en/workspace.html#proxmox-408).

## [WebUI 4.0.7] - 2026-12-13

- Nextcloud mit getrennten Überblick-/Benutzer-/Gruppenansichten, serverseitiger Listensuche und Pagination, Benutzer-/Gruppendetails und bereinigtem Cache ohne N+1-Abfragen. Leere Ergebnisse, fehlende Scopes, Authentifizierungsfehler und ungültige Antworten klar unterschieden; Teilfehler verdecken andere Bereiche nicht.
- Dashboard verlinkt direkt auf Benutzer; Erstellungs-Folgeaktionen auf passende Listen. Bestehende bestätigte Assistenten bleiben erhalten. Deaktivierte Provider aus Sidebar entfernt, direkte Unteransichten 404; Core-Leerzustand für alte Übersichtslinks bleibt kompatibel.
- DE/EN XML/HTML, native/HTTP/browser coverage synchronized. Public SDK contracts, configuration and SQL schema 6 unchanged. [DE](docs/de/nextcloud-workspace.html) / [EN](docs/en/nextcloud-workspace.html).

## [WebUI 4.0.6] - 2026-12-13

- Einheitliche globale Suche und stabile Seitennavigation für ISPConfig-Entities einschließlich Kunden, 25/50/100 Zeilen; Kunden-Bulkread ersetzt Einzelfanout. Zugeordnete Ressourcen mit eigenen Such-/Seitensteuerungen und beziehungserhaltenden Links ohne Detailabfragen pro Zeile.
- Management-Formulare mit DE/EN-Hinweis auf ungespeicherte Änderungen; Schutz beim Schließen, Escape und Navigieren. Vollständiger Field-Dictionary-Sprachvertrag.
- Optionaler DNS-Folgeschritt nach Website-/Domain-Erstellung: explizite Auswahl aktiver, verbundener ISPConfig-/OVH-Ziele, kontextabhängige A/AAAA/CNAME/MX-Vorschläge, separate Confirm-/CSRF-Prüfung, einmaliger anmeldungs-/konfigurationsgebundener Entwurf, keine Überschreibung vorhandener Records, erkennbare Teilfehler. Ohne Auswahl keine DNS-Mutation. SDK und SQL-Schema 6 unverändert.
- DE/EN HTML/XML and PHP/HTTP/browser contracts synchronized. [DE](docs/de/ispconfig-details.html#ispconfig-406) / [EN](docs/en/hosting-cloud.html#ispconfig-406).

## [WebUI 4.0.5] - 2026-12-13

- Separates, standardmäßig deaktiviertes Playbook-Modul mit Admin-Aktivierung, Registry-/Verbindungsprüfung, Eigentümerbindung und einzeln bestätigten Schritten. Vorlage LXC → explizit gewähltes ISPConfig/OVH-DNS → optionale lesende Zertifikatsbestandsabfrage; DNS wartet auf erfolgreichen Proxmox-Task. Kein automatischer Rollback oder Zertifikatsausstellung.
- Proxmox: Snapshot-Namensprüfung und Leerzustände, Gast-gebundene Task-Logs mit 5-Sekunden-Polling und Terminalzustand, bestätigter Bulk Start/Stop für sichtbare Gäste sowie frischer Installationsreview für fehlgeschlagene Community-Jobs ohne kopierte Secrets.
- Portable SQL schema 6 for owned playbook state and public retry metadata, synchronized DE/EN XML/HTML, HTTP/native/browser coverage. Public SDK contracts unchanged. [DE](docs/de/playbooks.html) / [EN](docs/en/playbooks.html).

## [WebUI 4.0.4] - 2026-12-13

- Gemeinsame Review-, Bestätigungs- und Erfolgsmuster für Ressourcen-/Hosting-Assistenten und Aktionen; verbrauchte Entwürfe nicht erneut ausführbar. Einmalige, revisions- und anmeldungsgebundene Erfolgsmeldung mit 1–3 passenden Links innerhalb des aktiven Providers.
- Command-Palette liest normalisierte VM-/LXC-, Website- und Containerdaten aus vorhandenen Caches; direkte ISPConfig-Website-Detailtreffer, Rollen-/Providerfilter und Kennzeichnung der Cache-Herkunft. Keine zusätzlichen Provider-Aufrufe für Suche oder Folgeaktionen.
- Shared wizard UX, safe follow-up navigation and cached inventory search. Core DE/EN, HTTP/contracts and browser coverage; SDK/configuration/SQL schema unchanged. [DE](docs/de/workspace.html#wizard-ux) / [EN](docs/en/hosting-cloud.html#wizard-ux).

## [WebUI 4.0.3] - 2026-12-13

- Eigene aktive Sitzungen mit Gerät/IP/Zeit und gezieltem, bestätigtem Widerruf; aktuelle Sitzung und fremde Konten geschützt. SQL-Schema 5 für SQLite, MariaDB/MySQL und PostgreSQL ohne Cookie-IDs oder Klartextzugänge.
- Verbindungskarten mit revisionsgebundenen Testmetadaten; JSON-Zeilenhinweise und klarere Konfliktmeldung. Maskierter Admin-Export/Editor und bestätigte Duplikate ohne Auth/Header; SDK-Vertrag unverändert.
- Owned session inventory, targeted revocation, persistent connection checks, masked exports and secret-free connection drafts. DE/EN, native database/HTTP contracts and browser tests. [DE](docs/de/sessions-connections.html) / [EN](docs/en/sessions-connections.html).

## [WebUI 4.0.2] - 2026-12-13

- Rechte-Matrix direkt aus der Rollenprüfung; Profilaktion zum Widerruf anderer Sitzungen mit Erhalt der eigenen Anmeldung. Konfigurierbare Mindest-Passwortlänge (12–72 UTF-8-Bytes) gemeinsam für WebUI und Setup-CLI; bestehende Anmeldungen bleiben gültig.
- Einheitliche Konto-Aktivitäten für Anlage, Änderung, Sperre und Freischaltung. CLI schützt den letzten Administrator und erhält unter Linux Dateibesitzer und Gruppe. Konto-JSON bleibt kompatibel; SDK und SQL-Schema unverändert.
- Role permissions matrix, other-session revocation, shared password policy and canonical account activity events. DE/EN, account contracts and browser smoke coverage. [DE](docs/de/accounts-performance.html#account-controls) / [EN](docs/en/accounts-performance.html#account-controls).

## [WebUI 4.0.1] - 2026-12-13

- Kontextbezogene Topbar/Breadcrumbs, zuletzt besuchte Lesewege in der Command-Palette, mobile Fokusführung und klare ARIA-Zustände; verbesserter Light-/Dark-Kontrast. Sichtbare WebUI-Version zentralisiert.
- Provider-Deep-Links für Schwellwertmeldungen, gemeinsamer Problemfilter, sichtbare Refresh-/Pause-Zustände und differenzierte Leer-/Teil-/Fehlerzustände. Alte Widget-IDs werden beim Lesen sicher bereinigt; bestehende Layouts und SDK-Verträge bleiben erhalten.
- Route-aware shell, tab-scoped recent navigation, accessible palette/drawer, actionable metric alerts and explicit polling states. No SDK, SQL schema or build-tool changes. [DE](docs/de/shell-dashboard.html) / [EN](docs/en/shell-dashboard.html).

## [4.0.0] - 2026-12-12

- 2026-12-13: Proxmox-Verwaltung mit dynamischen Netzwerk-/Storage-/CPU-Optionen, QEMU/Cloud-Init, Gastdetails, Netzwerkbearbeitung, Snapshots, Templates/Klonen und Backup-Erstellung. ISPConfig-CRUD mit zentralem DE/EN-Feld-Dictionary, Delta-Updates und verknüpften Ressourcen.
- Official Community Scripts catalogue, reviewed standard/advanced installations, per-job SSH credentials, verified host fingerprints, background terminal/input/cancel through the headless PHP/Python/Rust SDK runtime. SQL schema 4, fixtures and browser checks. [DE](docs/de/infrastructure-management.html) / [EN](docs/en/infrastructure-management.html).
- OpenSearch Analytics implementiert: zehn asynchrone Widget-Module, globale Filter, persönliche Layouts, Widget-Konfiguration und Detaildialoge, vollständige private CSV-Hintergrundexporte. Mandanten-ACL und eingeschränkte Analytics-Kontorolle; SQL-Schema 3 für SQLite/MySQL/PostgreSQL, Systemkatalog und DE/EN synchron.
- Implemented OpenSearch Analytics through the existing PHP SDK: tenant-scoped sources, configurable widgets, charts, drilldowns, signed cursors and background CSV exports. Active Shopware alias avoids duplicate rollovers; missing event indices remain explicit empty states. [DE](docs/de/opensearch-analytics-design.html) / [EN](docs/en/opensearch-analytics-design.html).
- ISPConfig: zwölf Ressourcenbereiche mit Detailansichten und korrekten Kunden-/Website-Zuordnungen, PHP-/SSI-/SSL-Werten, FTP/SSH, Datenbanken, Mail und DNS-Records. Geheime Felder werden vor dem privaten Caching entfernt.
- Dashboard und Lesecache standardmäßig fünf Sekunden; persönliche Rate 5–300 Sekunden. Bilingual details and configuration: [DE](docs/de/ispconfig-details.html) / [EN](docs/en/ispconfig-details.html).
- Phase 1: Dark-/Light-Layout, einklappbare Navigation und Strg+K; benutzerspezifische Drag-/Resize-Widgets, echte 7-Tage-Messhistorie mit optionalem PHP-Sammler und Health-/Schwellwertanzeigen. Chart.js und Gridstack lokal mit Lizenz/Integritätsmanifest.
- Verbindungen mit bestätigten Provider-Toggles und SDK-Tests; Raw-Workbench mit redigierten Code-Exporten und Metadaten-History. Lokaler Query-Vorlagenparser, visueller Multi-Step-Builder, Review, begrenzte lesende Ausführung, Joins und eigene Snippets. SQL-Schema 2 synchron für SQLite/MariaDB/PostgreSQL.

Phase 1 adds a modern PHP dashboard, owned widget layouts, measured time series, connection controls and a read-only query workbench. Detailed scope, limits, schema migration and collector setup: [DE](docs/de/dashboard-workbench.html) / [EN](docs/en/dashboard-workbench.html).

- Lokale Benutzerverwaltung mit Rollen, Kontosperren, Passwort-Reset und geschütztem Administratorkonto; eigenes Profil mit Kontaktangaben, Sprache, Zeitzone und Passwortänderung. Revisionsprüfung und Sitzungswiderruf erhalten das bestehende private JSON-Kontoformat.
- Schnelleres Dashboard durch asynchrones Laden, privaten gemeinsamen Lesecache, freigegebene Sitzungssperren bei Provider-Abfragen und SQL-Signaturprüfung statt wiederholtem DDL. Cache-TTL konfigurierbar; bestätigte Schreibpfade bleiben ungecached.

Local user management and personal profiles now include roles, account status, contacts, language, time zone and password changes with session revocation. Asynchronous inventory loading, a shared private read cache and SQL signature checks reduce page latency. See [DE](docs/de/accounts-performance.html) / [EN](docs/en/accounts-performance.html).

- Gemeinsame Verwaltungsoberfläche mit Infrastrukturübersicht, Proxmox-/Portainer-Bestandslisten, Suche, Ressourcen-Details und geführten Verbindungs-/Bereitstellungsassistenten. Fachliche ISPConfig-/Nextcloud-Arbeitsbereiche ergänzen Hosting und Cloud.
- LanguageManager mit Core-/Modul-XML für DE/EN integriert; PortablePDO, PortableStatement und DatabaseManager speichern lokale Einstellungen und Aktivitätsmetadaten über SQLite, MySQL/MariaDB oder PostgreSQL. Die Benutzerdatei und Provider-Zugänge bleiben außerhalb des Webroots in JSON.
- Serverseitiger Lesemodus als Standard; schreibende Abläufe erfordern Rolle, CSRF, Bestätigung und bei Assistenten einen zeitlich begrenzten, einmalig verwendbaren Entwurf. Keine Live-Schreibtests an produktiven Providern.
- Proxmox: sichtbare Audit-Rechte bei leeren Bestandslisten prüfen, eingeschränkten Zugriff erklären und Ressourcenentwürfe ohne notwendige Zieloptionen sperren.
- Neue HTTP-/Browser-/Datenbanktests und zweisprachige Anleitung: [DE](docs/de/workspace.html) · [EN](docs/en/workspace.html).
- Debian-13-LXC: Nginx-/PHP-FPM-Vorlagen mit getrenntem Dienstkonto, öffentlichem Webroot und privaten Laufzeitdaten. Unbekannte Dateipfade liefern 404. Installation mit PHP 8.4 sowie Desktop-/Mobil-Browsertests und lesenden Live-Provider-Aufrufen geprüft; Betriebsanleitung auf DE/EN ergänzt.
- ISPConfig-SOAP ist mit der in PHP 8.5 erweiterten `SoapClient::__doRequest`-Signatur kompatibel; PHP 8.3/8.4 bleiben unterstützt. Vertragsprüfungen decken SOAP-Erfolg, Fehler und Sitzungsende ab; CI verlangt die SOAP-Erweiterung vor dem Testlauf.
- GitHub Actions verwendet die vorhandenen PHP-, Python-, Rust- und WebUI-Tests statt entfernter Test- und Release-Skripte der alten Architektur.
- Paketprüfung für Composer-ZIP, Python-Wheel/Quellarchiv und Rust-Crate; isolierte Nutzung von PHP-Archiv und Wheel. Gepinnte Actions verwenden aktuelle Versionen.
- Regressionstest für fehlende Workflow-Eingaben, Provider-/Modulkonsistenz und HTML-Links; pytest und PyYAML als Entwicklungsabhängigkeiten ergänzt.
- Zweisprachige HTML-Dokumentation mit CI-Ablauf, SDK-Beispielen, Provider-Konfiguration und aktuellem Status der integrierten Datenbank-/XML-Sprachunterstützung.
- SDK-Buildverzeichnisse und private Provider-/WebUI-Konfiguration werden beim Git-Upload ignoriert. Version 3.2.7 bleibt ein separates Backup.

GitHub Actions now runs the existing 4.0.0 SDK/WebUI tests, builds native SDK packages and checks workflow inputs and documentation links. See the [English HTML documentation](docs/en/index.html) for the CI process and current architecture status. Version 3.2.7 remains a separate backup.

ISPConfig SOAP now accepts PHP 8.5's additional optional `SoapClient::__doRequest` parameter while retaining PHP 8.3/8.4 compatibility. Contract checks cover SOAP success, faults and session cleanup; CI requires the SOAP extension before running them.

Debian 13 LXC deployment adds Nginx/PHP-FPM templates with a dedicated service account and separate private runtime data. Unknown paths return 404. PHP 8.4, desktop/mobile browser tests and read-only live provider requests were verified; bilingual deployment instructions are included.

The shared workspace adds guided connections and resource workflows, infrastructure inventories, DE/EN XML translations and portable WebUI settings/activity storage. Server-enforced read-only mode is the default; mutations require roles, CSRF, confirmation and single-use wizard drafts. Existing provider/user JSON files are preserved during deployment. Empty Proxmox inventories trigger an optional audit-privilege check; limited access and missing required wizard choices are explained explicitly.

## [3.11.6] - 2026-12-06

- Der Dateikopf von `framework.php` trägt die Release-Version. Die Paketprüfung vergleicht sie mit der Systemkonfiguration.
- Die Ticket-API prüft JSON-Felder und erzeugt auch bei parallelen Anfragen eindeutige Ticketnummern. Das öffentliche Formular übermittelt die Formularfreigabe.
- Der Endpoint-Tester schlägt registrierte Aktionen vor, unterstützt LXC-Gäste und bietet lesende Abfragen für Portainer und Servermonitor. Die Diagnose blendet Provider-Schlüssel aus.
- ISPConfig lädt Kunden und ordnet Websites, Postfächer, Datenbanken und FTP-Konten ihrer Kundengruppe zu. Die Zuordnung steht eigenen UIs im Framework zur Verfügung.
- Virtual MAC verwendet das gemeinsame OVH-Inventar für Seitenansicht und API. Die Übersicht verarbeitet MAC-Objekte und zugehörige IP-Adressen. Erstellung und Zuordnung verwenden die von OVH verlangte IPv4-Adresse und den VM-Namen.

## [3.11.5] - 2026-12-06

- Der API-Endpoint-Tester trennt die Modulaktion vom Zielaufruf. Der gemeinsame Dienst ist über `FrameworkServices::endpointTester()` auch in eigenen Oberflächen verfügbar. Schreibtests müssen bestätigt werden.

## [3.11.4] - 2026-12-06

- Abgelaufene Zertifikate lassen sich im AdminUI über den Agenten prüfen, archivieren oder nach Eingabe des Zertifikatsnamens endgültig löschen. Der Agent prüft bekannte Konfigurationsverweise erneut vor jeder Änderung.
- Certbot-Standardbestände ohne Erneuerungsdatei können geprüft und bei passenden Sicherheitsprüfungen bereinigt werden.

## [3.11.3] - 2026-12-06

- Servermonitor zeigt Agentenversion, veröffentlichtes Paket und Updateverlauf. Nach einmaliger Einrichtung können Admins signierte Updates je Agent freigeben. Erfolg wird erst nach Rückmeldung der Zielversion angezeigt.
- Module können über `FrameworkServices` Aufträge für bekannte Aktionen an registrierte Agenten senden. Der Agent prüft Aktionskennung und lokalen Zielumfang und meldet das Ergebnis zurück.

## [3.11.2] - 2026-12-06

- Eine Modulverwaltung unter **Module**. Der alte Plugin-Tab leitet dorthin weiter. Aktive Module erhalten einen direkten Eintrag in der Navigation.
- Das Zertifikatsmodul bietet ein einmalig auf dem Zielserver ausführbares Werkzeug für Prüfung, Archivierung und bestätigtes Löschen aus lokalen Certbot- und acme.sh-Speichern.

## [3.11.1] - 2026-12-06

- Portainer-Agenten werden im Inventar und im Containerdialog gegen dieselbe Serverversion geprüft. Der Dialog prüft das konkrete Ziel-Tag in der Registry.
- Servermonitor mit Agenten und Zertifikatsverwaltung sind einzeln schaltbare Module. Die lokale Zertifikatsliste zeigt, warum eine Archivierung gesperrt ist, und verlinkt auf den Agenten-Updatebefehl.
- Eigene UIs können die Provider- und Monitoring-Dienste aus `framework.php` über `FrameworkServices` und die vorhandene `ServiceManager`-API aufrufen.

## [3.11.0] - 2026-12-06

- Serverkarten markieren Warnungen und kritische Zustände farblich und zeigen die auslösenden Prüfungen mit ihrer Meldung.
- Neues AdminUI mit Infrastrukturübersicht, kompakten Serverkarten und einer separaten Verwaltung je Agent.
- Serverkarten zeigen erkannte Dienste und verdichtete Live-Kennzahlen. PHP-FPM meldet Worker und lesbare Prozesslimits je Version. Agenten liefern Docker-, Cron-, systemd- und Zertifikatsinventare.
- Proxmox-Inventar enthält VMs und LXC. Das OVH-IP-Inventar lädt separat von Reverse-DNS- und MAC-Daten. Admin-Sitzungen laufen nach 15 Minuten Inaktivität ab.
- Portainer ist als Framework-Modul und als lesender Dienst der Basis verfügbar. Der Admin kann Docker-Umgebungen und Container filtern und im Modul verfügbare Image-Updates prüfen.
- Die Portainer-Update-Übersicht zeigt die Serverversion, Agent-Ist- und Zielversion je Umgebung sowie getrennt die Docker-Engine-Version. Je Container zeigt der Image-Abgleich Digests und erkennt bereits heruntergeladene Ziel-Images.
- Das Zertifikatsmodul bündelt öffentliche HTTPS-Prüfung, Agenteninventare und den optionalen CertBot-WebUI-Anschluss. Bestätigte Einzelaufträge archivieren unterstützte abgelaufene Certbot- und acme.sh-Bestände auf dem jeweiligen Linux-Host.
- Der Agenteninstaller kann bestehende Installationen mit ihrer lokalen Konfiguration aktualisieren. Die Archivierung erfordert einen aktualisierten Agenten. Archivierte Dateien und Wiederherstellungsliste liegen in einem root-geschützten Verzeichnis auf dem jeweiligen Host.

## [3.10.0] - 2026-10-24

AP31 und AP35–AP46: eigenständige Provider-/Produktmodule und vollständiger Gameserverweg.

- Deklarierte Provider-/Produkt-/UI-/Workerbeiträge; gemeinsame verschlüsselte Anschlüsse und begrenzte Fähigkeitsnachweise für OGP, ISPConfig, Proxmox und OVH.
- Gameserverangebote mit geprüften Spiel-/Moddefinitionen, Startkarte, Slots, Preisberechnung und exklusiven Portkontingenten. Bestätigte Bereitstellung, Kundensteuerung/RCON, Verlängerung, Sperre und gezielte Beendigung im gemeinsamen Zahlungs-/Rechnungs-/Vertragsweg.
- Optionale GPL-lizenzierte OGP-Erweiterung für Installationsstatus, physische Identität, zufällige Spielverzeichnisse, begrenzte Logs und bestätigte Homeentfernung. Initialisierte Startparameter umgehen den PHP-8-Fehler leerer nativer OGP-Parameter, ohne bestehende OGP-Dateien zu ersetzen.
- Physische Trennung von Webhosting- und VPS-Fachlogik, Schema, Worker- und UI-Beiträgen. Reduzierte Hosting- und Gameserverinstallationen benötigen die jeweils fremden Providerdateien nicht.
- Gemeinsame Einrichtung mit SMTP-Test an eigene Adresse und echtem Workerheartbeat; angemeldeter Upgrade-/Recoveryweg mit nativer Datenbank- und privater Konfigurationssicherung.
- Reproduzierbare, separat signierte Kern-/Commerce-/Provider-/Produktpakete. CLI prüft Schlüssel-Fingerprint, Signatur, Dateiinhalte und alle Abhängigkeiten vor Installation; fehlerhafte Modulmigrationen rollen Quelle und Datenbank zurück.
- ISPConfig-DKIM ist optional; verfügbare Funktionen und ausdrücklich hinterlegte Benutzerfreigaben bleiben getrennt. Proxmox-/OVH-Schreibfähigkeiten folgen den jeweiligen Berechtigungen. Deaktivierte oder geänderte Anschlüsse sperren alte Adapter vor Zugriffen.
- Reale, begrenzte OGP-/SteamCMD-Abnahme einschließlich laufender Half-Life-Testleistung, RCON und kontrollierter Entfernung; die ursprünglichen fünf Homes bleiben unverändert. Kein echter Zahlungsumsatz. Andere Provider-Neuanlagen sind nicht Teil dieser Liveabnahme.

Upgradehinweise, Paketprüfung, API-Grenzen und Prüfdetails: [Modulbetrieb](docs/pruefung-2026-10-24/MODULE-AP31-AP46.md). Linux/SteamCMD ist der freigegebene OGP-Direktweg; Windows, Rsync und nicht durchsetzbare RAM-/Disk-/CPU-Garantien bleiben Anfragebetrieb. Sandbox bleibt Standard.

## [3.9.9] - 2026-10-24

Öffentliches Sammelrelease des modularen Shops (AP18–AP27) und der geschützten Erstinstallation (AP32–AP34). Der bisherige interne Stand 3.3.0 wurde nicht separat veröffentlicht.

### Installation und OpenGamePanel

- Neuer Arbeitsplan AP31–AP46 für eigenständige Provider-/Produktmodule und den vollständigen Gameserver-Verkaufsablauf über OpenGamePanel.
- Geschützter Browserassistent für neue Shops ohne vorbereitete Konfiguration: Datenbank, privater Speicher, Administrator, Mailverfahren, Modulauswahl und Sandbox. CLI-Einstieg und FTP-Freigabedatei mit eigenem HTTP-Schutz.
- Lokale Installationshinweise und gezielte HTTPS-Prüfungen von ISPConfig/OGP mit bestehenden Zugangsdaten. Nicht überprüfbare Systeme werden nicht als fehlende Installation ausgegeben; ungeprüfte Anschlüsse bleiben aus.
- Wiederaufnahme nach Installationsabbruch, Schutz vorhandener Datenbanken/Konten und Ausschluss privater Installationsschlüssel aus Update-/Releasepaketen.
- Bestehende OGP-Tokenprüfung und explizite Tokenanlage übertragen Geheimnisse im POST-Body; eine fehlgeschlagene Anmeldung wird nicht als gültiger Token übernommen.
- Automatische OGP-Gameserverbereitstellung bleibt Teil der noch offenen Fachpakete. Keine erneute Installation des bestehenden Testsystems.

### Modularer Kern und Shop (bisheriger Stand 3.3.0)

AP18–AP27: modularer Kern und Übernahme des vorhandenen Online Shops. Auf dem eigenen Testsystem am 24.10.2026 aktiviert und abgenommen; dieser Stand ist in 3.9.9 enthalten.

- Namensraum-Autoloading, Servicecontainer, geprüfte Modulmanifeste und explizite, mit Prüfsummen gesicherte Migrationen. Elf Shop-Erweiterungen lassen sich unabhängig innerhalb ihrer Abhängigkeiten schalten.
- Gemeinsame Kunden-/Adminidentität, CSRF und Providerkonten für Framework und Shop. Öffentlicher Zustand ohne Infrastrukturdetails, zugeordnete Exporte und korrelierte Betriebsereignisse.
- Netzwerkänderung mit wirklichem Proxmox-Node, erhaltenen NIC-Optionen und überprüfter Cloud-Init-IP-Konfiguration statt festem `pve`.
- Bestehender Katalog, Konfigurator, Anfragen, Angebote, PayPal, Worker, Rechnungen/PDF, Verträge, Benachrichtigungen und Erweiterungsabos hinter Modulgrenzen übernommen. Betreiberwerte und private Dateien bleiben getrennt.
- PayPal prüft Betrag, Währung, Empfänger und Signatur; Zahlungs- und Ereignisreferenzen verhindern doppelte Buchungen. Sandbox und Livezugriffe sind getrennt.
- Dauerhafte Jobs mit Sperren, Phasen und Klärungszustand für unsichere Providerresultate. Abgelaufene Worker dürfen keinen Abschluss buchen; Sandbox-Aufträge können keine Live-Ressourcen anlegen.
- Prüffähiger Shopimport mit ID-Abgleich, Betragsvergleich, Schlüsselwechsel, PDF-Prüfsummen, Wiederholschutz und Wiederherstellung. Name-basierte Modulbestände des Testservers werden verlustfrei ergänzt.
- Direkte Kernanmeldungen laden die private Konfiguration vor der Sicherheitsinitialisierung; leere Verwaltungsseiten und das bisherige Kunden-Dashboard funktionieren auch beim gemeinsamen Shopzugang.
- Keine Providerzugangsdaten per Mail. Schrift-/PDF-/Mailbibliotheken und ihre Lizenzen liegen im optionalen Shop-Paket.

Installation und Grenzen: [Modularer Betrieb](docs/pruefung-2026-10-24/BETRIEB-AP18-AP27.md). Prüf- und Servernachweis: [AP18–AP27](docs/pruefung-2026-10-24/UMSETZUNG-AP18-AP27.md).

## [3.2.8] - 2026-10-24

Sicherheits- und Stabilitätsrelease des geprüften 3.2-Zweigs (AP01–AP17).

### Upgradevoraussetzungen

- **PHP >= 8.3 ist erforderlich**; die bisherige Angabe PHP >= 7.4 ist aufgehoben.
- Anwendung, Datenbank und private Konfiguration einschließlich Schlüssel gemeinsam sichern; Migration ausdrücklich mit `php bin/migrate.php` ausführen. Webinstaller und bisheriger unsignierter Web-Updater sind gesperrt.
- MongoDB ist nicht unterstützt; alte Bestätigungs-/Remember-Links werden widerrufen. Providerzugänge werden privat serverseitig gepflegt.

### Sicherheit

- Gemeinsame Identität, Rollen-/Ressourcenprüfung, CSRF, Zugriffslimits, sichere Sitzungen und rotierende gehashte Remember-Tokens.
- Diagnose-/Includezugriffe geschlossen, Dateien und Exporte an Eigentümer gebunden; private Konfiguration und Schlüssel geschützt.
- TLS-/Hostnameprüfung für Provider und SMTPS; keine Benutzerpasswörter per Mail.

### Behoben und ergänzt

- Registrierung, E-Mail-Bestätigung, erneuter Versand, Ablauf/Wiederverwendung und Passwort-Rücksetzlinks.
- Verbindliches Schema mit 41 Kerntabellen, Prüfsummenmigration und CLI-Neuinstallation ohne Beispielkonten. SQL-Adapter für SQLite, MySQL/MariaDB und PostgreSQL korrigiert.
- Fehlende Nutzer-/Providermethoden, Ergebnisverträge, Teilfehler und Schutz des letzten aktiven Administrators.
- Numerische/Textvalidierung, Sprachen, UTF-8, Proxmox-Rendering, statisches JavaScript und geschützte JSON-Konfiguration.
- Signierte Updateaufträge mit CLI-Worker, obligatorischer Sicherung, Kandidatenmigration, atomarem Wechsel und kontrolliertem Rückrollen.
- Lokale Browserbibliotheken, private Einstellungsdatei, korrekte Apache-2.0-Lizenz, Plattform-/Upgrade-Dokumentation und Regressionen.

Releasepaket, Upgradegrenzen und Prüfungen: [Release Notes 3.2.8](docs/releases/3.2.8.md). Der separate 3.3.0-Modulmanager und das spätere Shopsystem sind nicht enthalten.

## [3.2.7]

### Hinzugefügt

#### Erweiterte ISPConfig-API-Funktionen

- **37 neue ISPConfig-Funktionen** über den ServiceManager hinzugefügt
- **DNS-Funktionen (13 Funktionen)**:
  - `getISPConfigDNSZones()` - DNS-Zonen abrufen
  - `getISPConfigDNSZone($zoneId)` - Einzelne DNS-Zone abrufen
  - `getISPConfigDNSARecords()` - A-Records abrufen
  - `getISPConfigDNSAAAARecords()` - AAAA-Records abrufen
  - `getISPConfigDNSCNAMERecords()` - CNAME-Records abrufen
  - `getISPConfigDNSMXRecords()` - MX-Records abrufen
  - `getISPConfigDNSTXTRecords()` - TXT-Records abrufen
  - `createISPConfigDNSZone($zoneData)` - DNS-Zone erstellen
  - `createISPConfigDNSARecord($recordData)` - A-Record erstellen
  - `createISPConfigDNSCNAMERecord($recordData)` - CNAME-Record erstellen
  - `createISPConfigDNSMXRecord($recordData)` - MX-Record erstellen
  - `createISPConfigDNSTXTRecord($recordData)` - TXT-Record erstellen
  - `updateISPConfigDNSARecord($recordId, $recordData)` - A-Record bearbeiten
  - `deleteISPConfigDNSARecord($recordId)` - A-Record löschen
- **Mail-Funktionen (12 Funktionen)**:
  - `getISPConfigMailDomains()` - Mail-Domains abrufen
  - `getISPConfigMailAliases()` - Mail-Aliases abrufen
  - `getISPConfigMailForwards()` - Mail-Forwards abrufen
  - `getISPConfigMailCatchalls()` - Mail-Catchalls abrufen
  - `getISPConfigMailBlacklists()` - Mail-Blacklists abrufen
  - `getISPConfigMailWhitelists()` - Mail-Whitelists abrufen
  - `createISPConfigMailDomain($domainData)` - Mail-Domain erstellen
  - `createISPConfigMailAlias($aliasData)` - Mail-Alias erstellen
  - `createISPConfigMailForward($forwardData)` - Mail-Forward erstellen
  - `createISPConfigMailCatchall($catchallData)` - Mail-Catchall erstellen
  - `updateISPConfigMailAlias($aliasId, $aliasData)` - Mail-Alias bearbeiten
  - `deleteISPConfigMailAlias($aliasId)` - Mail-Alias löschen
- **Sites-Funktionen (12 Funktionen)**:
  - `getISPConfigFTPUsers()` - FTP-Users abrufen
  - `getISPConfigShellUsers()` - Shell-Users abrufen
  - `getISPConfigCronJobs()` - Cron-Jobs abrufen
  - `getISPConfigDatabaseUsers()` - Database-Users abrufen
  - `getISPConfigWebSubdomains()` - Web-Subdomains abrufen
  - `getISPConfigWebAliasdomains()` - Web-Aliasdomains abrufen
  - `createISPConfigFTPUser($userData)` - FTP-User erstellen
  - `createISPConfigShellUser($userData)` - Shell-User erstellen
  - `createISPConfigCronJob($jobData)` - Cron-Job erstellen
  - `createISPConfigDatabaseUser($userData)` - Database-User erstellen
  - `createISPConfigWebSubdomain($subdomainData)` - Web-Subdomain erstellen
  - `createISPConfigWebAliasdomain($aliasdomainData)` - Web-Aliasdomain erstellen
  - `updateISPConfigFTPUser($userId, $userData)` - FTP-User bearbeiten
  - `updateISPConfigCronJob($jobId, $jobData)` - Cron-Job bearbeiten
  - `deleteISPConfigFTPUser($userId)` - FTP-User löschen
  - `deleteISPConfigCronJob($jobId)` - Cron-Job löschen

#### ISPConfig-API-Erweiterungen

- **ISPConfigGet-Klasse erweitert**: 37 neue GET-Methoden für DNS, Mail und Sites
- **ISPConfigPost-Klasse erweitert**: 37 neue POST/PUT/DELETE-Methoden für DNS, Mail und Sites
- **Vollständige DNS-Record-Unterstützung**: A, AAAA, CNAME, MX, TXT, NS, PTR, SRV, HINFO, NAPTR, RP, DS, Alias
- **Erweiterte Mail-Funktionalität**: Domains, Aliases, Forwards, Catchalls, Blacklists, Whitelists, Spamfilter
- **Sites-Management**: FTP-Users, Shell-Users, Cron-Jobs, Database-Users, Web-Subdomains, Aliasdomains

#### Dokumentation und Beispiele

- **ISPConfig_Funktionen_Übersicht.md**: Vollständige Dokumentation aller neuen Funktionen
- **Beispiel-Verwendung**: Detaillierte Code-Beispiele für alle Funktionskategorien
- **API-Referenz**: Strukturierte Übersicht mit GET/POST-Funktionen

#### Technische Verbesserungen

- **Konsistente API-Struktur**: Alle Funktionen folgen dem gleichen Muster
- **Erweiterte Fehlerbehandlung**: Strukturierte Antworten mit Erfolg/Fehler-Status
- **API-Validierung**: Automatische Prüfung ob ISPConfig aktiviert ist
- **Sichere Aufrufe**: Verwendung der `safeAPICall`-Methode für alle neuen Funktionen
- **Filter-Unterstützung**: Alle GET-Funktionen unterstützen optionale Filter-Parameter

### Behoben

#### ServiceManager-Integration

- **safeAPICall-Parameter korrigiert**: Alle neuen Funktionen verwenden korrekte Parameter-Reihenfolge
- **API-Name-Validierung**: Konsistente Verwendung von 'ispconfig' als API-Name
- **Linter-Fehler behoben**: Alle Type-Hint-Warnungen für safeAPICall-Aufrufe behoben

### Technische Details

- **Framework-Erweiterung**: 37 neue Methoden in der ServiceManager-Klasse
- **ISPConfig-API-Abdeckung**: Vollständige Abdeckung der ISPConfig 3.x Remote-API
- **Rückwärtskompatibilität**: Alle bestehenden Funktionen bleiben unverändert
- **Code-Qualität**: Keine neuen Linter-Fehler, konsistente Code-Struktur

## [3.2.6]

### Behoben

#### Windows-spezifische Fehler

- **"Undefined array key 'node'" Fehler behoben**: Kritischer Fehler in `framework.php` Zeilen 557 und 577 behoben
- **getNodes() Methode korrigiert**: Gibt jetzt nur das `data` Array zurück statt der gesamten API-Antwort
- **Array-Key-Prüfung hinzugefügt**: `isset($nodeData['node'])` Prüfung verhindert "Undefined array key" Warnungen
- **Konsistente Datenstruktur**: Einheitliche Behandlung von Node-Daten zwischen `getVMs()` und `getLXCs()` Methoden
- **Disk-Space-Funktionen Windows-kompatibel**: `disk_free_space()` und `disk_total_space()` Fehler in `AdminCore.php` behoben
- **Windows-Pfade hinzugefügt**: XAMPP, WAMP, Laragon und Benutzer-Pfade für Windows-Umgebungen
- **Robuste Pfad-Prüfung**: `is_dir()` und `is_readable()` Prüfungen vor Disk-Space-Abfragen
- **Array to String Conversion behoben**: "Array to string conversion" Fehler in `DatabaseManager.php` Zeile 170 behoben
- **Robuste Parameter-Verarbeitung**: Arrays werden automatisch zu JSON-Strings konvertiert in execute-Methoden

#### Technische Verbesserungen

- **Robuste Fehlerbehandlung**: Verbesserte Behandlung von API-Fehlern in der Proxmox-Integration
- **Windows-Kompatibilität**: Spezifische Behebung für Windows-Umgebungen (XAMPP, etc.)
- **Code-Stabilität**: Verhindert PHP-Warnungen bei fehlenden Array-Keys

### Geändert

- **getNodes() Rückgabewert**: Gibt jetzt `$response['data']` statt `$response` zurück
- **Node-Datenverarbeitung**: `isset()` Prüfung für 'node' Key in allen Node-Iterationen
- **Fehlerbehandlung**: Leere Arrays statt Fehler-Objekte bei API-Problemen

### Technische Details

- **Betroffene Methoden**: `getNodes()`, `getVMs()`, `getLXCs()`, `getDiskUsage()`, `execute()`
- **Betroffene Dateien**: `framework.php` (Zeilen 528-545, 552, 572), `src/core/AdminCore.php` (Zeilen 844-890), `src/core/DatabaseManager.php` (alle execute-Methoden)
- **Windows-Pfade**: C: XAMPP, WAMP, Laragon, Benutzer-Desktop und -Dokumente
- **Fehlerbehandlung**: @ Operator für disk-Space-Funktionen, Pfad-Existenz-Prüfung, Array-zu-JSON-Konvertierung
- **Datenbanktreiber**: MySQL, PostgreSQL, SQLite - alle mit robuster Parameter-Verarbeitung
- **Kompatibilität**: Rückwärtskompatibel, keine Breaking Changes

## [3.2.5] - 2024-12-19

### Proxmox-Modul - Erweiterte VM/Container-Verwaltung

#### Hinzugefügt

- **LXC-Container-Unterstützung**: Vollständige Unterstützung für LXC-Container neben QEMU VMs
- **Node-Management**: Detaillierte Node-Übersicht mit Status-Informationen und VM/Container-Zählung
- **Storage-Details**: Umfassende Storage-Informationen mit Inhalt und Verfügbarkeit
- **Bestätigungs-Modals**: Sichere Bestätigung für kritische Aktionen (Start/Stop/Delete)
- **Erweiterte VM-Aktionen**: Reset, Resume und intelligente Button-Zustände
- **RAM-Formatierung**: Anzeige von RAM-Größen in GB mit Dezimalstellen
- **Uptime-Berechnung**: Automatische Berechnung und Anzeige der Laufzeit
- **Framework-Erweiterungen**: ServiceManager-Unterstützung für QEMU und LXC

#### Geändert

- **Tab-basierte Navigation**: Ersetzt Modal-Overlays durch intuitive Tab-Navigation
- **VM/Container-Liste**: Verbesserte Darstellung mit Typ-Unterscheidung
- **Button-Logik**: Intelligente Aktivierung/Deaktivierung basierend auf Status und Typ
- **API-Integration**: Optimierte Nutzung der Proxmox VE REST API
- **Fehlerbehandlung**: Verbesserte Fehlermeldungen und Benutzer-Feedback

#### Technische Verbesserungen

- **Framework-Integration**: Erweiterte ServiceManager-Klasse für LXC-Unterstützung
- **API-Endpunkte**: Vollständige Abdeckung aller Proxmox-API-Funktionen
- **Code-Struktur**: Modularisierte JavaScript-Architektur
- **Performance**: Optimierte Datenladung und Caching

#### Bekannte Einschränkungen

- **VM/Container-Erstellung**: Noch nicht implementiert (geplant für v1.2.0)
- **VM/Container-Bearbeitung**: Konfigurationsänderungen noch nicht verfügbar
- **Bulk-Operationen**: Mehrere VMs/Container gleichzeitig verwalten noch nicht möglich

## [3.2.4]

### Proxmox-Modul - Vollständige Überarbeitung

#### Hinzugefügt

- **Server-Management-Hauptseite**: Übersichtliche Liste aller Proxmox-Server mit Status-Anzeige
- **Server-Management-Modal**: Detaillierte Server-Verwaltung mit Start/Stop/Restart/Edit/Delete-Funktionen
- **Server-Bearbeitungs-Interface**: Umfassende Konfigurationsmöglichkeiten für Server-Einstellungen
- **Lösch-Bestätigung mit Status-Prüfung**: Server müssen gestoppt sein, bevor sie gelöscht werden können
- **VM-Erstellen-Modal**: Benutzerfreundliche Oberfläche zum Erstellen neuer virtueller Maschinen
- **Echtzeit-Status-Updates**: Automatische Aktualisierung der Server-Liste nach Aktionen
- **Responsive Design**: Optimiert für verschiedene Bildschirmgrößen

#### Geändert

- **Proxmox-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **Proxmox-Modul Template**: Komplett überarbeitete Benutzeroberfläche mit modernem Design
- **Proxmox-Modul JavaScript**: Vereinfachte Übersetzungslogik und verbesserte Funktionalität
- **Modul-System**: Konsistente Verwendung der globalen `t()`-Funktion in allen Modulen

#### Technische Details

- **Entfernte Funktionen**: Manuelle Übersetzungs-Arrays und get_translations-Ajax-Aktion
- **Vereinfachte Templates**: Keine manuellen Übersetzungs-Arrays mehr erforderlich
- **Automatische Modul-Erkennung**: Proxmox-Modul nutzt jetzt die automatische Modul-Erkennung der globalen `t()`-Funktion
- **Konsistente Übersetzungen**: Alle Template-Strings verwenden jetzt die globale `t()`-Funktion
- **Neue Ajax-Aktionen**: get_vms, start_vm, stop_vm, restart_vm, delete_vm, update_vm

#### Verbesserungen

- **Wartbarkeit**: Einfachere Wartung durch zentrale Übersetzungslogik
- **Performance**: Reduzierte Server-Last durch Entfernung redundanter Übersetzungsabfragen
- **Konsistenz**: Einheitliche Übersetzungsbehandlung in allen Modulen
- **Benutzerfreundlichkeit**: Intuitive Bedienung mit klaren visuellen Hinweisen
- **Sicherheit**: Status-Prüfung vor kritischen Aktionen wie dem Löschen von Servern

## [3.2.3]

### File-Editor Modul - Verbesserungen

#### Behoben

- **Code-Ausführung verhindert**: PHP/HTML/JavaScript-Code wird nicht mehr im Hintergrund ausgeführt beim Öffnen von Dateien
- **Sichere Content-Übertragung**: Dateiinhalt wird nur als reiner Text angezeigt, keine Interpretation oder Ausführung
- **ACE Editor Fehler behoben**: `ace.edit can't find div #file-editor-ace` Fehler behoben
- **Robuste Fallback-Lösung**: Automatischer Wechsel zur Textarea bei ACE Editor Problemen

#### Geändert

- **Backup-Formatierung**: Backup-Dateien verwenden jetzt das Format `<dateiname>.<dateiendung>.bnk` anstatt Zeitstempel
- **Automatisches Überschreiben**: Backup-Dateien werden ohne Aufforderung überschrieben
- **Verbesserte Sicherheit**: Getrennte Datenebenen für HTML und JavaScript

#### Technische Verbesserungen

- **Sichere JavaScript-Initialisierung**: Inhalt wird aus Textarea geladen, nicht direkt eingebettet
- **Debug-Logs**: Erweiterte Logging-Funktionen für bessere Fehlerdiagnose
- **Element-Prüfung**: Robuste Prüfung auf DOM-Element-Existenz vor ACE Editor Initialisierung

### Sicherheit

- **Keine Code-Ausführung**: Alle Dateitypen werden nur als reiner Text behandelt
- **HTML-Escaping**: Alle Inhalte werden sicher escaped
- **Sichere Übertragung**: Keine direkte Einbettung von potentiell gefährlichem Code in JavaScript

## [3.2.2]

### Hinzugefügt

- Template erstellen:

1. Navigieren Sie zu **E-Mail-Templates** im Backend
2. Klicken Sie auf **"Neues Template"**
3. Geben Sie einen Template-Namen und E-Mail-Betreff ein
4. Wählen Sie zwischen **HTML** oder **Raw Text**
5. Geben Sie den Template-Inhalt ein
6. Verwenden Sie den **Style-Editor** für visuelle Anpassungen
7. Speichern Sie das Template

- Verfügbare Variablen:
Folgende Variablen können in Templates verwendet werden:
- `{firstName}` - Vorname des Empfängers
- `{lastName}` - Nachname des Empfängers
- `{email}` - E-Mail-Adresse des Empfängers
- `{username}` - Benutzername
- `{password}` - Passwort
- `{loginUrl}` - Login-URL
- `{verificationLink}` - Verifikations-Link
- `{site_name}` - Website-Name
- `{systemCredentials}` - System-Anmeldedaten (HTML)
- `{support_email}` - Support-E-Mail
- `{system_email}` - System-E-Mail

Standard-Templates:
Das System erstellt automatisch folgende Standard-Templates:

1. **Kunden-Willkommens-E-Mail** - Für sofort aktivierte Kunden
2. **Kunden-Verifikations-E-Mail** - Für E-Mail-Verifikation
3. **Backend-Benutzer-Willkommens-E-Mail** - Für Backend-Benutzer
4. **System-Anmeldedaten-E-Mail** - Mit System-Anmeldedaten

### Template-Variablen erweitern

Um neue Variablen zu verwenden:

1. Fügen Sie sie in das `variables`-Feld des Templates ein
2. Übergeben Sie sie beim Aufruf der Template-Funktion
3. Verwenden Sie sie im Template-Inhalt mit `{variableName}`

### Sicherheit

- Alle Template-Inhalte werden vor der Ausgabe escaped
- SQL-Injection-Schutz durch Prepared Statements
- XSS-Schutz durch HTML-Escaping
- CSRF-Schutz durch Session-Validierung

### Technische Details

- Datenbank-Schema

```sql
CREATE TABLE `email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `template_name` varchar(255) NOT NULL,
  `subject` text NOT NULL,
  `html_content` longtext,
  `raw_content` longtext,
  `variables` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
);
```

## [3.2.1]

### Geändert

- Sprachdatein aktuallsiert und fehlerhafte `t()` abfragen aktuallisiert

### Hinzugefügt

- Debugabfrage für `t()` erstellt.
-- Nutzung über `print_r(t('debug', null, null, true));` für fehlende Sprachübersetzungen

## [3.2.0]

### Hinzugefügt

- **Erweiterte Benutzer-Dialogfelder**: Vollständige Anzeige aller Benutzerinformationen aus der Users-Tabelle
- **Erweiterte Kunden-Dialogfelder**: Vollständige Anzeige aller Kundeninformationen aus der Customers-Tabelle
- **Kundenbearbeitungs-Modal**: Neues Modal für die Bearbeitung von Kundendaten mit allen relevanten Feldern
- **System-Verknüpfungen**: Dynamische Anzeige von OGP, Proxmox und ISPConfig-Verbindungen in Benutzerdetails
- **AJAX-Integration**: Vollständige AJAX-Unterstützung für alle Dialogfelder mit Fehlerbehandlung

### Geändert

- **Benutzer-Bearbeitungs-Modal**: Erweitert um Sicherheitsinformationen, Zeitstempel und System-Verknüpfungen
- **Benutzer-Details-Modal**: Strukturierte Darstellung mit Bereichen für Grunddaten, Sicherheit und Zeitstempel
- **Kunden-Details-Modal**: Vollständige Integration aller Customer-Tabellenfelder
- **JavaScript-Funktionen**: Erweiterte AJAX-Funktionen mit Debug-Logging und verbesserter Fehlerbehandlung
- **AJAX-Routing**: Optimierte Request-Weiterleitung für bessere Performance

### Technische Details

- **Modal-Größen**: Alle Modals auf `modal-xl` erweitert für bessere Übersicht
- **Responsive Design**: Optimierte Darstellung für verschiedene Bildschirmgrößen
- **Zeitstempel-Formatierung**: Deutsche Lokalisierung für alle Datumsfelder
- **Status-Badges**: Farbkodierte Status-Anzeige für bessere Benutzerfreundlichkeit
- **Formular-Validierung**: Backend-Validierung für alle Eingaben mit detaillierten Fehlermeldungen

### Verbesserungen

- **Benutzerfreundlichkeit**: Vollständige Informationen in allen Dialogfeldern
- **Datenintegrität**: Vollständige Integration aller MySQL-Tabellenfelder
- **Debugging**: Console-Logging für bessere Fehlerdiagnose
- **Performance**: Optimierte AJAX-Requests und Datenbankabfragen
- **Wartbarkeit**: Strukturierte Code-Organisation und Dokumentation

## [3.1.9]

### Geändert

- **Support-Tickets-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **Support-Tickets-Modul Template**: Entfernung der manuellen Übersetzungs-Arrays und Vereinfachung der Template-Logik
- **Support-Tickets-Modul JavaScript**: Keine Änderungen erforderlich - bereits optimiert mit direkten deutschen Texten
- **Modul-System**: Konsistente Verwendung der globalen `t()`-Funktion in allen Modulen

### Technische Details

- **Entfernte Funktionen**: Manuelle `$translations`-Arrays aus `getContent()`-Methode
- **Vereinfachte Templates**: Keine manuellen Übersetzungs-Arrays mehr erforderlich
- **Automatische Modul-Erkennung**: Support-Tickets-Modul nutzt jetzt die automatische Modul-Erkennung der globalen `t()`-Funktion
- **Konsistente Übersetzungen**: Alle Template-Strings verwenden jetzt die globale `t()`-Funktion

### Verbesserungen

- **Wartbarkeit**: Einfachere Wartung durch zentrale Übersetzungslogik
- **Performance**: Reduzierte Server-Last durch Entfernung redundanter Übersetzungsabfragen
- **Konsistenz**: Einheitliche Übersetzungsbehandlung in allen Modulen

## [3.1.8]

### Geändert

- **DNS-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **DNS-Modul Template**: Entfernung der manuellen Übersetzungs-Arrays und Vereinfachung der Template-Logik
- **DNS-Modul JavaScript**: Keine Änderungen erforderlich - bereits optimiert mit direkten deutschen Texten
- **Modul-System**: Konsistente Verwendung der globalen `t()`-Funktion in allen Modulen

### Technische Details

- **Entfernte Funktionen**: Manuelle `$translations`-Arrays aus `getContent()`, `getContentResponse()` und `selectDomain()`-Methoden
- **Vereinfachte Templates**: Keine manuellen Übersetzungs-Arrays mehr erforderlich
- **Automatische Modul-Erkennung**: DNS-Modul nutzt jetzt die automatische Modul-Erkennung der globalen `t()`-Funktion
- **Konsistente Übersetzungen**: Alle Template-Strings verwenden jetzt die globale `t()`-Funktion

### Verbesserungen

- **Wartbarkeit**: Einfachere Wartung durch zentrale Übersetzungslogik
- **Performance**: Reduzierte Server-Last durch Entfernung redundanter Übersetzungsabfragen
- **Konsistenz**: Einheitliche Übersetzungsbehandlung in allen Modulen

## [3.1.7]

### Geändert

- **Database-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **Database-Modul Template**: Entfernung der manuellen Übersetzungs-Arrays und JavaScript-Übersetzungslogik
- **Database-Modul JavaScript**: Vereinfachte Initialisierung ohne Server-seitige Übersetzungsabfrage
- **Modul-System**: Konsistente Verwendung der globalen `t()`-Funktion in allen Modulen

### Technische Details

- **Entfernte Funktionen**: `getTranslations()`-Methode und `get_translations`-Ajax-Aktion
- **Vereinfachte Templates**: Keine manuellen `$translations`-Arrays mehr erforderlich
- **Automatische Modul-Erkennung**: Database-Modul nutzt jetzt die automatische Modul-Erkennung der globalen `t()`-Funktion
- **JavaScript-Optimierung**: Reduzierte Komplexität der Client-seitigen Übersetzungslogik
- **Hardcodierte Texte**: JavaScript-Funktionen verwenden jetzt direkte deutsche Texte statt Übersetzungsabfragen

## [3.1.6]

### Geändert

- **Custom-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **Custom-Modul Template**: Entfernung der manuellen Übersetzungs-Arrays und JavaScript-Übersetzungslogik
- **Custom-Modul JavaScript**: Vereinfachte Initialisierung ohne Server-seitige Übersetzungsabfrage
- **Modul-System**: Konsistente Verwendung der globalen `t()`-Funktion in allen Modulen

### Technische Details

- **Entfernte Funktionen**: `getTranslations()`-Methode und `get_translations`-Ajax-Aktion
- **Vereinfachte Templates**: Keine manuellen `$translations`-Arrays mehr erforderlich
- **Automatische Modul-Erkennung**: Custom-Modul nutzt jetzt die automatische Modul-Erkennung der globalen `t()`-Funktion
- **JavaScript-Optimierung**: Reduzierte Komplexität der Client-seitigen Übersetzungslogik

## [3.1.5]

### Hinzugefügt

- **API-Verbindungstest-Funktion**: Neue `testAllAPIConnections()` Methode in der `ServiceManager`-Klasse
  - Testet alle verfügbaren APIs (Proxmox, OVH, ISPConfig, OGP, Database)
  - Unterstützt sowohl Einzeltests als auch Gesamttests aller APIs
  - Gibt detaillierte Statusinformationen und Fehlermeldungen zurück
  - Beispiel-Verwendung: `$serviceManager->testAllAPIConnections("ovh")` für einzelne API oder `$serviceManager->testAllAPIConnections()` für alle APIs
- **Gameserver-Tab im Admin-Panel**: Neuer Tab in der Ressourcen-Verwaltung
  - Übersichtliche Statistik-Karten für Gameserver-Metriken
  - Anzeige von Gesamt-Servern, Online-Servern, Spielern und aktiven Servern
  - Vorbereitet für JavaScript-Integration mit `loadGameserverData()` und `createGameserver()`
  - Responsive Design mit Bootstrap-Karten und Icons

### Geändert

- **Admin-Modul Template**: `ServiceManager`-Instanz wird jetzt korrekt an Templates weitergegeben
- **Header-Template**: API-Status-Anzeige zeigt jetzt "Verbunden" oder "Nicht verbunden" statt `true`/`false`
- **Framework-Integration**: Verbesserte Fehlerbehandlung bei fehlenden ServiceManager-Instanzen
- **Admin-Modul Übersetzungen**: Vollständige Umstellung auf die neue globale `t()`-Funktion
- **Template-System**: Entfernung aller hardcodierten Übersetzungs-Arrays aus Templates

### Behoben

- **Doppelte Methodendeklaration**: Entfernung der duplizierten `createOGPServer()` Methode in der `ServiceManager`-Klasse
- **Template-Variable-Fehler**: `$serviceManager` ist jetzt in allen Admin-Templates verfügbar
- **API-Test-Integration**: Korrekte Einbindung der API-Tests in das Admin-Panel

### Technische Details

- **API-Test-Funktionen**: 
  - `testSingleAPI($apiName)` - Testet eine spezifische API
  - `testAllAPIConnections($apiName = null)` - Testet alle oder eine spezifische API
  - Unterstützte APIs: `proxmox`, `ovh`, `ispconfig`, `ogp`, `database`
- **Template-Struktur**: Fallback-Logik für ServiceManager-Instanzen in Templates
- **Übersetzungen**: Neue deutsche Übersetzungen für Gameserver-Funktionen

## [3.1.4]

### Geändert

- Linter Warnung in `src/inc/users.php` entfernt

### Technischer Test

- Versionprüfung mithilfe von GitHub und testSystem ausgeführt

## [3.1.3]

### Hinzugefügt

- Manual Updater (BETA): Neue Sektion zur Anzeige des letzten GitHub-Commits inkl. geänderter Dateien und selektivem Anwenden einzelner Dateien

### Geändert

- Manual Updater (BETA): Branch für Commit-Ansicht und selektives Update fest auf `main` gesetzt
- Versions-Update-Logik: Setzt Version über den `// --- SYSTEM_CONFIG START/END ---` Block in `src/sys.conf.php` (konsistent mit `src/inc/system.php`)

### Behoben

- Pfadkorrektur beim Schreiben der Version aus dem Manual Updater

## [3.1.2]

### Hinzugefügt

- Manual Updater mit folgenden Funktionen:
  - Automatische Versionsprüfung über GitHub API (Latest und Tag-basierte Releases)
  - Versionsvergleich mit `CHANGELOG.md` und Nightly-Erkennung (Stable vs. Nightly)
  - Update-Typen: Framework Only und Vollständiges Update (Asset-Auswahl je nach Typ)
  - Optionales Backup vor Installation (Dateien und – optional – Datenbank)
  - Mehrsprachigkeit (DE/EN) via Framework-`t()` Integration
- Backup-Management im Admin-Panel:
  - Erstellung von ZIP-Backups mit Datei- und optionalem Datenbank-Inhalt
  - Auflistung vorhandener Backups inkl. Größe, Datum und Aktionen (Download/Löschen)
  - Debug-/Test-Tools: Debug-Infos, ZIP-Test, schrittweiser Backup-Test
- UI/UX für Updates:
  - Systeminfo (PHP-Version, ZIP-Status, Temp-Verzeichnis)
  - Auswahl des Update-Typs, Fortschrittsbalken und Live-Log-Ausgabe

### Geändert

- Kopfkommentar in `src/inc/manualupdater.php` aktualisiert: Projekttitel auf "Server Management Framework" und Version `3.1.2`.

### Behoben

- Intelephense-Hinweis PHP6613 in `src/inc/manualupdater.php` unterdrückt mittels `// @intelephense-ignore-file` (reine Editor-/Analyse-Anpassung, keine Laufzeitänderung).

### Technische Details

- GitHub REST API v3: `releases/latest` und `releases/tags/{tag}`
- Asset-Auswahl: `framework-standalone.zip` für Framework-Only; sonst Haupt-Release-Asset
- Sicherheitsmaßnahmen: HTTPS-Downloads, ZIP-Validierung/Extraktion, Schutz von `sys.conf.php` bei Vollupdates, automatische Bereinigung temporärer Dateien

### Systemanforderungen

- PHP-Extension: `zip` (Pflicht für ZIP-Operationen)
- Netzwerkzugriff für GitHub API (über `file_get_contents` oder `curl`)
- Schreibrechte auf Framework- und Temp-Verzeichnisse

### Dokumentation

- `src/inc/README_manualupdater.md` ergänzt: Nutzung, Features, Sicherheitshinweise und Best Practices.

## [3.1.1] - Modulupdate

### DNS-Modul - Komplette Überarbeitung

#### Benutzeroberfläche

- **Formulare an die Spitze**: DNS-Formulare werden jetzt automatisch oben auf der Seite angezeigt
- **Inline-Bearbeitung**: DNS-Records können direkt in der Tabelle bearbeitet werden
- **Dynamische Formularanzeige**: "Record Hinzufügen" Button und Zone-Management nur bei ausgewählter Domain sichtbar
- **Ladebalken**: Visueller Fortschrittsbalken beim Laden der Domains
- **Responsive Design**: Optimierte Darstellung für verschiedene Bildschirmgrößen

#### Performance & Stabilität

- **Automatisches Laden**: Domains werden beim Modulaufruf automatisch geladen
- **Verhindert Doppelklicks**: Schutz vor mehrfachen API-Aufrufen bei Add/Delete-Operationen
- **Optimierte API-Calls**: Reduzierte Anzahl von API-Aufrufen durch intelligentes Caching
- **Robuste Fehlerbehandlung**: Verbesserte Behandlung von API-Fehlern und ungültigen Daten

#### Backend-Verbesserungen

- **Zone-Export**: Generierung von DNS-Zone-Dateien im Standard-Format
- **Download-Funktionalität**: Automatischer Download der exportierten Zone-Dateien
- **Verbesserte Validierung**: Robuste Datenvalidierung für alle DNS-Record-Typen
- **Activity-Logging**: Verwendung der Framework-`__log()` Funktion für bessere Nachverfolgung
- **Typsichere Array-Zugriffe**: Behebung aller PHP-Warnungen bei Array-Zugriffen

#### Code-Organisation

- **CSS-Externalisierung**: Alle CSS-Styles in separate `style.css` Datei ausgelagert
- **Modulare JavaScript-Struktur**: Verbesserte Event-Delegation und Code-Organisation
- **Saubere Trennung**: Klare Trennung zwischen Frontend und Backend-Logik

#### Fehlerbehebungen

- **"Keine Domains verfügbar" Meldung**: Entfernt, da nicht mehr benötigt
- **Doppelte DNS-Record-Erstellung**: Verhindert durch Request-Flags
- **Lösch-Loop**: Behebung des kontinuierlichen Bestätigungsdialogs
- **Domain-Dropdown-Laden**: Robuste DOM-Erkennung und Fallback-Mechanismen
- **Download-URL-Fehler**: Korrektur der doppelten Slashes in Download-URLs

#### Neue Features

- **Zone-Import/Export**: Vollständige DNS-Zone-Verwaltung
- **Dynamische UI-Elemente**: Buttons und Sektionen werden basierend auf Kontext angezeigt
- **Verbesserte Benutzerführung**: Intuitivere Bedienung durch visuelle Rückmeldungen
- **Standard-DNS-Format**: Export im RFC-konformen DNS-Zone-Format

### Geändert

- Anpassung der ISPConfig verwaltung, vorbereitet auf Version 2.0.0
- migrationsmodul vorbereitet und testweise angepasst

## [3.1.0]

### Hinzugefügt

- **Multi-Datenbank-Support**: Separate SQL-Dateien für MySQL, PostgreSQL und SQLite
- **Optimierte Indizes**: Performance-optimierte Indizes für alle häufig verwendeten Abfragen
- **Views**: Übersichts-Views für komplexe Abfragen (user_activity_overview, vm_overview, website_overview)
- **Verbesserte Constraints**: Vollständige Foreign Key Constraints für Datenintegrität
- **Standarddaten**: Grunddaten für sofortige Nutzung nach Installation
- **Dokumentation**: Umfassende Dokumentation und Migrationsleitfaden

### Geändert

- **Tabellenstruktur**: Optimierte Spaltentypen und -größen
- **Namenskonventionen**: Einheitliche Namenskonventionen für alle Tabellen und Spalten
- **Auto-Increment**: Konsistente Auto-Increment Konfiguration
- **Timestamps**: Standardisierte created_at und updated_at Felder

### Entfernt

- **Nicht verwendete Tabellen**: Entfernung von 10 nicht im System verwendeten Tabellen:
  - `backup_jobs` - Backup-Jobs (nicht im Code verwendet)
  - `domain_extensions` - Domain-Erweiterungen (nicht verwendet)
  - `groups` - Gruppen (nicht verwendet)
  - `group_module_permissions` - Gruppen-Modul-Berechtigungen (nicht verwendet)
  - `module_configs` - Modul-Konfigurationen (nicht verwendet)
  - `module_dependencies` - Modul-Abhängigkeiten (nicht verwendet)
  - `module_permissions` - Modul-Berechtigungen (nicht verwendet)
  - `network_config` - Netzwerk-Konfiguration (nicht verwendet)
  - `server_resources` - Server-Ressourcen (nicht verwendet)
  - `active_modules` - Aktive Module (nicht verwendet)

### Behoben

- **Datenintegrität**: Vollständige Referential Integrity durch Foreign Keys
- **Performance**: Optimierte Abfragen durch bessere Indizierung
- **Wartbarkeit**: Konsistente Struktur für einfachere Wartung

### Technische Details

- MySQL/MariaDB als Hauptdatenbank
- UTF8 Zeichensatz
- InnoDB Engine
- Basis-Indizes
- Grundlegende Constraints

#### MySQL/MariaDB (`database-structure-optimized.sql`)

- UTF8MB4 Zeichensatz für vollständige Unicode-Unterstützung
- InnoDB Engine für Transaktionssicherheit
- Optimierte Indizes für alle Abfrage-Patterns
- Views für komplexe Übersichtsabfragen

#### PostgreSQL (`database-structure-postgresql.sql`)

- Native ENUM-Typen für bessere Typsicherheit
- JSONB für Konfigurationsdaten
- SERIAL für Auto-Increment Felder
- Trigger für automatische updated_at Aktualisierung
- PostgreSQL-spezifische Views

#### SQLite (`database-structure-sqlite.sql`)

- CHECK Constraints für ENUM-Simulation
- INTEGER PRIMARY KEY für Auto-Increment
- Trigger für updated_at Felder
- SQLite-optimierte Views
- WAL-Modus für bessere Performance

## [3.0.9]

### Fehlerbehebung

- Model-Klasse erweitert: Der Konstruktor akzeptiert jetzt einen optionalen $data Parameter
- Daten-Speicherung hinzugefügt: Eine $data Eigenschaft zum Speichern der übergebenen Daten
- Hilfsmethoden hinzugefügt: getData() und setData() Methoden für den Zugriff auf die Daten
- Fehlende Klasse hinzugefügt: ActivityLog Klasse hinzugefügt, die von Model erbt

### Geändert

- bind_param("ss", $admin_user, $admin_email) → execute([$admin_user, $admin_email])
- get_result() → fetchAll()
- num_rows → count($result)
- close() entfernt (nicht nötig bei PDO)
- $conn->ping() durch !$conn->connect_error ersetzt
- Null-Check für den Rückgabewert von getDashboardStats()
- getConnection() Aufrufe ersetzt

###Technische Verbesserung

- Sicherstellung, dass immer ein gültiger Wert an $this->success() übergeben wird
- MongoDBClientDummy für \MongoDB\Client
- MongoDBUTCDateTimeDummy für \MongoDB\BSON\UTCDateTime
- MongoDBDatabaseDummy für \MongoDB\Database
- MongoDBCollectionDummy für \MongoDB\Collection
- MongoDBInsertOneResultDummy für \MongoDB\InsertOneResult
- MongoDBDeleteResultDummy für \MongoDB\DeleteResult
- MongoDBCursorDummy für \MongoDB\Driver\Cursor

### Bekannte Probleme

- PHP1408 Fehler in src/core/AdminCore.php

### Hinzugefügt

- Eine neue private Methode getSafeDbConnection() wurde erstellt
- createOGPUser($userData) - Erweiterte OGP Benutzererstellung
- createProxmoxUser($userData) - Erweiterte Proxmox Benutzererstellung

## [3.0.8]

### Fehlerbehebung

- Linter-Fehler P1006: Alle "Expected type 'object'. Found 'null'" Fehler wurden behoben
- Robustheit: Zusätzliche Sicherheit durch explizite Null-Checks
- Konsistenz: Alle Proxmox-Methoden haben jetzt einheitliche Fehlerbehandlung
- Typsicherheit: Der Linter kann jetzt sicher sein, dass die Objekte nicht null sind
- Undefined property: VM::$state - Der Hauptfehler wurde durch robuste Eigenschaftsabfrage behoben
- Verbesserte Fehlerbehandlung - Alle Eigenschaftszugriffe sind jetzt sicher
- Konsistente Codestruktur - Einheitliche Behandlung von Objekten und Arrays

## [3.0.7]

### Fehlerbehebung

- Fehler im Regestationsporzess der Systemanmeldungen
- Fehler in der Verwendung von createISPConfigUser()

### Benutzerregestration

- Benutzer werden nun automatisch per E-Mail benachrichtigt
- Verifizierungsprozess erzeugt benutzer inkl. Random Passwörter in den Systemen
- Login in die Systeme einzelnd möglich

### Sicherheit

- Verifizierung ist nur 24h Gültig
- Bei Aktivierung des Benutzers aus dem BackEnd, werden keine weiteren System-Benutzer angelegt

## [3.0.6]

### Fehlerbehbung

- Der DatabaseManager hatte zwei kritische Fehler, die zu Fatal Errors führten:
- Pfadfehler (src/inc/settings.php)
- Query-Methode Fehler (src/core/DatabaseManager.php)

### Auswirkungen der Korrektur

1. **Pfadfehler behoben:** DatabaseManager.php wird korrekt geladen
2. **Query-Methode funktioniert:** `fetchAll()` kann auf Statement-Objekt aufgerufen werden
3. **Datenbankabfragen funktionieren:** Alle SELECT-Statements in settings.php laufen korrekt
4. **Keine Fatal Errors mehr:** Script läuft ohne kritische Fehler

### Sicherheitshinweise

- Alle Änderungen sind rückwärtskompatibel
- Keine Änderungen an der API-Schnittstelle
- Bestehender Code funktioniert unverändert weiter
- Keine Breaking Changes

## [3.0.5] Major Release

### Neue Features

#### Datenbank-Abstraktionsschicht (DAL)

- **Neue Datenbankunterstützung**: Vollständige Unterstützung für MySQL/MariaDB, PostgreSQL, SQLite und MongoDB
- **Konfigurierbare Datenbankauswahl**: Neue Konstante `DB_TYPE` in `config/config.inc.php` für einfache Datenbankumschaltung
- **Neue Datei**: `src/core/DatabaseManager.php` - Zentrale Datenbankverwaltung mit abstrakten Treibern
- **Neue Datei**: `src/core/ActivityLogger.php` - Zentrales Aktivitäts-Logging-System
- **Neue Datei**: `DATABASE_MIGRATION.md` - Umfassende Dokumentation der Datenbankmigration

#### Admin-Benutzerverwaltung

- **Unified User Management**: Anzeige und Verwaltung von Admin-Benutzern und Frontpanel-Kunden in einer Oberfläche
- **Erweiterte Benutzerfilter**: Neue Filter für Benutzertyp, Status und Rolle
- **Kundenverwaltung**: Vollständige CRUD-Operationen für Frontpanel-Kunden aus dem Admin-Bereich

#### Dashboard-Erweiterungen

- **Domain-Status-Anzeige**: Neue Anzeige der Domain-Registrierungsstatus im Format `approved/rejected?pending`
- **Farbkodierte Status**: Grün für approved, Rot für rejected, Gelb für pending
- **Aktivitäts-Logging**: Umfassendes Logging aller Benutzeraktionen (Login, Support-Tickets, Domain-Registrierungen, etc.)
- **"Alle löschen" Button**: Möglichkeit, alle Benutzeraktivitäten zu löschen mit Protokollierung der Aktion

### Verbesserungen

#### Framework-Architektur

- **Datenbankabstraktion**: Alle Datenbankaufrufe über neue `DatabaseManager` Klasse
- **Kompatibilitätsschicht**: Bestehende `Database` Klasse als Wrapper für neue Architektur
- **Modulare Struktur**: Bessere Trennung von Datenbanktreibern und Geschäftslogik
- **Singleton-Pattern**: Optimierte Ressourcenverwaltung für Datenbankverbindungen

#### Support-System

- **Verbesserte Ticket-Anzeige**: Korrekte Darstellung von Admin-Antworten
- **Aktivitätsprotokollierung**: Automatisches Logging von Ticket-Erstellung und -Antworten
- **Status-Management**: Korrekte Behandlung des `is_internal` Flags für Admin-Antworten

#### Benutzerverwaltung

- **Erweiterte Admin-Funktionen**: Neue Methoden in `AdminCore` für Kundenverwaltung
- **AJAX-Integration**: Neue Endpunkte für Kunden-CRUD-Operationen
- **Unified Interface**: Einheitliche Benutzeroberfläche für alle Benutzertypen

### Bugfixes

#### Datenbankverbindungen

- **lastInsertId() Fehler**: Korrektur des `Call to a member function lastInsertId() on null` Fehlers
- **Verbindungsverwaltung**: Behebung von Problemen mit der Datenbankverbindung in `framework.php`
- **Pfad-Probleme**: Korrektur der `require_once` Pfade für `DatabaseManager.php`

#### Support-System

- **SQL-Syntax-Fehler**: Behebung des `#1064` SQL-Syntax-Fehlers in `public/support.php`
- **Parameter-Fehler**: Korrektur des `SQLSTATE[HY093]: Invalid parameter number` Fehlers
- **Admin-Antworten**: Behebung der fehlenden Anzeige von Administrator-Antworten
- **is_internal Flag**: Korrektur der Logik für das `is_internal` Flag bei Admin-Antworten

#### Passwort-Management

- **Spaltenname-Fehler**: Korrektur von `password` zu `password_hash` in `public/change-password.php`
- **Aktivitätsprotokollierung**: Integration des `ActivityLogger` für Passwortänderungen

#### Admin-Panel

- **AJAX-Aktionen**: Behebung der fehlenden `get_all_users` Aktion in `AdminHandler`
- **Benutzer-Management-Methoden**: Implementierung der fehlenden CRUD-Methoden für Kunden

### Neue Dateien

- `src/core/DatabaseManager.php` - Zentrale Datenbankverwaltung
- `src/core/ActivityLogger.php` - Aktivitäts-Logging-System
- `DATABASE_MIGRATION.md` - Migrationsdokumentation
- `public/clear-activities.php` - Aktivitäten-Löschung-Endpunkt

### Geänderte Dateien

#### Konfiguration

- `config/config.inc.php` - Neue `DB_TYPE` Konstante und Datenbankkonfigurationen

#### Core-System

- `framework.php` - Integration des neuen `DatabaseManager`
- `src/core/DatabaseOnlyFramework.php` - Aktualisierung für neue Architektur
- `src/core/AdminCore.php` - Neue Methoden für Kundenverwaltung
- `src/core/AdminHandler.php` - Neue AJAX-Aktionen für Benutzer-Management

#### Admin-Bereich

- `src/inc/users.php` - Unified User Management Interface
- `src/inc/profile.php` - Integration des `ActivityLogger`
- `src/inc/settings.php` - Aktualisierung für neue Datenbankarchitektur
- `src/module/admin/Module.php` - Neue AJAX-Handler für Kundenverwaltung

#### Frontend

- `public/dashboard.php` - Domain-Status-Anzeige und Aktivitäts-Logging
- `public/support.php` - Verbesserte Ticket-Anzeige und Aktivitätsprotokollierung
- `public/login.php` - Integration des `ActivityLogger`
- `public/domain-registration.php` - Aktivitätsprotokollierung
- `public/change-password.php` - Korrektur der Spaltennamen und Aktivitätsprotokollierung

#### Support-Module

- `src/module/support-tickets/Module.php` - Korrektur der `is_internal` Logik
- `src/module/support-tickets/templates/main.php` - Entfernung des `is_internal` Checkboxes

#### Styling

- `public/assets/frontpanel.css` - Neue CSS-Klassen für Domain-Status-Anzeige

### Technische Details

#### Datenbanktreiber

- **MySQL/MariaDB Driver**: Vollständige PDO-Integration
- **PostgreSQL Driver**: Native PostgreSQL-Unterstützung
- **SQLite Driver**: Lokale SQLite-Datenbanken
- **MongoDB Driver**: NoSQL-Datenbankunterstützung

#### Architektur-Änderungen

- **Abstrakte Basisklasse**: `DatabaseDriver` als Grundlage für alle Treiber
- **Singleton-Pattern**: `DatabaseManager` und `ActivityLogger` als Singletons
- **Kompatibilitätsschicht**: Bestehende Code funktioniert ohne Änderungen
- **Transaktionsmanagement**: Verbesserte Transaktionsbehandlung

### Breaking Changes

⚠️ **Wichtig**: Diese Version enthält keine Breaking Changes. Alle bestehenden Funktionen bleiben kompatibel.

### Bekannte Probleme

- **MongoDB Linter-Warnungen**: PHPDoc-Warnungen bei fehlender MongoDB PHP-Extension (nicht kritisch)
- **Session-Handling**: Verbesserte Session-Verwaltung für bessere Sicherheit

### Performance-Verbesserungen

- **Verbindungspooling**: Optimierte Datenbankverbindungsverwaltung
- **Query-Optimierung**: Verbesserte SQL-Abfragen mit korrekten JOINs
- **Caching**: Neue Caching-Mechanismen für häufig abgerufene Daten

### Sicherheitsverbesserungen

- **Aktivitätsprotokollierung**: Vollständige Protokollierung aller Benutzeraktionen
- **Session-Management**: Verbesserte Session-Sicherheit
- **SQL-Injection-Schutz**: Konsistente Verwendung von Prepared Statements

## [3.0.4]

### Entfernt

- **Übermäßiges Loggin** - auskommentiert der funtkon `logRequest` in den Generischen Funktionen

### Hinzugefügt

- **Manuelles Loggin** - Neue Methode zum erstellen von Logs hinzugefügt __log($action, $details, $status = 'info')
- Für Manuelles Loggin muss die Tabele im SQL angepasst werden 
ALTER TABLE `activity_log` 
MODIFY COLUMN `status` enum('success','error','pending','info') NOT NULL;
- Testfunktion für allgemeinen test Hinzugefügt `__test()`

### Behoben

- ISPConfigAPI Fehler `IspconfigAPI Error: SoapFault::SoapFault() expects at least 2 parameters, 1 given` behoben

## [3.0.3]

### Geändert

- Fehler behoben beim Aufruf der funktion `IspconfigAPI` durch das _get, _update, _add, _delete als Suffix angefügt wurde_

## [3.0.2]

### Hinzugefügt

- **Domain-Registrierungssystem** - Vollständiges System für Benutzer zur Registrierung von Webdomains
- **Domain-Verfügbarkeitsprüfung** - Integration der OVH API für echte Domain-Verfügbarkeitsprüfungen
- **Domain-Einstellungsverwaltung** - Admin-Bereich zur Verwaltung verfügbarer Domain-Endungen (TLDs)
- **Domain-Registrierungsverwaltung** - Admin-Bereich zur Überwachung und Genehmigung von Domain-Registrierungsanfragen
- **Multi-TLD-Unterstützung** - Automatische Prüfung aller aktivierten Domain-Endungen
- **Alternative Domain-Vorschläge** - Intelligente Vorschläge für verfügbare Alternativen
- **Rate-Limiting-System** - IP-basierte Begrenzung für Domain-Verfügbarkeitsprüfungen
- **Erweiterte Navigation** - Kollapsierbare Untermenüs mit Hauptkategorien (Modules, Domains, Optionen)
- Dynamische Plugin-Untermenüs - Automatische Generierung von Plugin-Untermenüs aus `inc/module.php`
- Visuelle Menü-Hervorhebung - CSS-Styling für Hauptkategorien in der Navigation

### Geändert

- AdminHandler erweitert - Neue Actions für Domain-Extension-Management (`add_extension`, `update_extension`, `delete_extension`, `toggle_extension_status`)
- Frontend-UI refactored - Domain-Registrierung verwendet separate Eingabefelder für Domain-Name und TLD
- AJAX-Endpoints vereinheitlicht - Alle Domain-Einstellungs-Actions verwenden `index.php` mit `core=admin`
- Logging-System verbessert - `logActivity()` durch `error_log()` ersetzt für bessere Kompatibilität
- Navigation-Struktur überarbeitet - Menü-Items in logische Kategorien gruppiert mit Untermenüs
- Domain-Verfügbarkeitsprüfung optimiert - OVH API als primäre Prüfmethode, DNS als Fallback

### Behoben

- "Unknown action" Fehler - Alle Domain-Extension-Management-Actions funktionieren korrekt
- Logging-Fehler - `logActivity()` Funktion existierte nicht, durch `error_log()` ersetzt
- PHP Fatal Error - `Call to a member function OvhAPI() on null` behoben
- Database-Instanziierung - `new Database()` durch `Database::getInstance()` ersetzt (Singleton-Pattern)
- PHP Warnings - `dns_get_record()` und Header-Fehler durch Output-Buffering behoben
- **JSON-Parsing-Fehler** - Redundante `JSON.parse()` Aufrufe entfernt

### Technische Verbesserungen

- **Datenbank-Schema** - Neue Tabellen `domain_registrations` und `domain_extensions` hinzugefügt
- **Sprachsystem-Integration** - Neue Übersetzungen in bestehende XML-basierte Sprachdateien integriert
- Bootstrap-Integration - Kollapsierbare Navigation mit Bootstrap 5 Collapse-Komponente
- Responsive Design - Mobile-optimierte Untermenüs mit Touch-freundlichen Interaktionen

### Sicherheit

- **Input-Validierung** - Domain-Namen dürfen keine Punkte enthalten
- **Rate-Limiting** - IP-basierte Begrenzung für API-Aufrufe
- **Admin-Rechte** - Alle Domain-Einstellungs-Actions erfordern Admin-Berechtigung
- **SQL-Injection-Schutz** - Prepared Statements für alle Datenbank-Operationen

## [3.0.1]

### Hinzugefügt

- **Support-Ticket Antworten-System** - Vollständige Konversationshistorie zwischen Kunden und Support-Team
- **Admin Support-Tickets Modul** - Umfassendes Admin-Modul für Support-Ticket-Verwaltung
- **Ticket-Reply-Funktionalität** - Kunden können auf Admin-Antworten reagieren
- **Automatische Status-Updates** - Ticket-Status wird basierend auf Antworten automatisch aktualisiert
- **Interne Notizen** - Admins können interne Notizen hinzufügen (nicht für Kunden sichtbar)
- **Bulk-Aktionen** - Massenbearbeitung von Tickets (schließen, löschen, Priorität ändern)
- **Ticket-Statistiken** - Umfassende Statistiken für Support-Management
- **Erweiterte Ticket-Filter** - Nach Status, Priorität und Suchbegriffen filtern
- **Ticket-Zuweisung** - Tickets können an bestimmte Admins zugewiesen werden
- **E-Mail-Templates** - Vorlagen für automatische E-Mail-Benachrichtigungen
- **Ticket-Kategorien** - Kategorisierung von Support-Tickets
- **Abteilungs-Management** - Tickets können verschiedenen Abteilungen zugewiesen werden

### Geändert

- **Support-System erweitert** - Vollständige Antworten-Funktionalität für Kunden und Admins
- **Ticket-Status-Anzeige verbessert** - Korrekte Anzeige aller nicht-geschlossenen Tickets als "offen"
- **Admin-Modul-System erweitert** - Neues Support-Tickets-Modul für Admin-Panel
- **Sprachdateien erweitert** - Neue Übersetzungen für Support-Ticket-Antworten und Admin-Modul

### Behoben

- **Support-Ticket Antworten-Anzeige** - Kunden können jetzt Admin-Antworten sehen und darauf reagieren
- **Ticket-Status-Anzeige** - Alle nicht-geschlossenen Tickets werden korrekt als "offen" angezeigt
- **Admin-Modul-Loading** - Support-Tickets-Modul wird korrekt im Admin-Panel geladen
- **SQL-Syntax-Fehler** - LIMIT/OFFSET Parameter werden korrekt als Integer behandelt
- **XML-Parser-Fehler** - Falsche schließende Tags in Sprachdateien behoben
- **Module-Registration** - Support-Tickets-Modul korrekt in Plugin-Konfiguration registriert
- **Undefined Array Key Fehler** - `$_GET['mod']` Überprüfung in module.php hinzugefügt

## [3.0.0 RC]

### Hinzugefügt

- **Frontpanel - Server Management System** - Vollständiges öffentliches Frontend für Kunden
- **Server-Status Dashboard** - Live-Überwachung von Proxmox VMs und Game Servern
- **Responsive Design** - Optimiert für alle Geräte (Desktop, Tablet, Mobile)
- **Moderne UI** - Bootstrap 5 mit Custom CSS und Animationen
- **Real-time Updates** - Automatische Status-Updates alle 30 Sekunden
- **Kundenregistrierung** - Einfache Registrierung mit E-Mail-Verifikation
- **Kundenlogin** - Sichere Authentifizierung mit Remember-Me-Funktion
- **Account-Management** - Persönliche Einstellungen und Profilverwaltung
- **Support-Tickets** - Vollständiges Ticket-System für Kundenanfragen
- **Ticket-Erstellung** - Einfaches Formular für Support-Anfragen
- **Prioritätsstufen** - Low, Medium, High, Urgent
- **E-Mail-Benachrichtigungen** - Automatische Bestätigungen und Updates
- **Admin-Benachrichtigungen** - Sofortige Benachrichtigung bei neuen Tickets
- **Auto-Refresh Funktionalität** - jQuery-basierte Auto-Aktualisierung aller Server-Status-Daten alle 10 Sekunden
- **Echtzeit-Updates** - Proxmox VMs, Game Server und System-Informationen werden automatisch aktualisiert
- **Manueller Refresh-Button** - Hinzugefügter manueller Aktualisierungs-Button mit Spinner-Animation
- **Lade-Indikatoren** - Visuelle Lade-Indikatoren während der Status-Aktualisierung
- **Intelligente Aktualisierung** - Auto-Refresh wird pausiert, wenn der Tab nicht sichtbar ist
- **Game Server Anzeige verbessert** - Korrekte Verarbeitung der OGP API-Antwort-Struktur
- **Neue Game Server-Felder** - Spiel-Typ, Server-Name, IP-Adresse, Port
- **E-Mail-Verifikationssystem** - Vollständiger Workflow für neue Kundenregistrierungen
- **Kunden-Dashboard** - Hauptseite für angemeldete Kunden mit Übersicht und Funktionen
- **Session-Management** - Sichere Verwaltung von Kunden-Sessions
- **Multi-Sprachunterstützung** - Deutsche und englische Übersetzungen für alle Kunden-Seiten

### Geändert

- **Framework.php erweitert** - PDO Wrapper-Methoden für bessere Datenbank-Kompatibilität hinzugefügt
- **Datenbank-Klasse verbessert** - Direkte PDO-Methoden wie `prepare()`, `query()`, `exec()` verfügbar gemacht
- **Sprachdateien erweitert** - Umfassende Übersetzungen für Kundenregistrierung, Login und Dashboard
- **Status-API verbessert** - Bessere Fehlerbehandlung und Caching-Mechanismen
- **UI/UX verbessert** - Erweiterte Benutzeroberfläche mit Zeitstempel der letzten Aktualisierung

### Behoben

- **Fatal Error behoben** - `Call to undefined method Database::prepare()` vollständig behoben
- **VM Object Access Fehler** - `Cannot use object of type VM as array` Fehler vollständig behoben
- **Game Server Array-Zugriff Fehler** - `Cannot access offset of type string on string` bei Game Server-Daten behoben
- **open_basedir Fehler** - Alle Verzeichniszugriffe mit @ Operator und try-catch abgesichert
- **Dateipfad-Fehler** - `framework.php` wird jetzt korrekt aus dem Root-Verzeichnis geladen
- **Funktionskonflikte** - Mit `t()` Funktion behoben
- **Datenbank-Verbindungsprobleme** - Robuste Implementierung der System-Informationen-Methoden

### Sicherheit

- **Passwort-Hashing** - Bcrypt mit hoher Kosten implementiert
- **SQL-Injection-Schutz** - Prepared Statements durchgängig verwendet
- **XSS-Schutz** - HTML-Escaping aller Ausgaben
- **CSRF-Schutz** - Session-basierte Token-Validierung
- **Brute-Force-Schutz** - Account-Sperrung nach fehlgeschlagenen Logins
- **Rate-Limiting** - API-Aufrufe pro IP-Adresse begrenzt

## [3.0.0-beta]

### Hinzugefügt

- **Benutzerliste und Bearbeitung** - Vollständige Anzeige bereits registrierter Benutzer aus allen Systemen
- **Multi-System Benutzerverwaltung** - Anzeige von Admin Dashboard, OGP, Proxmox und ISPConfig Benutzern
- **API-Verbindungsfehlerbehandlung** - Graceful Handling von API-Verbindungsproblemen mit Benutzerbenachrichtigungen
- **Benutzer-Bearbeitungsmodal** - Dynamisches Modal für die Bearbeitung von Benutzerdaten
- **System-spezifische Benutzerlisten** - Separate Tabellen für jedes System mit relevanten Feldern
- **Refresh-Funktionalität** - Aktualisierung der Benutzerlisten für jedes System
- **Löschfunktionalität** - Bestätigungsdialoge für sicheres Löschen von Benutzern
- **Erweiterte Übersetzungen** - Neue Sprachdateien für Benutzerliste und Bearbeitung
- **ISPConfig Client-Funktionen** - Vollständige CRUD-Operationen für ISPConfig Clients
- **ServiceManager Erweiterungen** - Neue Wrapper-Funktionen für ISPConfig Client-Management

### Geändert

- `users.php` erweitert um Benutzerliste-Tab mit realen Daten
- ServiceManager um ISPConfig Client-Funktionen erweitert
- Framework.php um ISPConfig Client CRUD-Operationen erweitert
- Sprachdateien um neue Übersetzungen für Benutzerliste erweitert
- Benutzerliste zeigt API-Fehler an und behandelt leere Ergebnisse gracefully

### Behoben

- Korrekte Verwendung der ServiceManager-Funktionen für ISPConfig Clients
- Einheitliche Fehlerbehandlung für alle API-Aufrufe
- Konsistente Benutzeroberfläche für alle Systeme

## [2.9.9-beta]

### Hinzugefügt

- Neues Benutzer-Management-System mit `users.php`
- Dynamisches Multi-System-Benutzer-Erstellungsformular
- System-Auswahl für Admin Dashboard, OGP, ISPConfig und Proxmox
- **Automatische Admin Dashboard Integration** - Benutzer werden immer im Admin Dashboard erstellt
- System-spezifische Parameter und Validierung
- Admin Dashboard Integration mit Benutzergruppen
- OGP Benutzer-Erstellung mit Ablaufdatum und Home-ID
- ISPConfig Benutzer-Integration mit Client-ID
- Proxmox Benutzer-Erstellung mit Realm-Auswahl (PAM, PVE, PBS)
- **Proxmox API Integration** - Vollständige Benutzer-Management-Funktionen basierend auf offizieller API
- **Einheitliche Benutzerdaten** - Alle Systeme verwenden die gleichen Grunddaten (Username, Email, Passwort)
- **Unbegrenzte Ablaufdaten** - OGP-Benutzer haben standardmäßig keine Ablaufdaten
- Erweiterte Client-seitige Validierung für alle Systeme
- Dynamische Anzeige/Ausblendung von System-spezifischen Feldern
- Tab-Navigation für Benutzer-Erstellung und Benutzerliste
- Toast-Benachrichtigungssystem für Benutzer-Feedback
- Informationsbereich mit Tipps und Warnungen

### Geändert

- Navigation erweitert um "Benutzer"-Link mit `bi-people` Icon
- Routing-System um `?option=users` erweitert
- Switch-Statement in `index.php` um Benutzer-Option ergänzt
- Formular-Struktur für Multi-System-Unterstützung angepasst

### Behoben

- Konsistente Integration in bestehende Framework-Struktur
- Einhaltung der etablierten `inc` Datei-Struktur
- System-spezifische Validierung und Datenverarbeitung

## [2.9.8]

### Hinzugefügt

- Verbesserte OGP Games Tabelle mit gruppierten Spielen nach Namen
- Automatische Zusammenfassung von Spielvarianten (Linux/Windows, 32/64-bit)
- Farbkodierte Badges für verschiedene Betriebssystem-Varianten
- Bootstrap Icons für visuelle Unterscheidung der Varianten

### Geändert

- OGP Games Ressourcen-Anzeige: Spiele werden jetzt nach Namen gruppiert statt als separate Einträge
- Varianten-Extraktion aus `system` und `architecture` Feldern statt `game_key`
- Badge-Styling: Linux-Varianten (gelb), Windows-Varianten (grün)
- Mods werden über alle Varianten eines Spiels hinweg zusammengefasst

### Behoben

- Duplikate in der OGP Games Tabelle entfernt
- Korrekte Erkennung von Linux/Windows Varianten basierend auf Datenstruktur
- Verbesserte Benutzerfreundlichkeit durch übersichtlichere Darstellung

## [2.9.7]

### Hinzugefügt

- Gameserver-Abruf im Ressourcen-Bereich implementiert
- Erweiterte Gameserver-Funktionen für die Ausgabe
- Neue AdminCore-Funktionen für Gameserver-Management

### Behoben

- Fehler in der admincore.php behoben

## [2.9.6]

### Geändert

- GitHub Repository aufgeräumt und Dokumentation konsolidiert
- Redundante Markdown-Dateien entfernt
- README.md erweitert mit API-Beispielen und UI-Framework-Info
- Neue strukturierte Dokumentation (SECURITY.md, SUPPORT.md, CHANGELOG.md)

## [2.9.5]

### Hinzugefügt

- OGP (OpenGamePanel) API Integration
- OpenGamePanel API Unterstützung
- API-Sperrfunktion
- Framework.php Dokumentation
- Erweiterte ServerManager Funktionen für vereinfachte Nutzung
- DNS Manager für OVH im Admin Panel
- Beispiel-Datei für Framework im Standalone-Modus

### Behoben

- Bugfixes in ISPCONFIG API
- Bugfixes in Proxmox API
- Bugfixes in allen Konstrukten

## [2.9.1]

### Hinzugefügt

- AJAX IP Reverse Loader
- AdminCore Funktionen
- Sprachunterstützung
- `getAllReverseDetails` Funktion für OVH Dedicated Server und FailoverIPs
- IP-Adressen Sektor

### Geändert

- info.php für Beispiel-Output angepasst

## [2.8.5]

### Behoben

- PHP Parse Error: syntax error, unexpected 'elseif' (T_ELSEIF)

## [2.8.0]

### Hinzugefügt

- Benutzerkontrolle
- Modul-Kontrolle
- sys.conf.php Kontrolle
- Modus-Umschaltung

### Behoben

- Bugfixes im Framework
- Bugfixes im Handler
- Bugfixes in database-structure

## [2.5.0]

### Hinzugefügt

- AJAX IP Reverse Loader
- AdminCore Funktionen
- Sprachunterstützung
- `getAllReverseDetails` Funktion für OVH Dedicated Server und FailoverIPs
- IP-Adressen Sektor

### Geändert

- AJAX Requests aktualisiert
- info.php für Beispiel-Output angepasst

## [2.0.0]

### Hinzugefügt

- Login-System

### Behoben

- Bugfixes

## [1.0.0]

### Hinzugefügt

- Admin Interface
- OVH Failover IP Funktionalität
- Installations-Script
- Framework.php Updates

## [First Release]

### Hinzugefügt

- Framework erstellt

---

**Hinweis:** Das Format basiert auf [Keep a Changelog](https://keepachangelog.com/de/1.0.0/). 
