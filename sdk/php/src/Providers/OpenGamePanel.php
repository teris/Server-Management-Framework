<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;
use Smf\Sdk\Http\Response;

final class OpenGamePanel extends Provider
{
    protected const ID = 'opengamepanel';

    /** Creates a 64-hex API token via POST ogp_api.php?token/create (user + password). */
    public function createToken(): ResponseInterface
    {
        return $this->rpc('token/create');
    }

    /** Validates the configured or session token via POST ogp_api.php?token/test. */
    public function testToken(): ResponseInterface
    {
        return $this->rpc('token/test');
    }

    public function listAgents(): ResponseInterface
    {
        return $this->rpc('server/list');
    }

    public function agentStatus(array $payload): ResponseInterface
    {
        return $this->rpc('server/status', $payload);
    }

    public function listAgentIps(array $payload): ResponseInterface
    {
        return $this->rpc('server/list_ips', $payload);
    }

    public function createAgent(array $payload): ResponseInterface
    {
        return $this->rpc('server/create', $payload);
    }

    public function removeAgent(array $payload): ResponseInterface
    {
        return $this->rpc('server/remove', $payload);
    }

    public function restartAgent(array $payload): ResponseInterface
    {
        return $this->rpc('server/restart', $payload);
    }

    public function addAgentIp(array $payload): ResponseInterface
    {
        return $this->rpc('server/add_ip', $payload);
    }

    public function removeAgentIp(array $payload): ResponseInterface
    {
        return $this->rpc('server/remove_ip', $payload);
    }

    public function editAgentIp(array $payload): ResponseInterface
    {
        return $this->rpc('server/edit_ip', $payload);
    }

    public function listGames(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/list_games', $payload);
    }

    public function listGameServers(array $payload = []): ResponseInterface
    {
        return $this->rpc('user_games/list_servers', $payload);
    }

    public function createGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/create', $payload);
    }

    public function cloneGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/clone', $payload);
    }

    public function setGameServerExpiration(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/set_expiration', $payload);
    }

    public function startGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('gamemanager/start', $payload);
    }

    public function stopGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('gamemanager/stop', $payload);
    }

    public function restartGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('gamemanager/restart', $payload);
    }

    public function installGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('gamemanager/update', $payload);
    }

    public function sendRcon(array $payload): ResponseInterface
    {
        return $this->rpc('gamemanager/rcon', $payload);
    }

    public function listAddons(): ResponseInterface
    {
        return $this->rpc('addonsmanager/list');
    }

    public function installAddon(array $payload): ResponseInterface
    {
        return $this->rpc('addonsmanager/install', $payload);
    }

    public function listUsers(): ResponseInterface
    {
        return $this->rpc('user_admin/list');
    }

    public function getUser(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/get', $payload);
    }

    public function listUserAssignments(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/list_assigned', $payload);
    }

    public function createUser(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/create', $payload);
    }

    public function removeUser(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/remove', $payload);
    }

    public function setUserExpiration(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/set_expiration', $payload);
    }

    public function assignUser(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/assign', $payload);
    }

    public function removeUserAssignment(array $payload): ResponseInterface
    {
        return $this->rpc('user_admin/remove_assign', $payload);
    }

    public function listFiles(array $payload): ResponseInterface
    {
        return $this->rpc('litefm/list', $payload);
    }

    public function getFile(array $payload): ResponseInterface
    {
        return $this->rpc('litefm/get', $payload);
    }

    public function saveFile(array $payload): ResponseInterface
    {
        return $this->rpc('litefm/save', $payload);
    }

    public function removeFile(array $payload): ResponseInterface
    {
        return $this->rpc('litefm/remove', $payload);
    }

    public function installSteamWorkshop(array $payload): ResponseInterface
    {
        return $this->rpc('steam_workshop/install', $payload);
    }

    public function getSetting(array $payload): ResponseInterface
    {
        return $this->rpc('setting/get', $payload);
    }

    /**
     * Process-level status via optional SMF-OGP bridge; otherwise inventory + agent reachability from ogp_api.php.
     */
    public function gameServerStatus(array $payload): ResponseInterface
    {
        if (isset($this->config['auth']['bridge_key']) && is_string($this->config['auth']['bridge_key'])
            && $this->config['auth']['bridge_key'] !== '') {
            return $this->rpc('bridge/status', $payload);
        }
        return $this->nativeGameServerStatus($payload);
    }

    public function updateGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('bridge/configure', $payload);
    }

    public function deleteGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('bridge/delete', $payload);
    }

    /** @param array<string, mixed> $payload */
    private function nativeGameServerStatus(array $payload): ResponseInterface
    {
        $list = $this->listGameServers([]);
        $result = $list->jsonSerialize();
        if (!$result['success']) {
            return $list;
        }
        $data = $result['data'] ?? null;
        $rows = is_array($data['servers'] ?? null) ? $data['servers']
            : (is_array($data) && array_is_list($data) ? $data : []);
        $homeId = (string) ($payload['home_id'] ?? '');
        $ip = (string) ($payload['ip'] ?? '');
        $port = (string) ($payload['port'] ?? '');
        $match = null;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rowHome = (string) ($row['home_id'] ?? $row['home_cfg_id'] ?? '');
            $rowIp = (string) ($row['ip'] ?? $row['agent_ip'] ?? '');
            $rowPort = (string) ($row['port'] ?? $row['port_base'] ?? '');
            if ($homeId !== '' && $rowHome === $homeId) {
                $match = $row;
                break;
            }
            if ($ip !== '' && $port !== '' && $rowIp === $ip && $rowPort === $port) {
                $match = $row;
                break;
            }
        }
        if ($match === null) {
            return Response::failure('OGP game server not found');
        }
        $agent = null;
        $remoteId = (string) ($match['remote_server_id'] ?? $payload['remote_server_id'] ?? $payload['server_id'] ?? '');
        if ($remoteId !== '') {
            $agentReply = $this->agentStatus(['remote_server_id' => $remoteId])->jsonSerialize();
            if ($agentReply['success']) {
                $agent = $agentReply['data'];
            }
        }
        return new Response(true, 200, [
            'source' => 'ogp_api',
            'home' => $match,
            'agent' => $agent,
            'bridge' => false,
        ], null, '');
    }
}
