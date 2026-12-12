from typing import Any

from ..client import Provider, Response


class Docker(Provider):
    id = "docker"

    def list_containers(self, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", "/containers/json", None, {"all": "true"} | (query or {})
        )

    def get_containers(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/containers/{self.segment(id)}/json", None, query)

    def create_containers(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/containers/create", payload, query)

    def update_containers(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/containers/{self.segment(id)}/update", payload, query
        )

    def delete_containers(
        self, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("DELETE", f"/containers/{self.segment(id)}", None, query)

    def list_images(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/images/json", None, query)

    def get_images(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/images/{self.segment(id)}/json", None, query)

    def create_images(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", "/images/create", None, query)

    def delete_images(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("DELETE", f"/images/{self.segment(id)}", None, query)

    def list_volumes(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/volumes", None, query)

    def get_volumes(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/volumes/{self.segment(id)}", None, query)

    def create_volumes(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/volumes/create", payload, query)

    def update_volumes(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/volumes/{self.segment(id)}", payload, query)

    def delete_volumes(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("DELETE", f"/volumes/{self.segment(id)}", None, query)

    def list_networks(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/networks", None, query)

    def get_networks(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/networks/{self.segment(id)}", None, query)

    def create_networks(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/networks/create", payload, query)

    def delete_networks(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("DELETE", f"/networks/{self.segment(id)}", None, query)

    def start_container(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "POST", f"/containers/{self.segment(id)}/start", None, query
        )

    def stop_container(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", f"/containers/{self.segment(id)}/stop", None, query)

    def restart_container(
        self, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/containers/{self.segment(id)}/restart", None, query
        )

    def kill_container(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", f"/containers/{self.segment(id)}/kill", None, query)

    def pause_container(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "POST", f"/containers/{self.segment(id)}/pause", None, query
        )

    def unpause_container(
        self, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/containers/{self.segment(id)}/unpause", None, query
        )

    def container_logs(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/containers/{self.segment(id)}/logs", None, query)

    def pull_image(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", "/images/create", None, query)

    def connect_network(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/networks/{self.segment(id)}/connect", payload, query
        )

    def disconnect_network(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/networks/{self.segment(id)}/disconnect", payload, query
        )

    def version(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/version", None, query)

    def tag_image(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("POST", f"/images/{self.segment(id)}/tag", None, query)
