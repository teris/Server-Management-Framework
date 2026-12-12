use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct LetsEncrypt<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for LetsEncrypt<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl LetsEncrypt<'_> {
    pub async fn list_certificates(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/api/public/sentry/inventory", None, query, None)
            .await
    }

    pub async fn certificate_status(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/api/public/sentry/inventory", None, query, None)
            .await
    }

    pub async fn renewal_jobs(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/api/public/sentry/renewal", None, query, None)
            .await
    }

    pub async fn renew_certificate(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/api/public/sentry/renewal",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn list_archived_certificates(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/certificates/archive", None, query, None)
            .await
    }

    pub async fn archive_certificate(&self, name: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/certificates/{}/archive", segment(name)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn delete_certificate(&self, name: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/certificates/{}", segment(name)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn issue_certificate(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/certificates",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn get_certificate(&self, name: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/certificates/{}", segment(name)),
                None,
                query,
                None,
            )
            .await
    }
}
