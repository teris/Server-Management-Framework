# __MODULE_LABEL__ (`__MODULE_ID__`)

Scaffold from `webui/bin/create-module.php`. Remove this file or replace with module-specific notes before shipping.

Checklist:

1. `module.json` – `id`, `permission`, optional `provider` / `activation_key`
2. `lang/de.xml` + `lang/en.xml` – same keys (stubs included)
3. Writes: CSRF + confirm + `ActionPolicy` (controller + commented form in `view.php`)
4. Provider enabled in `config/providers.json` when bound
5. Docs DE/EN snippet in `docs/de|en/module-architecture.html` (same change)
6. Optional N12: `settings_panel` / `api_route` — see `docs/de/extensions.html` (no remote download)
7. Parity: `php webui/bin/create-module.php --check-parity`
