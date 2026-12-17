from typing import Any

from ..client import Provider, Response


class Nextcloud(Provider):
    id = "nextcloud"

    def status(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/status.php", None, query)

    def server_info(self, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET",
            "/ocs/v2.php/apps/serverinfo/api/v1/info",
            None,
            {"format": "json"} | (query or {}),
        )

    def list_users(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/ocs/v2.php/cloud/users", None, query)

    def get_users(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", f"/ocs/v2.php/cloud/users/{self.segment(id)}", None, query
        )

    def create_users(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/ocs/v2.php/cloud/users", payload, query)

    def update_users(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "PUT", f"/ocs/v2.php/cloud/users/{self.segment(id)}", payload, query
        )

    def delete_users(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "DELETE", f"/ocs/v2.php/cloud/users/{self.segment(id)}", None, query
        )

    def list_groups(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/ocs/v2.php/cloud/groups", None, query)

    def get_groups(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", f"/ocs/v2.php/cloud/groups/{self.segment(id)}", None, query
        )

    def create_groups(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/ocs/v2.php/cloud/groups", payload, query)

    def delete_groups(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "DELETE", f"/ocs/v2.php/cloud/groups/{self.segment(id)}", None, query
        )

    def add_user_to_group(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/ocs/v2.php/cloud/users/{self.segment(id)}/groups", payload, query
        )

    def remove_user_from_group(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/ocs/v2.php/cloud/users/{self.segment(id)}/groups",
            payload,
            query,
        )

    def list_apps(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/ocs/v2.php/cloud/apps", None, query)

    def enable_app(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "POST", f"/ocs/v2.php/cloud/apps/{self.segment(id)}", None, query
        )

    def disable_app(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "DELETE", f"/ocs/v2.php/cloud/apps/{self.segment(id)}", None, query
        )

    def update_groups(
        self, id: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "PUT", f"/ocs/v2.php/cloud/groups/{self.segment(id)}", payload, query
        )

    def get_app(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", f"/ocs/v2.php/cloud/apps/{self.segment(id)}", None, query
        )

    def enable_user(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "PUT", f"/ocs/v2.php/cloud/users/{self.segment(id)}/enable", None, query
        )

    def disable_user(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "PUT", f"/ocs/v2.php/cloud/users/{self.segment(id)}/disable", None, query
        )

    def get_user_groups(self, id: str, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", f"/ocs/v2.php/cloud/users/{self.segment(id)}/groups", None, query
        )

    def get_apps_status(self, query: dict[str, Any] | None = None) -> Response:
        merged = {"filter": ["enabled"]}
        if query:
            merged.update(query)
        return self.request("GET", "/ocs/v2.php/cloud/apps", None, merged)

    def capabilities(self, query: dict[str, Any] | None = None) -> Response:
        merged = {"format": "json"}
        if query:
            merged.update(query)
        return self.request("GET", "/ocs/v2.php/cloud/capabilities", None, merged)
