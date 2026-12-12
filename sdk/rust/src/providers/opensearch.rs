use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct OpenSearch<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for OpenSearch<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl OpenSearch<'_> {
    pub async fn cluster_health(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/_cluster/health", None, query, None)
            .await
    }

    pub async fn nodes(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/_nodes", None, query, None).await
    }

    pub async fn node_stats(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/_nodes/stats", None, query, None)
            .await
    }

    pub async fn list_indices(&self, query: Option<&Parameters>) -> Response {
        let mut query = query.cloned().unwrap_or_default();
        query.entry("format").or_insert(serde_json::json!("json"));
        self.0
            .request("GET", "/_cat/indices", None, Some(&query), None)
            .await
    }

    pub async fn list_aliases(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/_alias", None, query, None).await
    }

    pub async fn list_snapshot_repositories(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/_snapshot", None, query, None).await
    }

    pub async fn get_index(&self, index: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", &format!("/{}", segment(index)), None, query, None)
            .await
    }

    pub async fn create_index(
        &self,
        index: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/{}", segment(index)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_index(
        &self,
        index: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/{}/_settings", segment(index)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_index(&self, index: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request("DELETE", &format!("/{}", segment(index)), None, query, None)
            .await
    }

    pub async fn get_document(
        &self,
        index: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!("/{}/_doc/{}", segment(index), segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn put_document(
        &self,
        index: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/{}/_doc/{}", segment(index), segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_document(
        &self,
        index: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/{}/_update/{}", segment(index), segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_document(
        &self,
        index: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/{}/_doc/{}", segment(index), segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn search(
        &self,
        index: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/{}/_search", segment(index)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_aliases(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/_aliases",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn list_snapshots(&self, repository: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/_snapshot/{}/_all", segment(repository)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_snapshot(
        &self,
        repository: &str,
        snapshot: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/_snapshot/{}/{}", segment(repository), segment(snapshot)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn restore_snapshot(
        &self,
        repository: &str,
        snapshot: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/_snapshot/{}/{}/_restore",
                    segment(repository),
                    segment(snapshot)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_snapshot(
        &self,
        repository: &str,
        snapshot: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/_snapshot/{}/{}", segment(repository), segment(snapshot)),
                None,
                query,
                None,
            )
            .await
    }
}
