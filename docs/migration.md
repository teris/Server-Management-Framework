# Migration von 3.11.6

Der Ausgangsstand `5325a7b` enthielt einen PHP-Monolithen, ergänzende Provider-Adapter sowie Shop-, Datenbank-, Agent- und Deployment-Code. Der neue Einstieg besteht aus dem SDK und `webui/public/index.php`. Der bisherige Checkout bleibt in der Git-Historie verfügbar.

| Bisher | Neu |
| --- | --- |
| `framework.php` und `extensions/provider.proxmox` | API-Token-Authentifizierung sowie Node-, VM- und Container-Routen in `Proxmox` |
| `extensions/provider.ispconfig` und `src/kernel/IspconfigSoapBridge.php` | JSON- und SOAP-Login, Remote-Operationen und Logout in `ISPConfig3` |
| `extensions/provider.ogp/Client.php` und OGP-Methoden im Monolithen | OGP `token/create`/`token/test` mit Benutzer/Passwort, optional statisches Token, Spielaktionen und Bridge-Pfade in `OpenGamePanel` |
| `extensions/provider.ovh/Adapter.php` | Regionale Basis-URL, Serverzeit, Signatur und DNS-Operationen in `OVH` |
| `src/core/PortainerInventory.php` und `PortainerUpdates.php` | Environment- und Docker-Proxy-Routen, Image-Pull und Stack-Update in `Portainer` |
| `src/core/CertbotDashboard.php` | Sentry-Inventar, Erneuerungsaufträge und lokale Certbot-Operationen in `LetsEncrypt` |
| `deploy/package-files.json` und Root-Installer | Native Paketmetadaten je SDK und Start aus `webui/public/` |
| `config/config.inc.php` und Provider-Einstellungen in Datenbanktabellen | Gemeinsames `config/providers.json` mit Provider-Toggles |

Exportiere und sichere vor einem Produktionsumstieg die alte Konfiguration und die benötigten Betriebsdaten. Setze Provider-Basis-URLs, API-Zugänge und TLS-Einstellungen in der neuen Vorlage. Erzeuge WebUI-Konten mit dem [neuen Setup](webui.md). Migriere Aufrufer von den bisherigen Monolith-Klassen auf die Fachmethoden und prüfe das vereinheitlichte Resultat. Shop- und Datenbankdaten, alte Rollen, Shop-Workflows sowie Agent- und OGP-Bridge-Dienste erfordern eine separate Migration oder Installation.
