from typing import Any

from ..client import Provider, Response


class OpenGamePanel(Provider):
    id = "opengamepanel"

    def create_token(self) -> Response:
        """POST ogp_api.php?token/create with user + password."""
        return self.rpc("token/create")

    def test_token(self) -> Response:
        """POST ogp_api.php?token/test with the session or configured token."""
        return self.rpc("token/test")

    def list_agents(self) -> Response:
        return self.rpc("server/list")

    def agent_status(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/status", payload)

    def list_agent_ips(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/list_ips", payload)

    def create_agent(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/create", payload)

    def remove_agent(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/remove", payload)

    def restart_agent(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/restart", payload)

    def add_agent_ip(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/add_ip", payload)

    def remove_agent_ip(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/remove_ip", payload)

    def edit_agent_ip(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/edit_ip", payload)

    def list_games(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/list_games", payload)

    def list_game_servers(self, payload: dict[str, Any] | None = None) -> Response:
        return self.rpc("user_games/list_servers", payload or {})

    def create_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/create", payload)

    def clone_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/clone", payload)

    def set_game_server_expiration(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/set_expiration", payload)

    def start_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/start", payload)

    def stop_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/stop", payload)

    def restart_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/restart", payload)

    def install_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/update", payload)

    def send_rcon(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/rcon", payload)

    def list_addons(self) -> Response:
        return self.rpc("addonsmanager/list")

    def install_addon(self, payload: dict[str, Any]) -> Response:
        return self.rpc("addonsmanager/install", payload)

    def list_users(self) -> Response:
        return self.rpc("user_admin/list")

    def get_user(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/get", payload)

    def list_user_assignments(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/list_assigned", payload)

    def create_user(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/create", payload)

    def remove_user(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/remove", payload)

    def set_user_expiration(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/set_expiration", payload)

    def assign_user(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/assign", payload)

    def remove_user_assignment(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_admin/remove_assign", payload)

    def list_files(self, payload: dict[str, Any]) -> Response:
        return self.rpc("litefm/list", payload)

    def get_file(self, payload: dict[str, Any]) -> Response:
        return self.rpc("litefm/get", payload)

    def save_file(self, payload: dict[str, Any]) -> Response:
        return self.rpc("litefm/save", payload)

    def remove_file(self, payload: dict[str, Any]) -> Response:
        return self.rpc("litefm/remove", payload)

    def install_steam_workshop(self, payload: dict[str, Any]) -> Response:
        return self.rpc("steam_workshop/install", payload)

    def get_setting(self, payload: dict[str, Any]) -> Response:
        return self.rpc("setting/get", payload)

    def game_server_status(self, payload: dict[str, Any]) -> Response:
        auth = self.config.get("auth") or {}
        if isinstance(auth.get("bridge_key"), str) and auth["bridge_key"]:
            return self.rpc("bridge/status", payload)
        listed = self.list_game_servers({})
        if not listed.success:
            return listed
        data = listed.data
        rows = data.get("servers") if isinstance(data, dict) else data
        if not isinstance(rows, list):
            rows = []
        home_id = str(payload.get("home_id") or "")
        ip = str(payload.get("ip") or "")
        port = str(payload.get("port") or "")
        match = None
        for row in rows:
            if not isinstance(row, dict):
                continue
            row_home = str(row.get("home_id") or row.get("home_cfg_id") or "")
            row_ip = str(row.get("ip") or row.get("agent_ip") or "")
            row_port = str(row.get("port") or row.get("port_base") or "")
            if home_id and row_home == home_id:
                match = row
                break
            if ip and port and row_ip == ip and row_port == port:
                match = row
                break
        if match is None:
            return Response.failure("OGP game server not found")
        agent = None
        remote_id = str(
            match.get("remote_server_id")
            or payload.get("remote_server_id")
            or payload.get("server_id")
            or ""
        )
        if remote_id:
            agent_reply = self.agent_status({"remote_server_id": remote_id})
            if agent_reply.success:
                agent = agent_reply.data
        return Response(
            True,
            200,
            {"source": "ogp_api", "home": match, "agent": agent, "bridge": False},
        )

    def update_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("bridge/configure", payload)

    def delete_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("bridge/delete", payload)
