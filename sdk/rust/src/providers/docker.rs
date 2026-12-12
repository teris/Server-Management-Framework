use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct Docker<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for Docker<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl Docker<'_> {
    pub async fn list_containers(&self, query: Option<&Parameters>) -> Response {
        let mut query = query.cloned().unwrap_or_default();
        query.entry("all").or_insert(serde_json::json!("true"));
        self.0
            .request("GET", "/containers/json", None, Some(&query), None)
            .await
    }

    pub async fn get_containers(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/containers/{}/json", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_containers(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/containers/create",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_containers(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/update", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_containers(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/containers/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_images(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/images/json", None, query, None)
            .await
    }

    pub async fn get_images(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/images/{}/json", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_images(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("POST", "/images/create", None, query, None)
            .await
    }

    pub async fn delete_images(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/images/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_volumes(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/volumes", None, query, None).await
    }

    pub async fn get_volumes(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/volumes/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_volumes(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/volumes/create",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_volumes(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/volumes/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_volumes(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/volumes/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_networks(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/networks", None, query, None).await
    }

    pub async fn get_networks(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/networks/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_networks(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/networks/create",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_networks(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/networks/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn start_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/start", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn stop_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/stop", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn restart_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/restart", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn kill_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/kill", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn pause_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/pause", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn unpause_container(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/containers/{}/unpause", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn container_logs(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/containers/{}/logs", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn pull_image(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("POST", "/images/create", None, query, None)
            .await
    }

    pub async fn connect_network(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/networks/{}/connect", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn disconnect_network(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/networks/{}/disconnect", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn version(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/version", None, query, None).await
    }

    pub async fn tag_image(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/images/{}/tag", segment(id)),
                None,
                query,
                None,
            )
            .await
    }
}
