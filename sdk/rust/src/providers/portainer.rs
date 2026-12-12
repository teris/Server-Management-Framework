use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct Portainer<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for Portainer<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl Portainer<'_> {
    pub async fn list_containers(&self, environment: &str, query: Option<&Parameters>) -> Response {
        let mut query = query.cloned().unwrap_or_default();
        query.entry("all").or_insert(serde_json::json!("true"));
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}/docker/containers/json", segment(environment)),
                None,
                Some(&query),
                None,
            )
            .await
    }

    pub async fn get_containers(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/endpoints/{}/docker/containers/{}/json",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_containers(
        &self,
        environment: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/create",
                    segment(environment)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_containers(
        &self,
        environment: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/update",
                    segment(environment),
                    segment(id)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_containers(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/endpoints/{}/docker/containers/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_images(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}/docker/images/json", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_images(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/endpoints/{}/docker/images/{}/json",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_images(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/endpoints/{}/docker/images/create", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn delete_images(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/endpoints/{}/docker/images/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_volumes(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}/docker/volumes", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_volumes(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/endpoints/{}/docker/volumes/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_volumes(
        &self,
        environment: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/endpoints/{}/docker/volumes/create", segment(environment)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_volumes(
        &self,
        environment: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!(
                    "/endpoints/{}/docker/volumes/{}",
                    segment(environment),
                    segment(id)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_volumes(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/endpoints/{}/docker/volumes/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_networks(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}/docker/networks", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_networks(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/endpoints/{}/docker/networks/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_networks(
        &self,
        environment: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/endpoints/{}/docker/networks/create", segment(environment)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_networks(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/endpoints/{}/docker/networks/{}",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn start_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/start",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn stop_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/stop",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn restart_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/restart",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn kill_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/kill",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn pause_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/pause",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn unpause_container(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/containers/{}/unpause",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn container_logs(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/endpoints/{}/docker/containers/{}/logs",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn pull_image(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/endpoints/{}/docker/images/create", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn connect_network(
        &self,
        environment: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/networks/{}/connect",
                    segment(environment),
                    segment(id)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn disconnect_network(
        &self,
        environment: &str,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/networks/{}/disconnect",
                    segment(environment),
                    segment(id)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn version(&self, environment: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}/docker/version", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_environments(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/endpoints", None, query, None).await
    }

    pub async fn get_environments(
        &self,
        environment: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!("/endpoints/{}", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_environments(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/endpoints",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_environments(
        &self,
        environment: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/endpoints/{}", segment(environment)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_environments(
        &self,
        environment: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/endpoints/{}", segment(environment)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_stacks(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/stacks", None, query, None).await
    }

    pub async fn get_stacks(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/stacks/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_stacks(&self, payload: Parameters, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                "/stacks/create/standalone/string",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_stacks(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/stacks/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_stacks(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/stacks/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn redeploy_stack(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/stacks/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn stack_file(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/stacks/{}/file", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn tag_image(
        &self,
        environment: &str,
        id: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/endpoints/{}/docker/images/{}/tag",
                    segment(environment),
                    segment(id)
                ),
                None,
                query,
                None,
            )
            .await
    }
}
