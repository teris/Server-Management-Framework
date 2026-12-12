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
        try:
            for key, entry in ConfigLoader.enabled(config).items():
                transport = transport_factory(key, entry) if transport_factory else None
                self.providers[key] = CLASSES[key](entry, transport)
        except Exception:
            self.close()
            raise

    @classmethod
    def from_file(cls, path: str | Path) -> "ProviderRegistry":
        return cls(ConfigLoader.read(path))

    def get(self, key: str) -> Provider | None:
        return self.providers.get(key)

    def close(self) -> None:
        for provider in self.providers.values():
            provider.close()

    def __enter__(self) -> Self:
        return self

    def __exit__(self, *_: object) -> None:
        self.close()
