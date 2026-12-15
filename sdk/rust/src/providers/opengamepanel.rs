use super::Provider;
use crate::{transport::Parameters, Response};
use serde_json::{json, Value};
pub struct OpenGamePanel<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for OpenGamePanel<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl OpenGamePanel<'_> {
    pub async fn create_token(&self) -> Response {
        self.0.rpc("token/create", Parameters::new()).await
    }

    pub async fn test_token(&self) -> Response {
        self.0.rpc("token/test", Parameters::new()).await
    }

    pub async fn list_agents(&self) -> Response {
        self.0.rpc("server/list", Parameters::new()).await
    }

    pub async fn agent_status(&self, payload: Parameters) -> Response {
        self.0.rpc("server/status", payload).await
    }

    pub async fn list_agent_ips(&self, payload: Parameters) -> Response {
        self.0.rpc("server/list_ips", payload).await
    }

    pub async fn create_agent(&self, payload: Parameters) -> Response {
        self.0.rpc("server/create", payload).await
    }

    pub async fn remove_agent(&self, payload: Parameters) -> Response {
        self.0.rpc("server/remove", payload).await
    }

    pub async fn restart_agent(&self, payload: Parameters) -> Response {
        self.0.rpc("server/restart", payload).await
    }

    pub async fn add_agent_ip(&self, payload: Parameters) -> Response {
        self.0.rpc("server/add_ip", payload).await
    }

    pub async fn remove_agent_ip(&self, payload: Parameters) -> Response {
        self.0.rpc("server/remove_ip", payload).await
    }

    pub async fn edit_agent_ip(&self, payload: Parameters) -> Response {
        self.0.rpc("server/edit_ip", payload).await
    }

    pub async fn list_games(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/list_games", payload).await
    }

    pub async fn list_game_servers(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/list_servers", payload).await
    }

    pub async fn create_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/create", payload).await
    }

    pub async fn clone_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/clone", payload).await
    }

    pub async fn set_game_server_expiration(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/set_expiration", payload).await
    }

    pub async fn start_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("gamemanager/start", payload).await
    }

    pub async fn stop_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("gamemanager/stop", payload).await
    }

    pub async fn restart_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("gamemanager/restart", payload).await
    }

    pub async fn install_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("gamemanager/update", payload).await
    }

    pub async fn send_rcon(&self, payload: Parameters) -> Response {
        self.0.rpc("gamemanager/rcon", payload).await
    }

    pub async fn list_addons(&self) -> Response {
        self.0.rpc("addonsmanager/list", Parameters::new()).await
    }

    pub async fn install_addon(&self, payload: Parameters) -> Response {
        self.0.rpc("addonsmanager/install", payload).await
    }

    pub async fn list_users(&self) -> Response {
        self.0.rpc("user_admin/list", Parameters::new()).await
    }

    pub async fn get_user(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/get", payload).await
    }

    pub async fn list_user_assignments(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/list_assigned", payload).await
    }

    pub async fn create_user(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/create", payload).await
    }

    pub async fn remove_user(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/remove", payload).await
    }

    pub async fn set_user_expiration(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/set_expiration", payload).await
    }

    pub async fn assign_user(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/assign", payload).await
    }

    pub async fn remove_user_assignment(&self, payload: Parameters) -> Response {
        self.0.rpc("user_admin/remove_assign", payload).await
    }

    pub async fn list_files(&self, payload: Parameters) -> Response {
        self.0.rpc("litefm/list", payload).await
    }

    pub async fn get_file(&self, payload: Parameters) -> Response {
        self.0.rpc("litefm/get", payload).await
    }

    pub async fn save_file(&self, payload: Parameters) -> Response {
        self.0.rpc("litefm/save", payload).await
    }

    pub async fn remove_file(&self, payload: Parameters) -> Response {
        self.0.rpc("litefm/remove", payload).await
    }

    pub async fn install_steam_workshop(&self, payload: Parameters) -> Response {
        self.0.rpc("steam_workshop/install", payload).await
    }

    pub async fn get_setting(&self, payload: Parameters) -> Response {
        self.0.rpc("setting/get", payload).await
    }

    pub async fn game_server_status(&self, payload: Parameters) -> Response {
        let bridge = self
            .0
            .config
            .auth
            .get("bridge_key")
            .map(|v| !v.is_empty())
            .unwrap_or(false);
        if bridge {
            return self.0.rpc("bridge/status", payload).await;
        }
        let listed = self.list_game_servers(Parameters::new()).await;
        if !listed.success {
            return listed;
        }
        let rows = match &listed.data {
            Value::Object(map) => map
                .get("servers")
                .and_then(|v| v.as_array())
                .cloned()
                .unwrap_or_default(),
            Value::Array(items) => items.clone(),
            _ => vec![],
        };
        let home_id = payload
            .get("home_id")
            .and_then(|v| v.as_str())
            .unwrap_or("")
            .to_string();
        let ip = payload
            .get("ip")
            .and_then(|v| v.as_str())
            .unwrap_or("")
            .to_string();
        let port = payload
            .get("port")
            .and_then(|v| v.as_str())
            .unwrap_or("")
            .to_string();
        let mut matched = None;
        for row in rows {
            let Some(obj) = row.as_object() else {
                continue;
            };
            let row_home = obj
                .get("home_id")
                .or_else(|| obj.get("home_cfg_id"))
                .and_then(|v| v.as_str())
                .unwrap_or("");
            let row_ip = obj
                .get("ip")
                .or_else(|| obj.get("agent_ip"))
                .and_then(|v| v.as_str())
                .unwrap_or("");
            let row_port = obj
                .get("port")
                .or_else(|| obj.get("port_base"))
                .and_then(|v| v.as_str())
                .unwrap_or("");
            if !home_id.is_empty() && row_home == home_id {
                matched = Some(row);
                break;
            }
            if !ip.is_empty() && !port.is_empty() && row_ip == ip && row_port == port {
                matched = Some(row);
                break;
            }
        }
        let Some(home) = matched else {
            return Response::failure("OGP game server not found");
        };
        let remote_id = home
            .get("remote_server_id")
            .and_then(|v| v.as_str())
            .or_else(|| payload.get("remote_server_id").and_then(|v| v.as_str()))
            .or_else(|| payload.get("server_id").and_then(|v| v.as_str()))
            .unwrap_or("")
            .to_string();
        let agent = if remote_id.is_empty() {
            Value::Null
        } else {
            let mut agent_payload = Parameters::new();
            agent_payload.insert("remote_server_id".into(), json!(remote_id));
            let reply = self.agent_status(agent_payload).await;
            if reply.success {
                reply.data
            } else {
                Value::Null
            }
        };
        Response {
            success: true,
            status_code: 200,
            data: json!({
                "source": "ogp_api",
                "home": home,
                "agent": agent,
                "bridge": false
            }),
            error: None,
            raw: String::new(),
        }
    }

    pub async fn update_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("bridge/configure", payload).await
    }

    pub async fn delete_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("bridge/delete", payload).await
    }
}
