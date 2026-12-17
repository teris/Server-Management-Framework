# __MODULE_LABEL__ (`__MODULE_ID__`)

Scaffold from `webui/bin/create-module.php`. Remove this file or replace with module-specific notes before shipping.

Checklist:

1. `module.json` – `id`, `permission`, optional `provider` / `activation_key`
2. `lang/de.xml` + `lang/en.xml` – same keys
3. Writes: CSRF + confirm + `ActionPolicy` (see `controller.php` comments)
4. Provider enabled in `config/providers.json` when bound
5. Docs DE/EN if user-facing
