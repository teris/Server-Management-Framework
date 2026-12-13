from typing import Any

from ..client import Provider, Response


class Proxmox(Provider):
    id = "proxmox"

    def host_request(self, action: str, options: dict[str, Any]) -> Response:
        from ..host import host_request

        return Response(**host_request(action, options))

    def list_nodes(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/nodes", None, query)

    def node_status(self, node: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/nodes/{self.segment(node)}/status", None, query)

    def list_qemu(self, node: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/nodes/{self.segment(node)}/qemu", None, query)

    def create_qemu(
        self, node: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", f"/nodes/{self.segment(node)}/qemu", payload, query)

    def get_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/current",
            None,
            query,
        )

    def update_qemu(
        self,
        node: str,
        vmid: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/config",
            payload,
            query,
        )

    def delete_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}",
            None,
            query,
        )

    def start_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/start",
            None,
            query,
        )

    def stop_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/stop",
            None,
            query,
        )

    def shutdown_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/shutdown",
            None,
            query,
        )

    def reboot_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/reboot",
            None,
            query,
        )

    def suspend_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/suspend",
            None,
            query,
        )

    def resume_qemu(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/qemu/{self.segment(vmid)}/status/resume",
            None,
            query,
        )

    def list_lxc(self, node: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/nodes/{self.segment(node)}/lxc", None, query)

    def create_lxc(
        self, node: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", f"/nodes/{self.segment(node)}/lxc", payload, query)

    def get_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/current",
            None,
            query,
        )

    def update_lxc(
        self,
        node: str,
        vmid: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/config",
            payload,
            query,
        )

    def delete_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}",
            None,
            query,
        )

    def start_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/start",
            None,
            query,
        )

    def stop_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/stop",
            None,
            query,
        )

    def shutdown_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/shutdown",
            None,
            query,
        )

    def reboot_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/reboot",
            None,
            query,
        )

    def suspend_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/suspend",
            None,
            query,
        )

    def resume_lxc(
        self, node: str, vmid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/nodes/{self.segment(node)}/lxc/{self.segment(vmid)}/status/resume",
            None,
            query,
        )

    def list_storage(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/storage", None, query)

    def get_storage(
        self, storage: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", f"/storage/{self.segment(storage)}", None, query)

    def create_storage(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/storage", payload, query)

    def update_storage(
        self, storage: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/storage/{self.segment(storage)}", payload, query)

    def delete_storage(
        self, storage: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("DELETE", f"/storage/{self.segment(storage)}", None, query)

    def list_network(self, node: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/nodes/{self.segment(node)}/network", None, query)

    def get_network(
        self, node: str, iface: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/nodes/{self.segment(node)}/network/{self.segment(iface)}",
            None,
            query,
        )

    def create_network(
        self, node: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/nodes/{self.segment(node)}/network", payload, query
        )

    def update_network(
        self,
        node: str,
        iface: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/nodes/{self.segment(node)}/network/{self.segment(iface)}",
            payload,
            query,
        )

    def delete_network(
        self, node: str, iface: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/nodes/{self.segment(node)}/network/{self.segment(iface)}",
            None,
            query,
        )

    def list_users(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/access/users", None, query)

    def get_users(self, userid: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/access/users/{self.segment(userid)}", None, query)

    def create_users(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/access/users", payload, query)

    def update_users(
        self, userid: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "PUT", f"/access/users/{self.segment(userid)}", payload, query
        )

    def delete_users(
        self, userid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE", f"/access/users/{self.segment(userid)}", None, query
        )

    def get_token(
        self, userid: str, tokenid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/access/users/{self.segment(userid)}/token/{self.segment(tokenid)}",
            None,
            query,
        )

    def create_token(
        self,
        userid: str,
        tokenid: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/access/users/{self.segment(userid)}/token/{self.segment(tokenid)}",
            payload,
            query,
        )

    def update_token(
        self,
        userid: str,
        tokenid: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/access/users/{self.segment(userid)}/token/{self.segment(tokenid)}",
            payload,
            query,
        )

    def delete_token(
        self, userid: str, tokenid: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/access/users/{self.segment(userid)}/token/{self.segment(tokenid)}",
            None,
            query,
        )

    def list_tokens(self, userid: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", f"/access/users/{self.segment(userid)}/token", None, query
        )

    def backup(
        self, node: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/nodes/{self.segment(node)}/vzdump", payload, query
        )

    def list_backups(
        self, node: str, storage: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/nodes/{self.segment(node)}/storage/{self.segment(storage)}/content",
            None,
            {"content": "backup"} | (query or {}),
        )

    def list_backup_jobs(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/cluster/backup", None, query)

    def get_backup_jobs(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/cluster/backup/{self.segment(id)}", None, query)

    def create_backup_jobs(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/cluster/backup", payload, query)

    def update_backup_jobs(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "PUT", f"/cluster/backup/{self.segment(id)}", payload, query
        )

    def delete_backup_jobs(
        self, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE", f"/cluster/backup/{self.segment(id)}", None, query
        )
