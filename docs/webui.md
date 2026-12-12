# WebUI

Der Dokumentenstamm ist `webui/public/`. Die Anwendung verwendet eine PHP-Session, CSRF-Tokens und drei Rollen. Der mitgelieferte Entwicklungsserver eignet sich für den lokalen Start aus dem Repository-Root. In einer dauerhaft betriebenen Installation liefert der Webserver das Verzeichnis über HTTPS aus. Hinter einem TLS-Reverse-Proxy setzt man `SMF_WEBUI_SECURE_COOKIE=1`.

| Rolle | Provider lesen | Provider-Aktionen schreiben | Raw-API, Einrichtung und Konfiguration |
| --- | :---: | :---: | :---: |
| `viewer` | ✓ | | |
| `operator` | ✓ | ✓ | |
| `admin` | ✓ | ✓ | ✓ |

`php webui/setup/create-user.php USER ROLE` erstellt oder aktualisiert einen Datensatz mit Passwort-Hash und Rolle. Es liest das Passwort von STDIN. Nutzer und Provider-Konfiguration liegen außerhalb des Webroots. Das Standardverzeichnis `config/` benötigt Schreibzugriff des WebUI-Prozesses für Änderungen durch den Einrichtungsassistenten und Editor. Das WebUI prüft Nutzerdatensätze bei jeder Anfrage, sodass eine Änderung des Passwort-Hashes bestehende Sessions ungültig macht.

| Variable | Standard |
| --- | --- |
| `SMF_WEBUI_USERS_FILE` | `config/webui-users.json` |
| `SMF_PROVIDERS_CONFIG` | `config/providers.json` |
| `SMF_WEBUI_STATE_DIR` | `var/webui` für die Anmeldebegrenzung |
| `SMF_WEBUI_SECURE_COOKIE` | Secure-Cookie bei direkt erkanntem HTTPS |

Der Einrichtungsassistent bearbeitet pro Provider Status, Basis-URL, Authentifizierung und TLS. Der Konfigurationseditor bearbeitet die vollständige JSON-Datei. Beide prüfen beim Speichern die Konfiguration und verhindern, dass ein paralleler Schreibvorgang still überschrieben wird. Ein Provider erscheint nach erfolgreicher lokaler Konfigurationsprüfung. Seine Erreichbarkeit und Rechte lassen sich über die jeweiligen Statusoperationen prüfen.

Die Raw-API-Konsole verwendet die konfigurierten Zugangsdaten und erreicht die konfigurierte Basis-URL. `RPC` wird mit einem Methodennamen wie `client_get` oder `server/list` statt mit einem URL-Pfad verwendet. Für HTTP können Query und Header als JSON-Objekt eingegeben werden. Das Payload-Feld akzeptiert JSON mit der Kodierung des Providers oder bereits serialisierten Text. Administratoren sind vertrauenswürdige Infrastrukturverwalter, weil sie die Zielsysteme und Zugangsdaten festlegen und beliebige Provider-Operationen ausführen können.

## Module entwickeln

Die Module liegen in `webui/src/Modules/` und sind über `webui/modules` auch am alternativen Modulpfad erreichbar. Jedes Modul enthält `module.json`, `routes.php`, `controller.php` und `view.php`.

1. Setze im Manifest eine eindeutige `id`, `label`, `permission` und beim Provider-Modul die SDK-`provider`-ID.
2. Gib aus `routes.php` den lokalen Controller des Moduls zurück. Der Loader lädt die Route nur bei passender Rolle und einer vorhandenen Providerinstanz.
3. Verwende im Controller die injizierte `provider_instance` und den gemeinsamen Katalog. Die Provider-Menüs filtern Operationen anhand der Rolle sowie der konfigurierten Protokolle und optionalen Zugangsdaten.
4. Escapiere Providerwerte mit `View::escape()`. Formulare für Provideraufrufe und Zustandsänderungen verwenden `POST` und `Csrf::field()`. Der Einstiegspunkt prüft das Token vor der Controller-Ausführung.

Ergänze bei neuen Fachmethoden den [Operationskatalog](../sdk/spec/operations.json) und die Implementierungen und Tests der SDKs.
