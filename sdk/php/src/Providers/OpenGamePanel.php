<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class OpenGamePanel extends Provider
{
    protected const ID = 'opengamepanel';

    public function listAgents(): ResponseInterface
    {
        return $this->rpc('server/list');
    }

    public function agentStatus(array $payload): ResponseInterface
    {
        return $this->rpc('server/status', $payload);
    }

    public function listGameServers(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/list_servers', $payload);
    }

    public function createGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('user_games/create', $payload);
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

    public function installAddon(array $payload): ResponseInterface
    {
        return $this->rpc('addonsmanager/install', $payload);
    }

    public function gameServerStatus(array $payload): ResponseInterface
    {
        return $this->rpc('bridge/status', $payload);
    }

    public function updateGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('bridge/configure', $payload);
    }

    public function deleteGameServer(array $payload): ResponseInterface
    {
        return $this->rpc('bridge/delete', $payload);
    }
}
