use super::Provider;
use crate::{transport::Parameters, Response};
pub struct ISPConfig3<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for ISPConfig3<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl ISPConfig3<'_> {
    pub async fn get_client(&self, payload: Parameters) -> Response {
        self.0.rpc("client_get", payload).await
    }

    pub async fn create_client(&self, payload: Parameters) -> Response {
        self.0.rpc("client_add", payload).await
    }

    pub async fn update_client(&self, payload: Parameters) -> Response {
        self.0.rpc("client_update", payload).await
    }

    pub async fn delete_client(&self, payload: Parameters) -> Response {
        self.0.rpc("client_delete", payload).await
    }

    pub async fn get_website(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_get", payload).await
    }

    pub async fn create_website(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_add", payload).await
    }

    pub async fn update_website(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_update", payload).await
    }

    pub async fn delete_website(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_delete", payload).await
    }

    pub async fn get_database(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_database_get", payload).await
    }

    pub async fn create_database(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_database_add", payload).await
    }

    pub async fn update_database(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_database_update", payload).await
    }

    pub async fn delete_database(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_database_delete", payload).await
    }

    pub async fn get_mailbox(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_user_get", payload).await
    }

    pub async fn create_mailbox(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_user_add", payload).await
    }

    pub async fn update_mailbox(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_user_update", payload).await
    }

    pub async fn delete_mailbox(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_user_delete", payload).await
    }

    pub async fn get_dns_zone(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_zone_get", payload).await
    }

    pub async fn create_dns_zone(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_zone_add", payload).await
    }

    pub async fn update_dns_zone(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_zone_update", payload).await
    }

    pub async fn delete_dns_zone(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_zone_delete", payload).await
    }

    pub async fn get_dns_a_record(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_a_get", payload).await
    }

    pub async fn create_dns_a_record(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_a_add", payload).await
    }

    pub async fn update_dns_a_record(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_a_update", payload).await
    }

    pub async fn delete_dns_a_record(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_a_delete", payload).await
    }

    pub async fn list_websites(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_get", payload).await
    }

    pub async fn list_dns_zones(&self, payload: Parameters) -> Response {
        self.0.rpc("dns_zone_get", payload).await
    }

    pub async fn update_website_ssl(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_update", payload).await
    }

    pub async fn get_website_ssl(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_web_domain_get", payload).await
    }

    pub async fn list_clients(&self, payload: Parameters) -> Response {
        let body = if payload.is_empty() {
            Parameters::from_iter([("client_id".into(), serde_json::json!(-1))])
        } else {
            payload
        };
        self.0.rpc("client_get", body).await
    }

    pub async fn list_databases(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_database_get", payload).await
    }

    pub async fn list_mailboxes(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_user_get", payload).await
    }

    pub async fn get_mail_domain(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_domain_get", payload).await
    }

    pub async fn create_mail_domain(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_domain_add", payload).await
    }

    pub async fn update_mail_domain(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_domain_update", payload).await
    }

    pub async fn delete_mail_domain(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_domain_delete", payload).await
    }

    pub async fn list_mail_domains(&self, payload: Parameters) -> Response {
        self.0.rpc("mail_domain_get", payload).await
    }

    pub async fn get_cron(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_cron_get", payload).await
    }

    pub async fn create_cron(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_cron_add", payload).await
    }

    pub async fn update_cron(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_cron_update", payload).await
    }

    pub async fn delete_cron(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_cron_delete", payload).await
    }

    pub async fn list_crons(&self, payload: Parameters) -> Response {
        self.0.rpc("sites_cron_get", payload).await
    }
}
