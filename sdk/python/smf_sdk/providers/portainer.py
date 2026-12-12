from typing import Any

from ..client import Provider, Response


class Portainer(Provider):
    id = "portainer"

    def list_containers(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/containers/json",
            None,
            {"all": "true"} | (query or {}),
        )

    def get_containers(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/json",
            None,
            query,
        )

    def create_containers(
        self,
        environment: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/create",
            payload,
            query,
        )

    def update_containers(
        self,
        environment: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/update",
            payload,
            query,
        )

    def delete_containers(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}",
            None,
            query,
        )

    def list_images(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/images/json",
            None,
            query,
        )

    def get_images(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/images/{self.segment(id)}/json",
            None,
            query,
        )

    def create_images(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/images/create",
            None,
            query,
        )

    def delete_images(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/endpoints/{self.segment(environment)}/docker/images/{self.segment(id)}",
            None,
            query,
        )

    def list_volumes(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/endpoints/{self.segment(environment)}/docker/volumes", None, query
        )

    def get_volumes(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/volumes/{self.segment(id)}",
            None,
            query,
        )

    def create_volumes(
        self,
        environment: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/volumes/create",
            payload,
            query,
        )

    def update_volumes(
        self,
        environment: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/endpoints/{self.segment(environment)}/docker/volumes/{self.segment(id)}",
            payload,
            query,
        )

    def delete_volumes(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/endpoints/{self.segment(environment)}/docker/volumes/{self.segment(id)}",
            None,
            query,
        )

    def list_networks(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/networks",
            None,
            query,
        )

    def get_networks(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/networks/{self.segment(id)}",
            None,
            query,
        )

    def create_networks(
        self,
        environment: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/networks/create",
            payload,
            query,
        )

    def delete_networks(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/endpoints/{self.segment(environment)}/docker/networks/{self.segment(id)}",
            None,
            query,
        )

    def start_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/start",
            None,
            query,
        )

    def stop_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/stop",
            None,
            query,
        )

    def restart_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/restart",
            None,
            query,
        )

    def kill_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/kill",
            None,
            query,
        )

    def pause_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/pause",
            None,
            query,
        )

    def unpause_container(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/unpause",
            None,
            query,
        )

    def container_logs(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET",
            f"/endpoints/{self.segment(environment)}/docker/containers/{self.segment(id)}/logs",
            None,
            query,
        )

    def pull_image(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/images/create",
            None,
            query,
        )

    def connect_network(
        self,
        environment: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/networks/{self.segment(id)}/connect",
            payload,
            query,
        )

    def disconnect_network(
        self,
        environment: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/networks/{self.segment(id)}/disconnect",
            payload,
            query,
        )

    def version(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/endpoints/{self.segment(environment)}/docker/version", None, query
        )

    def list_environments(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/endpoints", None, query)

    def get_environments(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/endpoints/{self.segment(environment)}", None, query
        )

    def create_environments(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/endpoints", payload, query)

    def update_environments(
        self,
        environment: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT", f"/endpoints/{self.segment(environment)}", payload, query
        )

    def delete_environments(
        self, environment: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE", f"/endpoints/{self.segment(environment)}", None, query
        )

    def list_stacks(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/stacks", None, query)

    def get_stacks(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/stacks/{self.segment(id)}", None, query)

    def create_stacks(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/stacks/create/standalone/string", payload, query)

    def update_stacks(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/stacks/{self.segment(id)}", payload, query)

    def delete_stacks(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("DELETE", f"/stacks/{self.segment(id)}", None, query)

    def redeploy_stack(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/stacks/{self.segment(id)}", payload, query)

    def stack_file(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/stacks/{self.segment(id)}/file", None, query)

    def tag_image(
        self, environment: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST",
            f"/endpoints/{self.segment(environment)}/docker/images/{self.segment(id)}/tag",
            None,
            query,
        )
