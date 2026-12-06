# Server Management Framework

PHP-Anwendung für Proxmox, ISPConfig, OVH und OGP mit Verwaltung und Kundenportal. Version **3.11.6** bringt Servermonitor, Zertifikatsmodul und Portainer-Update-Übersicht. Details stehen im [Changelog](CHANGELOG.md). Release **[3.10.0](docs/releases/3.10.0.md)** ergänzt eigenständige Provider- und Produktmodule, Gameserverbereitstellung über OGP, Einrichtung/Upgrade und signierte Teilpakete. [3.9.9](docs/releases/3.9.9.md) bleibt als vorheriges Sammelrelease verfügbar. PHP mindestens 8.3 und eine explizite Datenbankmigration sind erforderlich.
 
### Eigene Verwaltungsoberflächen

Lade `framework.php` im serverseitigen Einstiegspunkt und verwende die konfigurierten Anbieter über `ServiceManager` oder die typisierten Dienste in `FrameworkServices`. Mit `FrameworkServices::endpointTester()->run($module, $action, $parameters)` lassen sich registrierte Provider-Aufrufe ausführen. `EndpointTester::catalog()` liefert die möglichen Aufrufe und Parameter. Schreibaufrufe erwarten eine ausdrückliche Bestätigung. Dort stehen außerdem Portainer-Inventar, Versions- und Image-Prüfungen, Monitoring-Berichte, Agentenpakete, Monitoraufträge, HTTPS-Zertifikatsprüfungen und der CertBot-WebUI-Adapter bereit. Die Dienste rendern kein HTML. Eigene HTTP-Einstiege setzen ihre Sitzungsprüfung, Berechtigungen und den CSRF-Schutz vor Schreibaktionen durch.

Die mitgelieferten Oberflächen werden unter **Module** einzeln aktiviert. Beim Deaktivieren des Servermonitors pausiert auch die Annahme der Agentenberichte. Die Agentenkonfiguration bleibt gespeichert. Für lokales Zertifikatsinventar und Archivierungsaufträge benötigt das Zertifikatsmodul einen aktiven Servermonitor. Öffentliche HTTPS-Prüfungen bleiben über das Zertifikatsmodul verfügbar.
 

Das Zertifikatsmodul bietet zusätzlich ein Einmal-Werkzeug für Server ohne laufenden Agenten. Lade es im AdminUI herunter und führe es auf dem Zertifikatsserver aus. `list` zeigt Identifikatoren, `check` prüft bekannte Referenzen, `archive` verschiebt die Dateien in ein geschütztes lokales Archiv und `delete` entfernt sie nach Eingabe des exakten Namens endgültig. Ein gültiges, geprüft ungenutztes Zertifikat erfordert zusätzlich `--allow-valid`. Die Befehle arbeiten mit Certbot- und acme.sh-Standardablagen.

### Agenten aus dem AdminUI aktualisieren

Unter **Servermonitor → Server verwalten → Agent aktualisieren** kann ein Administrator eine neuere signierte Agentenversion freigeben. Bestehende Agenten benötigen einmalig das bereitgestellte Installationsskript mit `--upgrade`. Bei der Einrichtung wird der öffentliche Signaturschlüssel auf dem Host hinterlegt. Er bleibt bei späteren Installationen erhalten. Ein Agent ohne diesen Schlüssel meldet weiter Messwerte, erhält aber keine Fernupdates.

Setze für ein Release die Agentenversion in `integrations/monitor-agent/version.txt` hoch und signiere das Paket lokal mit `python3 bin/build-agent-release.py --key /pfad/zum/privaten-rsa-schluessel --output deploy/agent-release.json`. Nur dieses signierte Paket und die Framework-Dateien gehören auf den Webserver. Der Agent akzeptiert die bestätigte neuere Version und einen mit dem eingerichteten Schlüssel gültig signierten Paketinhalt. Das Installationsskript behält Konfiguration und Dienstzustand bei und stellt nach einem Installationsfehler die vorherigen Dateien wieder her.

Module sehen über `FrameworkServices::agentOperations()` die verfügbaren Aktionskennungen und können über `FrameworkServices::monitorJobs()->queue(...)` einen Auftrag für eine registrierte Host-ID anlegen. Ein Auftrag enthält `id` (Server-ID), `kind`, `operation` und `target`. Archivierung und Agentenupdate erwarten zusätzlich `confirmed=1`. Ein Beispiel ist `kind=certificates`, `operation=archive` mit einem vom Zielagenten gemeldeten Archivierungsschlüssel. Neue Module verwenden vorhandene Aktionen oder ergänzen den Framework-Vertrag und einen expliziten Handler im Agenten. Die UI wendet ihre Admin- und CSRF-Prüfungen an. Der Agent nimmt nur die eingebauten Aktionen im lokal erlaubten Zielumfang an.


[Modularer Betrieb und Migration](docs/pruefung-2026-10-24/BETRIEB-AP18-AP27.md) · [Umsetzung und Testbereitstellung](docs/pruefung-2026-10-24/UMSETZUNG-AP18-AP27.md) · [Changelog](CHANGELOG.md)

Lizenz: **Apache License 2.0**, siehe [LICENSE](LICENSE). Es gibt keine vorgegebenen Zugangsdaten. Neue Shops verwenden den geschützten Installationsassistenten unter `/setup.php`; der historische Webinstaller bleibt gesperrt.

## Installation und Upgrade

Für neue Shops: [Geführte Browser-/FTP-Installation](docs/pruefung-2026-10-24/INSTALLATION-SHOP.md). Der [Arbeitsplan AP31–AP46](docs/pruefung-2026-10-24/ARBEITSPLAN-OGP-INSTALLER.md) beschreibt den weiteren Ausbau zu eigenständigen Providermodulen und zum OpenGamePanel-Gameserververkauf. Der Installer erkennt und prüft ISPConfig/OGP; ein geprüftes OGP-Panel ist noch keine automatische Gameserverbereitstellung.

Die verbindliche [Installations- und Betriebsanleitung](docs/pruefung-2026-10-24/BETRIEB-AP10-AP17.md) beschreibt private Konfiguration, Datenbank, Administratoranlage, Mailversand, Webserver und Updates. Für bestehende Installationen zuerst den Abschnitt „Upgrade von 3.2.7“ lesen. Alte Anleitungen zum direkten SQL-Import oder zum Aufruf von `src/install.php`/`src/setup.php` sind überholt.

Voraussetzung ist **PHP 8.3 oder neuer** mit PDO und dem passenden SQL-Treiber, mbstring, SimpleXML, DOM, ctype, tokenizer, OpenSSL, Session und JSON. Aktivierte HTTP-Provider benötigen cURL, ISPConfig SOAP. Der Updater benötigt ZIP und native Datenbankwerkzeuge; SQLite-Rückrollen zusätzlich sqlite3. Composer und Node sind für den Anwendungsbetrieb nicht erforderlich.

Lokal geprüft wurden PHP **8.3.6** und SQLite, MySQL **8.0.46**, MariaDB **10.11.14** sowie PostgreSQL **16.15** mit Neuinstallation und zwei alten Schemaausprägungen, einschließlich nativer Sicherung/Wiederherstellung. Die Testbereitstellung von 3.3.0 ist zusätzlich auf PHP **8.4.27**, Apache und MariaDB **11.8.6** abgenommen. PHP 8.5 steht in der CI-Matrix; ein vollständiger lokaler Lauf unter 8.5 ist nicht belegt. **MongoDB wird ausdrücklich abgewiesen**; alte MongoDB-Dateien sind historische Quellen und nicht im Anwendungspaket.

## Geprüfter Funktionsumfang

- Registrierung mit gehashten Einmaltokens, Bestätigung per POST, erneutem Versand, behandelten Versandfehlern und Passwort-Rücksetzlinks. Keine Benutzerpasswörter per E-Mail und keine automatische Provideranlage bei Registrierung.
- Gemeinsame Sitzungen und Zugriffsschutz für Verwaltung und Kundenportal. Lokale Benutzerverwaltung schützt den letzten aktiven Administrator. Provideraktionen melden Fehler und Teilergebnisse nachvollziehbar.
- Ein verbindliches Schema in `database/schema.json` mit expliziter, wiederholbarer CLI-Migration. Individuelle Daten und Mailvorlagen werden erhalten; alte unbestätigte Links müssen neu angefordert werden.
- API-Modus für Providerzugriffe; Datenbankmodus zeigt gespeicherte Bestände und führt keine Provideroperationen vor. Die Providerverträge sind mit Testadaptern geprüft; echte Provideränderungen wurden nicht ausgeführt.
- Signierte Kern-/Vollupdates mit serverseitigen Aufträgen, CLI-Worker, obligatorischen Sicherungen und kontrolliertem Rückrollen. GitHub-Quell-ZIPs ohne Signatur werden nicht angenommen. Die Produktionsintegration bleibt Bestandteil von AP28–AP30.
- Lokal ausgelieferte Browserbibliotheken mit Lizenz- und Prüfsummenverzeichnis in `deploy/vendor-assets.json`. Desktop, Mobilansicht und Tastaturbedienung der Kernabläufe sind geprüft.

API-Zugangsdaten werden in privater Serverkonfiguration gepflegt; die Oberfläche zeigt deren Metadaten. Die modularen Verträge und der optionale Shop sind in AP18–AP27 implementiert; siehe [Arbeitsplan](docs/pruefung-2026-10-24/ARBEITSPLAN.md) und [Shop-Konzept](docs/pruefung-2026-10-24/MODULARES-SHOPSYSTEM.md).

## Administration, Servermonitor und Zertifikate

Die Administrationsoberfläche unter `src/index.php` enthält die Infrastrukturübersicht, bestehende Ressourcen- und Provider-Funktionen, Servermonitor, Zertifikate und Verwaltung. Die Übersicht fordert Provider-Statistiken im Browser an und lädt sie nicht doppelt beim Seitenaufruf. Die bestehende Schnittstelle für Admin-Aktionen und die URLs für Ressourcen, Module und API-Aufrufe bleiben gültig.

### Linux-Messagent im Servermonitor

Der HTTPS-Endpunkt `src/api/monitor-ingest.php` nimmt Berichte des Linux-Messagenten entgegen und liefert das Checkprofil. Der Endpunkt verwendet einen eigenen Agentenschlüssel pro Server. Das Dashboard liest jeweils den letzten Bericht aus dem privaten Framework-Verzeichnis. Es zeigt den Server als offline an, wenn seit der letzten Meldung mehr als drei Minuten vergangen sind.

Eine durch den PHP-Dienst lesbare Datei `monitor/agents.json` im bestehenden Framework-Privatverzeichnis verwaltet die Freigaben. Beispielstruktur:

```json
{
  "web01": {
    "name": "ISPConfig Webserver",
    "token_sha256": "<SHA-256 des Agentenschlüssels>",
    "disabled": ["redis"]
  }
}
```

Der vorhandene Linux-Messagent benötigt die HTTPS-Basisadresse des Frameworks, den ursprünglichen Schlüssel und `"framework_gateway": true`. Der Modus meldet ausschließlich Messwerte und startet keine Verwaltungsaufträge. Die Konfigurationsdatei und Messberichte bleiben außerhalb des Dokumentenstamms. Einzelne Checks lassen sich im privaten Manifest umschalten.

### CertBot-WebUI

CertBot-WebUI als Dienst mit seinen bestehenden Agenten betreiben. Der Branch `framework/certbot-module` ergänzt dessen Schnittstellen für Inventar, Agentenstatus und Erneuerungsaufträge. In PHP `SMF_CERTBOT_ORIGIN`, `SMF_CERTBOT_INVENTORY_TOKEN` und für Aktionen zusätzlich einen getrennten `SMF_CERTBOT_CONTROL_TOKEN` einrichten. Alternativ sind die entsprechenden `Config::CERTBOT_ORIGIN`, `Config::CERTBOT_INVENTORY_TOKEN` und `Config::CERTBOT_CONTROL_TOKEN` in der privaten Konfiguration möglich. Für eine private CA kann `SMF_CERTBOT_CA_FILE` gesetzt werden. Die Tokens müssen auf beiden Diensten übereinstimmen und dürfen nicht identisch sein.

Die Framework-Ansicht liest per Backend-Verbindung Daten und übergibt Testläufe oder Erneuerungen an die bestehende CertBot-Warteschlange. Im Browser stehen nur die Framework-Sitzung und die dargestellten Ergebnisse zur Verfügung.

## Entwicklung und Nachweise

```bash
python3 tests/run_all.py --report /tmp/smf-regressions.json
```

Benötigt werden PHP mit den Testextensions, Python 3 mit cryptography und Node.js. Der Browserlauf benötigt zusätzlich Playwright; Einzelheiten und native Datenbanktests stehen in der Betriebsanleitung. Die [Umsetzungsübersicht AP10–AP17](docs/pruefung-2026-10-24/UMSETZUNG-AP10-AP17.md) verlinkt die Ergebnisse und bekannten Grenzen. Die GitHub-Actions-Konfiguration ist vorbereitet; ohne Push ist kein entfernter CI-Lauf belegt.

Modulbetrieb, reduzierte Pakete und Bestandsupgrade: [AP31/AP35–AP46](docs/pruefung-2026-10-24/MODULE-AP31-AP46.md). OGP-Erweiterung: [Installation und Grenzen](integrations/ogp/README.md).

### Framework-Monitoring-Agent

Unter **Servermonitor** einen Agenten registrieren und den angezeigten Installationsbefehl auf dem Linux-Server ausführen. Der Befehl lädt das Agentenpaket per HTTPS und richtet den Dienst mit dem Agentenschlüssel ein. Für die manuelle Installation stehen das Skript und die Konfiguration weiterhin zum Download bereit. Der Server benötigt systemd, Python 3 und für den Einzeiler curl.

```sh
sudo sh framework-agent.sh agent.json
sudo sh framework-agent.sh --status
sudo sh framework-agent.sh --remove
```

Der Dienst läuft unter `framework-monitor-agent`. Checks lassen sich je Server in der Oberfläche aktivieren oder deaktivieren. Für geschützte Dienste braucht der Agent passende lokale Leserechte. Zertifikatsprüfung und Erneuerung setzen ein für den Dienst zugängliches Certbot voraus. Für die Erneuerungsaktionen müssen die zulässigen Certbot-Zertifikatsnamen in der lokalen Agentenkonfiguration unter `manage_certificates` eingetragen werden. Die Android-App mit nativen Push-Benachrichtigungen bleibt vorgemerkt.


Unter **Agent auf dem Linux-Server aktualisieren** steht ein Befehl für bestehende Installationen. Dieser übernimmt die vorhandene lokale Konfiguration. Der zusätzliche systemd-Prüfdienst liest die Container am lokalen Docker-Socket, die System- und Benutzer-Crontabs, Cron-Starts im Journal und systemd-Timer. Er schreibt ausgewählte Messwerte lokal, die der unprivilegierte Agent abholt. Cron-Befehlsargumente und Docker-Umgebungsvariablen werden dabei nicht übertragen. Der nächste Cron-Termin wird anhand des sichtbaren Zeitplans berechnet. Historische Cron-Starts sind sichtbar, soweit das Journal sie aufzeichnet.


### Zertifikate archivieren

Im Framework-Modul **Zertifikate** sind unterstützte abgelaufene Einträge eines aktualisierten Linux-Agenten einzeln archivierbar. Die Aktion erfordert eine Bestätigung im AdminUI. Der Agent prüft das Alter und die Identität des Zertifikats erneut. Er blockiert bekannte Dateiverweise in Dienstkonfigurationen sowie acme.sh-Einträge mit hinterlegtem Deployment oder Reload-Befehl. Das Archiv enthält die Betriebskonfiguration und kann deshalb nur von root gelesen werden.

Der abgeschlossene Auftrag zeigt den Archivpfad auf dem Linux-Host. In dessen `manifest.json` stehen der ursprüngliche Speicherort und die relativen Pfade der archivierten Bestandteile. Zur Wiederherstellung die dort genannten Bestandteile unter Beibehaltung der Verzeichnisstruktur als root an ihren jeweiligen Ursprung zurückverschieben. Vorhandene aktive Dateien dürfen dabei nicht überschrieben werden. Die Archivierung umfasst die Standardablagen von Certbot und acme.sh. Das ISPConfig-Systemzertifikat bleibt im Inventar einsehbar.
