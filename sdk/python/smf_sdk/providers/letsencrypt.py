from typing import Any

from ..client import Provider, Response


class LetsEncrypt(Provider):
    id = "letsencrypt"

    def list_certificates(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/api/public/sentry/inventory", None, query)

    def certificate_status(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/api/public/sentry/inventory", None, query)

    def renewal_jobs(self, query: dict[str, Any] | None = None) -> Response:
        return self.request("GET", "/api/public/sentry/renewal", None, query)

    def renew_certificate(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/api/public/sentry/renewal", payload, query)

    def list_archived_certificates(
        self, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", "/certificates/archive", None, query)

    def archive_certificate(
        self, name: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "POST", f"/certificates/{self.segment(name)}/archive", None, query
        )

    def delete_certificate(
        self, name: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request(
            "DELETE", f"/certificates/{self.segment(name)}", None, query
        )

    def issue_certificate(
        self, payload: dict[str, Any], query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("POST", "/certificates", payload, query)

    def get_certificate(
        self, name: str, query: dict[str, Any] | None = None
    ) -> Response:
        return self.request("GET", f"/certificates/{self.segment(name)}", None, query)
