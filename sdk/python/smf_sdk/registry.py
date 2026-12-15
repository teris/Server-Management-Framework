from collections.abc import Callable
from pathlib import Path
from typing import Any, Self

import httpx

from .client import ConfigLoader, Provider
from .providers import (
    OVH,
    Docker,
    ISPConfig3,
    LetsEncrypt,
    Nextcloud,
    OpenGamePanel,
    OpenSearch,
    Portainer,
    Proxmox,
)

CLASSES: dict[str, type[Provider]] = {
    cls.id: cls
    for cls in (
        Proxmox,
        ISPConfig3,
        OpenGamePanel,
        OVH,
        OpenSearch,
        Nextcloud,
        Docker,
        Portainer,
        LetsEncrypt,
    )
}


class ProviderRegistry:
    def __init__(
        self,
        config: dict[str, Any],
        transport_factory: Callable[[str, dict[str, Any]], httpx.BaseTransport]
        | None = None,
    ) -> None:
        self.providers: dict[str, Provider] = {}
        self.meta: dict[str, dict[str, str]] = {}
        try:
            for key, entry in ConfigLoader.enabled(config).items():
                provider_type = str(
                    entry.get("_provider_type") or ConfigLoader.provider_type(key)
                )
                instance = str(
                    entry.get("_instance_id") or ConfigLoader.instance_id(key)
                )
                self.meta[key] = {
                    "type": provider_type,
                    "instance": instance,
                    "display_name": str(
                        entry.get("display_name")
                        or ConfigLoader.default_display_name(provider_type)
                    ),
                }
                transport = transport_factory(key, entry) if transport_factory else None
                self.providers[key] = CLASSES[provider_type](entry, transport)
        except Exception:
            self.close()
            raise

    @classmethod
    def from_file(cls, path: str | Path) -> "ProviderRegistry":
        return cls(ConfigLoader.read(path))

    def get(self, key: str, instance: str | None = None) -> Provider | None:
        if instance:
            return self.providers.get(ConfigLoader.runtime_key(key, instance))
        if key in self.providers:
            return self.providers[key]
        if key not in CLASSES:
            return None
        preferred = ConfigLoader.runtime_key(key, "default")
        if preferred in self.providers:
            return self.providers[preferred]
        for runtime_key, provider in self.providers.items():
            if ConfigLoader.provider_type(runtime_key) == key:
                return provider
        return None

    def by_type(self, provider_type: str) -> dict[str, Provider]:
        return {
            key: provider
            for key, provider in self.providers.items()
            if ConfigLoader.provider_type(key) == provider_type
        }

    def all(self) -> dict[str, Provider]:
        return dict(self.providers)

    def close(self) -> None:
        for provider in self.providers.values():
            provider.close()

    def __enter__(self) -> Self:
        return self

    def __exit__(self, *_: object) -> None:
        self.close()
