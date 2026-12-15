from typing import Any

from ..client import Provider, Response


class OVH(Provider):
    id = "ovh"

    def list_vps(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/vps", None, query)

    def get_vps(self, service: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/vps/{self.segment(service)}", None, query)

    def reboot_vps(self, service: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", f"/vps/{self.segment(service)}/reboot", None, query)

    def list_vps_ips(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", f"/vps/{self.segment(service)}/ips", None, query)

    def list_dedicated(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/dedicated/server", None, query)

    def get_dedicated(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/dedicated/server/{self.segment(service)}", None, query
        )

    def get_dedicated_hardware(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/dedicated/server/{self.segment(service)}/specifications/hardware",
            None,
            query,
        )

    def get_dedicated_network(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/dedicated/server/{self.segment(service)}/specifications/network",
            None,
            query,
        )

    def reboot_dedicated(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/dedicated/server/{self.segment(service)}/reboot", None, query
        )

    def list_domains(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/domain", None, query)

    def get_domains(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", f"/domain/{self.segment(service)}", None, query)

    def list_ips(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/ip", None, query)

    def get_ips(self, service: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/ip/{self.segment(service)}", None, query)

    def move_failover_ip(
        self, ip: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", f"/ip/{self.segment(ip)}/move", payload, query)

    def list_virtual_macs(
        self, service: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/dedicated/server/{self.segment(service)}/virtualMac", None, query
        )

    def get_virtual_mac(
        self, service: str, mac: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/dedicated/server/{self.segment(service)}/virtualMac/{self.segment(mac)}",
            None,
            query,
        )

    def list_virtual_mac_addresses(
        self, service: str, mac: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/dedicated/server/{self.segment(service)}/virtualMac/{self.segment(mac)}/virtualAddress",
            None,
            query,
        )

    def create_virtual_mac(
        self, service: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/dedicated/server/{self.segment(service)}/virtualMac",
            payload,
            query,
        )

    def delete_virtual_mac(
        self, service: str, mac: str, ip: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/dedicated/server/{self.segment(service)}/virtualMac/{self.segment(mac)}/virtualAddress/{self.segment(ip)}",
            None,
            query,
        )

    def list_dns_zones(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/domain/zone", None, query)

    def list_dns_records(
        self, zone: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/domain/zone/{self.segment(zone)}/record", None, query
        )

    def get_dns_records(
        self, zone: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/domain/zone/{self.segment(zone)}/record/{self.segment(id)}",
            None,
            query,
        )

    def create_dns_records(
        self, zone: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/domain/zone/{self.segment(zone)}/record", payload, query
        )

    def update_dns_records(
        self,
        zone: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/domain/zone/{self.segment(zone)}/record/{self.segment(id)}",
            payload,
            query,
        )

    def delete_dns_records(
        self, zone: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/domain/zone/{self.segment(zone)}/record/{self.segment(id)}",
            None,
            query,
        )

    def refresh_dns(self, zone: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "POST", f"/domain/zone/{self.segment(zone)}/refresh", None, query
        )
