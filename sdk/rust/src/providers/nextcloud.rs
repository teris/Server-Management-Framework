use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct Nextcloud<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for Nextcloud<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl Nextcloud<'_> {
    pub async fn status(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/status.php", None, query, None)
            .await
    }

    pub async fn server_info(&self, query: Option<&Parameters>) -> Response {
        let mut query = query.cloned().unwrap_or_default();
        query.entry("format").or_insert(serde_json::json!("json"));
        self.0
            .request(
                "GET",
                "/ocs/v2.php/apps/serverinfo/api/v1/info",
                None,
                Some(&query),
                None,
            )
            .await
    }

    pub async fn list_users(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/ocs/v2.php/cloud/users", None, query, None)
            .await
    }

    pub async fn get_users(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/ocs/v2.php/cloud/users/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_users(&self, payload: Parameters, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                "/ocs/v2.php/cloud/users",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_users(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/ocs/v2.php/cloud/users/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_users(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/ocs/v2.php/cloud/users/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_groups(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/ocs/v2.php/cloud/groups", None, query, None)
            .await
    }

    pub async fn get_groups(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/ocs/v2.php/cloud/groups/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_groups(&self, payload: Parameters, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                "/ocs/v2.php/cloud/groups",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_groups(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/ocs/v2.php/cloud/groups/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn add_user_to_group(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/ocs/v2.php/cloud/users/{}/groups", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn remove_user_from_group(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/ocs/v2.php/cloud/users/{}/groups", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn list_apps(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/ocs/v2.php/cloud/apps", None, query, None)
            .await
    }

    pub async fn enable_app(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/ocs/v2.php/cloud/apps/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn disable_app(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/ocs/v2.php/cloud/apps/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn update_groups(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/ocs/v2.php/cloud/groups/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn get_app(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/ocs/v2.php/cloud/apps/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn enable_user(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/ocs/v2.php/cloud/users/{}/enable", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn disable_user(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/ocs/v2.php/cloud/users/{}/disable", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_user_groups(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/ocs/v2.php/cloud/users/{}/groups", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_apps_status(&self, query: Option<&Parameters>) -> Response {
        let mut defaults = Parameters::from_iter([(
            "filter".into(),
            serde_json::json!(["enabled"]),
        )]);
        if let Some(extra) = query {
            for (key, value) in extra {
                defaults.insert(key.clone(), value.clone());
            }
        }
        self.0
            .request("GET", "/ocs/v2.php/cloud/apps", None, Some(&defaults), None)
            .await
    }

    pub async fn capabilities(&self, query: Option<&Parameters>) -> Response {
        let mut defaults =
            Parameters::from_iter([("format".into(), serde_json::json!("json"))]);
        if let Some(extra) = query {
            for (key, value) in extra {
                defaults.insert(key.clone(), value.clone());
            }
        }
        self.0
            .request(
                "GET",
                "/ocs/v2.php/cloud/capabilities",
                None,
                Some(&defaults),
                None,
            )
            .await
    }
}
