from typing import Any

from ..client import Provider, Response


class ISPConfig3(Provider):
    id = "ispconfig"

    def get_client(self, payload: dict[str, Any]) -> Response:
        return self.rpc("client_get", payload)

    def create_client(self, payload: dict[str, Any]) -> Response:
        return self.rpc("client_add", payload)

    def update_client(self, payload: dict[str, Any]) -> Response:
        return self.rpc("client_update", payload)

    def delete_client(self, payload: dict[str, Any]) -> Response:
        return self.rpc("client_delete", payload)

    def get_website(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_get", payload)

    def create_website(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_add", payload)

    def update_website(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_update", payload)

    def delete_website(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_delete", payload)

    def get_database(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_database_get", payload)

    def create_database(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_database_add", payload)

    def update_database(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_database_update", payload)

    def delete_database(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_database_delete", payload)

    def get_mailbox(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_user_get", payload)

    def create_mailbox(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_user_add", payload)

    def update_mailbox(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_user_update", payload)

    def delete_mailbox(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_user_delete", payload)

    def get_dns_zone(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_zone_get", payload)

    def create_dns_zone(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_zone_add", payload)

    def update_dns_zone(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_zone_update", payload)

    def delete_dns_zone(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_zone_delete", payload)

    def get_dns_a_record(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_a_get", payload)

    def create_dns_a_record(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_a_add", payload)

    def update_dns_a_record(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_a_update", payload)

    def delete_dns_a_record(self, payload: dict[str, Any]) -> Response:
        return self.rpc("dns_a_delete", payload)

    def list_websites(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc(
            "sites_web_domain_get",
            payload if payload is not None else {"primary_id": []},
        )

    def list_dns_zones(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc(
            "dns_zone_get",
            payload if payload is not None else {"primary_id": []},
        )

    def update_website_ssl(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_update", payload)

    def get_website_ssl(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_web_domain_get", payload)

    def list_clients(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc("client_get", payload or {"client_id": -1})

    def list_databases(self, payload: dict[str, Any] | None = None) -> Response:
        # WebUI IspconfigWorkspace: non-client entities use primary_id=[] for bulk list.
        return self.rpc(
            "sites_database_get",
            payload if payload is not None else {"primary_id": []},
        )

    def list_mailboxes(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc(
            "mail_user_get",
            payload if payload is not None else {"primary_id": []},
        )

    def get_mail_domain(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_domain_get", payload)

    def create_mail_domain(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_domain_add", payload)

    def update_mail_domain(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_domain_update", payload)

    def delete_mail_domain(self, payload: dict[str, Any]) -> Response:
        return self.rpc("mail_domain_delete", payload)

    def list_mail_domains(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc(
            "mail_domain_get",
            payload if payload is not None else {"primary_id": []},
        )

    def get_cron(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_cron_get", payload)

    def create_cron(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_cron_add", payload)

    def update_cron(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_cron_update", payload)

    def delete_cron(self, payload: dict[str, Any]) -> Response:
        return self.rpc("sites_cron_delete", payload)

    def list_crons(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc(
            "sites_cron_get",
            payload if payload is not None else {"primary_id": []},
        )
