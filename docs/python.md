# Python-SDK

Interactive API reference (all provider methods, classes, raw `request`): [Swagger SDK](en/swagger-sdk.html) · Spec [`openapi-sdk-v1.yaml`](openapi-sdk-v1.yaml). Catalog: [`sdk/spec/operations.json`](../sdk/spec/operations.json).


Installiere das Paket aus dem Monorepo mit `python -m pip install ./sdk/python`. Die Bibliothek typisiert Konfiguration, Registry, Provider und Response und verwendet synchrones HTTPX. Eine Registry lässt sich per Context Manager schließen.

```python
from smf_sdk import ProviderRegistry
from smf_sdk.providers import OpenSearch

with ProviderRegistry.from_file("config/providers.json") as registry:
    provider = registry.get("opensearch")
    if isinstance(provider, OpenSearch):
        print(provider.cluster_health().data)
        result = provider.request(
            "POST", "/example/_search",
            {"query": {"match_all": {}}},
            {"size": 5},
        )
        print(result.status_code, result.success)
```

Beim direkten Erstellen einer Providerklasse kann ein `httpx.BaseTransport` übergeben werden. Für Tests bietet HTTPX `MockTransport`. `pip install -e './sdk/python[dev]'` installiert zusätzlich die lokalen Prüfwerkzeuge. [Provider-Verträge](providers.md)
