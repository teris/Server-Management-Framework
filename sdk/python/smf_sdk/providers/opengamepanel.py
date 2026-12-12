from typing import Any

from ..client import Provider, Response


class OpenGamePanel(Provider):
    id = "opengamepanel"

    def list_agents(self) -> Response:
        return self.rpc("server/list")

    def agent_status(self, payload: dict[str, Any]) -> Response:
        return self.rpc("server/status", payload)

    def list_game_servers(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/list_servers", payload)

    def create_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("user_games/create", payload)

    def start_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/start", payload)

    def stop_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/stop", payload)

    def restart_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/restart", payload)

    def install_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("gamemanager/update", payload)

    def install_addon(self, payload: dict[str, Any]) -> Response:
        return self.rpc("addonsmanager/install", payload)

    def game_server_status(self, payload: dict[str, Any]) -> Response:
        return self.rpc("bridge/status", payload)

    def update_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("bridge/configure", payload)

    def delete_game_server(self, payload: dict[str, Any]) -> Response:
        return self.rpc("bridge/delete", payload)
