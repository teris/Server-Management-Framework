# WebUI

Die gemeinsame Verwaltungsoberfläche bietet Infrastrukturübersicht, Proxmox-/Portainer-Bestandslisten und geführte Ressourcenabläufe sowie ISPConfig-/Nextcloud-Arbeitsbereiche. Die vollständige Anleitung und Core-Referenz stehen auf [Deutsch](de/workspace.html) und [Englisch](en/workspace.html); Hosting-/Cloud-Assistenten unter [DE](de/hosting-cloud.html) / [EN](en/hosting-cloud.html).

Produktions-Installation auf Debian/Ubuntu: [`deploy/php-webui/setup.sh`](../deploy/php-webui/setup.sh) ([DE](de/php-webui-setup.html) / [EN](en/php-webui-setup.html)).

Der Dokumentenstamm ist `webui/public/`. Der HTTP-Einstieg delegiert an `Smf\WebUi\Core\FrontController` (ohne Verhaltensänderung gegenüber dem früheren monolithischen `index.php`). Die Anwendung verwendet eine PHP-Session, CSRF-Tokens und drei Rollen. Der mitgelieferte Entwicklungsserver eignet sich für den lokalen Start aus dem Repository-Root. In einer dauerhaft betriebenen Installation liefert der Webserver das Verzeichnis über HTTPS aus. Hinter einem TLS-Reverse-Proxy setzt man `SMF_WEBUI_SECURE_COOKIE=1`.

### PHP-Laufzeit

WebUI läuft auf **PHP 8.3, 8.4 und 8.5** (CI-Matrix in `.github/workflows/security.yml`). **8.6** wird vorbereitet: keine abgekündigten APIs, gleiche Extensions (`curl`, `soap`, `mbstring`, `simplexml`, `dom`, PDO). Details: [CONTRIBUTING.md](../CONTRIBUTING.md).

| Rolle | view | operate | analytics | raw | configure | users |
| --- | :---: | :---: | :---: | :---: | :---: | :---: |
| `viewer` | ✓ | | ✓ | | | |
| `operator` | ✓ | ✓ | ✓ | | | |
| `admin` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `analytics` | | | ✓ | | | |

Vollständige Matrix inkl. Threat-Model: [DE](de/security.html) / [EN](en/security.html).

`php webui/setup/create-user.php USER ROLE` erstellt oder aktualisiert einen Datensatz mit Passwort-Hash und Rolle. Es liest das Passwort von STDIN. Nutzer und Provider-Konfiguration liegen außerhalb des Webroots. Das Standardverzeichnis `config/` benötigt Schreibzugriff des WebUI-Prozesses für Änderungen durch den Einrichtungsassistenten und Editor. Das WebUI prüft Nutzerdatensätze bei jeder Anfrage, sodass eine Änderung des Passwort-Hashes bestehende Sessions ungültig macht.

| Variable | Standard |
| --- | --- |
| `SMF_WEBUI_USERS_FILE` | `config/webui-users.json` |
| `SMF_PROVIDERS_CONFIG` | `config/providers.json` |
| `SMF_WEBUI_STATE_DIR` | `var/webui` für Anmeldebegrenzung und standardmäßige SQLite-Datei |
| `SMF_WEBUI_SECURE_COOKIE` | Secure-Cookie bei direkt erkanntem HTTPS |
| `SMF_WEBUI_LANGUAGE` | `de`, alternativ `en`; XML für Core und Module |
| `SMF_WEBUI_CACHE_TTL` | `30`, auf 1–300 Sekunden begrenzt; Aktualisieren umgeht den Lesecache |
| `SMF_WEBUI_READ_ONLY` | `1`; ausschließlich `0` erlaubt bestätigte Provider-Änderungen |
| `SMF_WEBUI_DB_DSN` | `sqlite:STATE/webui.sqlite3`, alternativ `mysql:` oder `pgsql:` |
| `SMF_WEBUI_DB_USER` / `SMF_WEBUI_DB_PASSWORD` | optionale private SQL-Zugangsdaten |

**Dienst einrichten** (`?route=providersetup`, Modul `providersetup`) ergänzt die reine Credential-Eingabe: Katalog aller Provider, manuelle Checklisten, optional Auto-LXC/VM über die Proxmox-API wenn Proxmox aktiv ist, danach Anbindung über den Connection-Wizard. Inhaltsmodell: `webui/src/Modules/providersetup/catalog/*.json`. Docs: [DE](de/setup-guide.html) / [EN](en/setup-guide.html). Read-only blockiert die Provisionierung.

Der Connection-Wizard führt durch Dienstwahl, Adresse und Zugangsdaten, lesenden Verbindungstest und bestätigtes Speichern. Neue Passwörter werden nicht in die Vorschau übernommen; leere Zugangsfelder behalten vorhandene Werte. Der Konfigurationseditor bearbeitet die vollständige JSON-Datei nach Bestätigung. Beide verhindern das stille Überschreiben paralleler Änderungen. Deaktivierte Provider werden nicht geladen oder geroutet. Proxmox-Listen können trotz erfolgreicher Anmeldung durch fehlende Audit-Rechte leer sein; die Oberfläche prüft bei leeren Listen optional die sichtbaren Berechtigungen und erklärt Einschränkungen. Fehlende Pflichtoptionen sperren den nächsten Entwurfsschritt.

PortablePDO/PortableStatement speichern lokale Einstellungen und Aktivitätsmetadaten über DatabaseManager. Die Anwendung lädt die SQL-Datei bei fehlender oder geänderter schema_signature; unveränderte Anfragen wiederholen kein DDL. Zur Erstinstallation/Schemaaktualisierung benötigt die Verbindung CREATE-Rechte, im laufenden Betrieb DML-Rechte. Benutzer- und Provider-Geheimnisse bleiben in den privaten JSON-Dateien. Im Lesemodus sind Entwürfe und Vorschauen möglich; Provider-Änderungen bleiben serverseitig gesperrt. Schreibende Abläufe prüfen Rolle, CSRF, Bestätigung und zeitlich begrenzte, einmalig verwendbare Entwürfe. Anfragen an bestehende Produktivdienste werden für die Entwicklung ausschließlich lesend geprüft.

Der private ReadCache (SDK-Lesergebnisse) ist vom UI-State getrennt. Administratoren leeren ihn unter Einstellungen je Provider oder komplett. `GET ?route=health` ist local-only (localhost) und liefert Version, Datenbank, Schema, Cache-Metadaten und Metrics-Retention ohne Secrets. Inventory gibt die Session-Sperre vor Provider-Aufrufen frei. Details: [DE](de/accounts-performance.html#cache-419) / [EN](en/accounts-performance.html#cache-419).

Die Raw-API-Konsole (`?route=raw`, Berechtigung `raw` / Rolle `admin`) verwendet die konfigurierten Zugangsdaten und erreicht die konfigurierte Basis-URL. `RPC` wird mit einem Methodennamen wie `client_get` oder `server/list` statt mit einem URL-Pfad verwendet. Für HTTP können Query und Header als JSON-Objekt eingegeben werden. Das Payload-Feld akzeptiert JSON mit der Kodierung des Providers oder bereits serialisierten Text. Sensible Header- und Payload-Felder sowie Authorization-/Bearer-Werte werden für History-Echo und Code-Export redigiert; die Metadaten-History speichert keine Bodies. Aus dem letzten Call erzeugt der CodeGenerator Snippets für PHP, Python und Rust (plus cURL). Owner-Collections (`webui_raw_collections`) speichern nur Name, Provider, Methode und Pfad. Antworten über 16 KiB werden gekürzt und per Expand vollständig geladen. Schreibende Aufrufe und Collection-Löschen verlangen CSRF und Bestätigung. Details: [DE](de/dashboard-workbench.html#raw-418) / [EN](en/dashboard-workbench.html#raw-418). Administratoren sind vertrauenswürdige Infrastrukturverwalter, weil sie die Zielsysteme und Zugangsdaten festlegen und beliebige Provider-Operationen ausführen können.

## Module entwickeln

Die Module liegen in `webui/src/Modules/` und sind über `webui/modules` auch am alternativen Modulpfad erreichbar. Pflicht je Modul: `module.json`, `routes.php`, `lang/de.xml` und `lang/en.xml` (Contract: `webui/tests/modules_manifest_contract.php`). Scaffold:

```sh
php webui/bin/create-module.php my_module [provider_id] ["Label"]
```

Vorlage unter `webui/src/Modules/_template/` (Verzeichnisse mit führendem `_` lädt der `ModuleLoader` nicht).

1. Setze im Manifest eine eindeutige `id`, `label`, `permission` und beim Provider-Modul die SDK-`provider`-ID.
2. Gib aus `routes.php` den lokalen Controller des Moduls zurück. Der Loader lädt die Route nur bei passender Rolle und einer vorhandenen Providerinstanz.
3. Übersetze alle sichtbaren Texte mit `t()` / `View::t()` und Modul-XML. Verwende im Controller die injizierte `provider_instance` und den gemeinsamen Katalog. Die Provider-Menüs filtern Operationen anhand der Rolle sowie der konfigurierten Protokolle und optionalen Zugangsdaten.
4. Escapiere Providerwerte mit `View::escape()`. Formulare für Provideraufrufe und Zustandsänderungen verwenden `POST` und `Csrf::field()`. Der Einstiegspunkt prüft das Token vor der Controller-Ausführung. Schreibpfade müssen zusätzlich `ActionPolicy::write()` und einen passenden einmaligen Bestätigungsentwurf verwenden.

Ergänze bei neuen Fachmethoden den [Operationskatalog](../sdk/spec/operations.json) und die Implementierungen und Tests der SDKs.


## Benutzer, Profil und Performance

Administratoren verwalten lokale WebUI-Benutzer in der Navigation. Alle Benutzer bearbeiten unter Mein Profil ihren Anzeigenamen, Kontaktadresse, Sprache, Zeitzone und ihr Passwort. Gesperrte Konten und geänderte Rollen/Passwörter widerrufen bestehende Sitzungen; eigene Passwortänderungen erhalten die aktuelle Sitzung. Die private Benutzerdatei bleibt kompatibel und wird atomar mit Revisionsprüfung geschrieben. Details und Kontoschema: [DE](de/accounts-performance.html) / [EN](en/accounts-performance.html).

Das Dashboard lädt Providerdaten asynchron. Ein privater Lesecache unter SMF_WEBUI_STATE_DIR vermeidet wiederholte API-Aufrufe über Sitzungen hinweg. POST und finale Zielprüfungen umgehen ihn, Provider-Änderungen invalidieren ihn. Provider-Abfragen halten die Sitzungssperre nicht während der Navigation. Schreiben lässt sich mit SMF_WEBUI_READ_ONLY=0 freigeben; Rollen, CSRF und ausdrückliche Bestätigung bleiben erforderlich.
