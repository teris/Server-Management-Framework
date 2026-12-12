from typing import Any

from ..client import Provider, Response


class OpenSearch(Provider):
    id = "opensearch"

    def cluster_health(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/_cluster/health", None, query)

    def nodes(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/_nodes", None, query)

    def node_stats(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/_nodes/stats", None, query)

    def list_indices(self, query: dict[str, Any] | None = None) -> Response:
        return self.request(
            "GET", "/_cat/indices", None, {"format": "json"} | (query or {})
        )

    def list_aliases(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/_alias", None, query)

    def list_snapshot_repositories(
        self, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", "/_snapshot", None, query)

    def get_index(self, index: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", f"/{self.segment(index)}", None, query)

    def create_index(
        self, index: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/{self.segment(index)}", payload, query)

    def update_index(
        self, index: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("PUT", f"/{self.segment(index)}/_settings", payload, query)

    def delete_index(self, index: str, query: dict[str, Any] | None = None) -> Response:
        return self.request("DELETE", f"/{self.segment(index)}", None, query)

    def get_document(
        self, index: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/{self.segment(index)}/_doc/{self.segment(id)}", None, query
        )

    def put_document(
        self,
        index: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT", f"/{self.segment(index)}/_doc/{self.segment(id)}", payload, query
        )

    def update_document(
        self,
        index: str,
        id: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST", f"/{self.segment(index)}/_update/{self.segment(id)}", payload, query
        )

    def delete_document(
        self, index: str, id: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE", f"/{self.segment(index)}/_doc/{self.segment(id)}", None, query
        )

    def search(
        self, index: str, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", f"/{self.segment(index)}/_search", payload, query)

    def update_aliases(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/_aliases", payload, query)

    def list_snapshots(
        self, repository: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "GET", f"/_snapshot/{self.segment(repository)}/_all", None, query
        )

    def create_snapshot(
        self,
        repository: str,
        snapshot: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "PUT",
            f"/_snapshot/{self.segment(repository)}/{self.segment(snapshot)}",
            payload,
            query,
        )

    def restore_snapshot(
        self,
        repository: str,
        snapshot: str,
        payload: dict[str, Any],
        query: dict[str, Any] | None = None,
    ) -> Response:
        return self.request(
            "POST",
            f"/_snapshot/{self.segment(repository)}/{self.segment(snapshot)}/_restore",
            payload,
            query,
        )

    def delete_snapshot(
        self, repository: str, snapshot: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE",
            f"/_snapshot/{self.segment(repository)}/{self.segment(snapshot)}",
            None,
            query,
        )
