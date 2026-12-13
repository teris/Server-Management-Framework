use super::Provider;
use crate::{
    transport::{segment, Parameters},
    Response,
};
pub struct Proxmox<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for Proxmox<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl Proxmox<'_> {
    pub async fn host_request(&self, action: &str, options: &serde_json::Value) -> Response {
        crate::host::request(action, options).await
    }
    pub async fn list_nodes(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/nodes", None, query, None).await
    }

    pub async fn node_status(&self, node: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/nodes/{}/status", segment(node)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_qemu(&self, node: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/nodes/{}/qemu", segment(node)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_qemu(
        &self,
        node: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/nodes/{}/qemu", segment(node)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn get_qemu(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/nodes/{}/qemu/{}/status/current",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn update_qemu(
        &self,
        node: &str,
        vmid: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/nodes/{}/qemu/{}/config", segment(node), segment(vmid)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_qemu(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/nodes/{}/qemu/{}", segment(node), segment(vmid)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn start_qemu(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/start",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn stop_qemu(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/stop",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn shutdown_qemu(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/shutdown",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn reboot_qemu(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/reboot",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn suspend_qemu(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/suspend",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn resume_qemu(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/qemu/{}/status/resume",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_lxc(&self, node: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/nodes/{}/lxc", segment(node)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_lxc(
        &self,
        node: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/nodes/{}/lxc", segment(node)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn get_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/nodes/{}/lxc/{}/status/current",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn update_lxc(
        &self,
        node: &str,
        vmid: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/nodes/{}/lxc/{}/config", segment(node), segment(vmid)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/nodes/{}/lxc/{}", segment(node), segment(vmid)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn start_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/lxc/{}/status/start",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn stop_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!("/nodes/{}/lxc/{}/status/stop", segment(node), segment(vmid)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn shutdown_lxc(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/lxc/{}/status/shutdown",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn reboot_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/lxc/{}/status/reboot",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn suspend_lxc(
        &self,
        node: &str,
        vmid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/lxc/{}/status/suspend",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn resume_lxc(&self, node: &str, vmid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/nodes/{}/lxc/{}/status/resume",
                    segment(node),
                    segment(vmid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_storage(&self, query: Option<&Parameters>) -> Response {
        self.0.request("GET", "/storage", None, query, None).await
    }

    pub async fn get_storage(&self, storage: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/storage/{}", segment(storage)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_storage(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/storage",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_storage(
        &self,
        storage: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/storage/{}", segment(storage)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_storage(&self, storage: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/storage/{}", segment(storage)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_network(&self, node: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/nodes/{}/network", segment(node)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_network(
        &self,
        node: &str,
        iface: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!("/nodes/{}/network/{}", segment(node), segment(iface)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_network(
        &self,
        node: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/nodes/{}/network", segment(node)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_network(
        &self,
        node: &str,
        iface: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/nodes/{}/network/{}", segment(node), segment(iface)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_network(
        &self,
        node: &str,
        iface: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/nodes/{}/network/{}", segment(node), segment(iface)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_users(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/access/users", None, query, None)
            .await
    }

    pub async fn get_users(&self, userid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/access/users/{}", segment(userid)),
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
                "/access/users",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_users(
        &self,
        userid: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/access/users/{}", segment(userid)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_users(&self, userid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/access/users/{}", segment(userid)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn get_token(
        &self,
        userid: &str,
        tokenid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "GET",
                &format!(
                    "/access/users/{}/token/{}",
                    segment(userid),
                    segment(tokenid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_token(
        &self,
        userid: &str,
        tokenid: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!(
                    "/access/users/{}/token/{}",
                    segment(userid),
                    segment(tokenid)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_token(
        &self,
        userid: &str,
        tokenid: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!(
                    "/access/users/{}/token/{}",
                    segment(userid),
                    segment(tokenid)
                ),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_token(
        &self,
        userid: &str,
        tokenid: &str,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "DELETE",
                &format!(
                    "/access/users/{}/token/{}",
                    segment(userid),
                    segment(tokenid)
                ),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn list_tokens(&self, userid: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/access/users/{}/token", segment(userid)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn backup(
        &self,
        node: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                &format!("/nodes/{}/vzdump", segment(node)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn list_backups(
        &self,
        node: &str,
        storage: &str,
        query: Option<&Parameters>,
    ) -> Response {
        let mut query = query.cloned().unwrap_or_default();
        query
            .entry("content")
            .or_insert(serde_json::json!("backup"));
        self.0
            .request(
                "GET",
                &format!(
                    "/nodes/{}/storage/{}/content",
                    segment(node),
                    segment(storage)
                ),
                None,
                Some(&query),
                None,
            )
            .await
    }

    pub async fn list_backup_jobs(&self, query: Option<&Parameters>) -> Response {
        self.0
            .request("GET", "/cluster/backup", None, query, None)
            .await
    }

    pub async fn get_backup_jobs(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "GET",
                &format!("/cluster/backup/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }

    pub async fn create_backup_jobs(
        &self,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "POST",
                "/cluster/backup",
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn update_backup_jobs(
        &self,
        id: &str,
        payload: Parameters,
        query: Option<&Parameters>,
    ) -> Response {
        self.0
            .request(
                "PUT",
                &format!("/cluster/backup/{}", segment(id)),
                Some(serde_json::Value::Object(payload)),
                query,
                None,
            )
            .await
    }

    pub async fn delete_backup_jobs(&self, id: &str, query: Option<&Parameters>) -> Response {
        self.0
            .request(
                "DELETE",
                &format!("/cluster/backup/{}", segment(id)),
                None,
                query,
                None,
            )
            .await
    }
}
