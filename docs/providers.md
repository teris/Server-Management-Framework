# Provider-Verträge

Die SDKs akzeptieren eine JSON-Datei mit einem Objekt `providers`. Jeder Eintrag trägt einen booleschen Wert `enabled`. Deaktivierte Einträge lösen weder Umgebungsvariablen auf noch erstellen sie einen Transport. Das [Konfigurationsschema](../sdk/spec/providers.schema.json) beschreibt die Optionen. Die [Vorlage](../config/providers.example.json) enthält die Provider-IDs. Der [Katalog](../sdk/spec/operations.json) zeigt HTTP-Methode, Pfad, Standard-Query und Protokoll der Fachmethoden.

| ID | Basis-URL und Authentifizierung | Typisierte Funktionen | Einrichtung |
| --- | --- | --- | --- |
| `proxmox` | `https://host:8006/api2/json`, `auth.token_id` im Format `user@realm!token` und `auth.token_secret` | Nodes, QEMU, LXC, Storage, Netzwerk, Benutzer, Tokens und Backups | [DE](de/setup-guide.html#proxmox) / [EN](en/setup-guide.html#proxmox) |
| `ispconfig` | `https://host:8080/remote/json.php`, Remote-Benutzer und Passwort | Kunden, Websites, SSL über Website-Einstellungen, Datenbanken, Mailboxen, DNS und A-Records | [DE](de/setup-guide.html#ispconfig) / [EN](en/setup-guide.html#ispconfig) |
| `opengamepanel` | Panel-Basis-URL und `auth.token`, optional `auth.bridge_key` | Agents, Game Homes, Start/Stopp, Neustart, Update, Add-ons und Bridge-Aktionen; WebUI: schlanke Home-View | [DE](de/setup-guide.html#opengamepanel) / [EN](en/setup-guide.html#opengamepanel) |
| `ovh` | Regionale API-Basis-URL mit `/1.0`, Application Key, Application Secret und Consumer Key | VPS, Dedicated Server, Failover-IP-Umzug, Virtual MACs inkl. Adressliste, Domains, DNS-Zonen (`listDnsZones`) und DNS-Einträge; WebUI: First-Class-Workspace (IP-Blöcke mit MAC-Zuordnung) | [DE](de/setup-guide.html#ovh) / [EN](en/setup-guide.html#ovh) |
| `opensearch` | Cluster-URL, optional Basic-Auth oder Bearer-Token | Status, Nodes, Indizes, Dokumente, Suche, Aliase und Snapshots | [DE](de/setup-guide.html#opensearch) / [EN](en/setup-guide.html#opensearch) |
| `nextcloud` | Installations-Basis-URL, Benutzer und App-Passwort | Systemstatus, Serverinfo, Benutzer, Gruppen, Mitgliedschaften und Apps | [DE](de/setup-guide.html#nextcloud) / [EN](en/setup-guide.html#nextcloud) |
| `docker` | `http://localhost` mit `socket`, `http://host:2375` oder `https://host:2376` | Container, Images, Volumes, Netzwerke und Lifecycle | [DE](de/setup-guide.html#docker) / [EN](en/setup-guide.html#docker) |
| `portainer` | Portainer-Basis-URL mit `/api`, `auth.api_key` | Environments, Stacks, Docker-Ressourcen über das Environment und Image-Pull | [DE](de/setup-guide.html#portainer) / [EN](en/setup-guide.html#portainer) |
| `letsencrypt` | Sentry-URL mit Inventar- und optionalem Steuerungstoken oder lokales Certbot | Inventar, Status, Erneuerung, lokale Ausstellung, Löschung und Archivierung der öffentlichen Kette; WebUI: schlanke Home-View | [DE](de/setup-guide.html#letsencrypt) / [EN](en/setup-guide.html#letsencrypt) |

WebUI-Katalog: `?route=providersetup` (Modul `providersetup`, Inhalte unter `webui/src/Modules/providersetup/catalog/`).

## HTTP und RPC

HTTP-Aufrufe akzeptieren `GET`, `POST`, `PUT`, `PATCH` und `DELETE`. Der Pfad beginnt mit `/` und wird an die konfigurierte Basis-URL angehängt. Query-Parameter lassen sich separat übergeben. PHP-Strings, Python-`str`/`bytes` und Rust-`Value::String`/`request_bytes` liefern einen bereits serialisierten Body. Proxmox und Nextcloud verwenden für strukturierte Payloads Form-Encoding. Portainers `POST /endpoints` kodiert strukturierte Felder als Multipart. Für Datei-Parts kann man einen bereits serialisierten Multipart-Body samt Boundary senden. Für andere strukturierte Payloads ist JSON der Standard.

`rpc(operation, parameters)` führt ISPConfig- oder OGP-Operationen mit deren Authentifizierung aus. ISPConfig meldet sich je Aufruf an und anschließend ab. Für SOAP `protocol: "soap"` und die URL `/remote/index.php` setzen. `soap_uri` kann die Standard-URI `urn:ISPConfig` überschreiben. SOAP-Argumente folgen der Parameterreihenfolge der installierten ISPConfig-Version. Website-Updates einschließlich SSL-Feldern werden als `params` mit den vom Provider erwarteten Schlüsseln übergeben. [ISPConfig Remote API](https://fossies.org/linux/ISPConfig/remoting_client/API-docs/README.md)

OGP sendet `POST` mit dem Token im Formular und der Aktion als Query-Key an `/ogp_api.php`. `bridge/*` benötigt die separat installierte SMF-OGP-Bridge und `auth.bridge_key`. `rpc_path` und `bridge_path` steuern die Skriptpfade. OVH holt die Serverzeit über `/auth/time` und signiert anschließend Methode, URL und den gesendeten Body. [OVHcloud API-Authentifizierung](https://docs.ovhcloud.com/en/guides/manage-and-operate/api/first-steps)

Beim Erstellen eines Portainer-Environments enthält das Payload-Objekt beispielsweise `Name`, `EndpointCreationType` und `URL`. Beim Aktualisieren eines Standalone-Stacks enthält die Query `endpointId` und der Body die Stack-Datei sowie zum erneuten Pull je nach Version `PullImage` oder `RepullImageAndRedeploy`. Ein gezogener Image-Tag ersetzt einen bestehenden Container bei einer entsprechenden Neuerstellung oder einem Stack-Redeploy. [Portainer API](https://api-docs.portainer.io/?edition=ce&version=2.39.0)

## Certbot

Im Standardprotokoll `sentry` nutzen die SDKs die bestehenden Endpunkte `/api/public/sentry/inventory` und `/api/public/sentry/renewal`. Für Erneuerungen und Jobabfragen dient `auth.control_token`. Ein Erneuerungs-Payload verwendet `{"certificateId":"example.org","dryRun":true}`.

Für eine lokale Installation setze `protocol: "certbot"` sowie die absoluten Pfade `config_dir` und `archive_dir`. Die SDKs starten das Programm `certbot` aus dem Prozess-PATH mit festen Befehlen. Der Prozess benötigt die für Certbot konfigurierten Lese- und Schreibberechtigungen. Die Ausstellung erwartet `certificateId`, `domains`, `email` und `agreeTos: true` und nutzt den Standalone-Authenticator. Archivierung legt eine Kopie von `fullchain.pem` im Archivverzeichnis ab. [Certbot User Guide](https://eff-certbot.readthedocs.io/en/stable/using.html)

## TLS und Fehler

`tls.verify_ssl` ist standardmäßig aktiv. Für interne Zertifizierungsstellen setzt man `tls.ca_bundle` auf ein lesbares PEM-Bundle. `tls.client_cert` und optional `tls.client_key` konfigurieren mTLS. Ein per Umgebungsvariable übergebenes Secret muss im Prozess der jeweiligen Anwendung verfügbar sein. `timeout` begrenzt die Laufzeit in Sekunden. Die HTTP-Transporte folgen keinen Weiterleitungen.

Jeder Aufruf liefert `success`, `status_code`, `data`, `error` und `raw`. Der Statuscode ist der HTTP-Status. Lokale Erfolge liefern entsprechende Statuswerte. Ein Transport- oder Clientfehler ohne HTTP-Antwort verwendet Status `0`. ISPConfig, OGP und Nextcloud können zusätzlich einen Fehler in einer erfolgreichen HTTP-Antwort melden. `data` enthält den dekodierten Wert und `raw` den Antworttext. Die Standardtransporte puffern HTTP-Antworten bis 16 MiB. Interaktive Protokoll-Upgrades wie Docker-Attach und dauerhaft offene Streams brauchen einen gesonderten Transport. Die Funktionen und Eingabefelder folgen der installierten Provider-Version und den Rechten des API-Kontos.
