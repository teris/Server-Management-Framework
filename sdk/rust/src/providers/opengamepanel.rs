use super::Provider;
use crate::{transport::Parameters, Response};
pub struct OpenGamePanel<'a>(pub(crate) &'a Provider);
impl std::ops::Deref for OpenGamePanel<'_> {
    type Target = Provider;
    fn deref(&self) -> &Provider {
        self.0
    }
}
impl OpenGamePanel<'_> {
    pub async fn list_agents(&self) -> Response {
        self.0.rpc("server/list", Parameters::new()).await
    }

    pub async fn agent_status(&self, payload: Parameters) -> Response {
        self.0.rpc("server/status", payload).await
    }

    pub async fn list_game_servers(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/list_servers", payload).await
    }

    pub async fn create_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("user_games/create", payload).await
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

    pub async fn install_addon(&self, payload: Parameters) -> Response {
        self.0.rpc("addonsmanager/install", payload).await
    }

    pub async fn game_server_status(&self, payload: Parameters) -> Response {
        self.0.rpc("bridge/status", payload).await
    }

    pub async fn update_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("bridge/configure", payload).await
    }

    pub async fn delete_game_server(&self, payload: Parameters) -> Response {
        self.0.rpc("bridge/delete", payload).await
    }
}
