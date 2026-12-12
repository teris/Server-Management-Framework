# SMF SDK for Python

Python 3.11+ client for Proxmox VE, ISPConfig 3, Open Game Panel, OVHcloud, OpenSearch, Nextcloud, Docker, Portainer and Certbot.

Install with `python -m pip install .`. Get the shared provider configuration and examples from the [monorepo](https://github.com/teris/Server-Management-Framework).

```python
from smf_sdk import ProviderRegistry

with ProviderRegistry.from_file("config/providers.json") as registry:
    if provider := registry.get("docker"):
        print(provider.request("GET", "/version"))
```

Licensed under Apache-2.0.
