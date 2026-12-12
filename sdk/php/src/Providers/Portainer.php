<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class Portainer extends Provider
{
    protected const ID = 'portainer';

    public function listContainers(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/containers/json', null, $query + ['all' => 'true']);
    }

    public function getContainers(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/json', null, $query);
    }

    public function createContainers(string $environment, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/create', $payload, $query);
    }

    public function updateContainers(string $environment, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/update', $payload, $query);
    }

    public function deleteContainers(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id), null, $query);
    }

    public function listImages(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/images/json', null, $query);
    }

    public function getImages(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/images/' . rawurlencode($id) . '/json', null, $query);
    }

    public function createImages(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/images/create', null, $query);
    }

    public function deleteImages(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/endpoints/' . rawurlencode($environment) . '/docker/images/' . rawurlencode($id), null, $query);
    }

    public function listVolumes(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/volumes', null, $query);
    }

    public function getVolumes(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/volumes/' . rawurlencode($id), null, $query);
    }

    public function createVolumes(string $environment, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/volumes/create', $payload, $query);
    }

    public function updateVolumes(string $environment, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/endpoints/' . rawurlencode($environment) . '/docker/volumes/' . rawurlencode($id), $payload, $query);
    }

    public function deleteVolumes(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/endpoints/' . rawurlencode($environment) . '/docker/volumes/' . rawurlencode($id), null, $query);
    }

    public function listNetworks(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/networks', null, $query);
    }

    public function getNetworks(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/networks/' . rawurlencode($id), null, $query);
    }

    public function createNetworks(string $environment, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/networks/create', $payload, $query);
    }

    public function deleteNetworks(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/endpoints/' . rawurlencode($environment) . '/docker/networks/' . rawurlencode($id), null, $query);
    }

    public function startContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/start', null, $query);
    }

    public function stopContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/stop', null, $query);
    }

    public function restartContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/restart', null, $query);
    }

    public function killContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/kill', null, $query);
    }

    public function pauseContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/pause', null, $query);
    }

    public function unpauseContainer(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/unpause', null, $query);
    }

    public function containerLogs(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/containers/' . rawurlencode($id) . '/logs', null, $query);
    }

    public function pullImage(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/images/create', null, $query);
    }

    public function connectNetwork(string $environment, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/networks/' . rawurlencode($id) . '/connect', $payload, $query);
    }

    public function disconnectNetwork(string $environment, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/networks/' . rawurlencode($id) . '/disconnect', $payload, $query);
    }

    public function version(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment) . '/docker/version', null, $query);
    }

    public function listEnvironments(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints', null, $query);
    }

    public function getEnvironments(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/endpoints/' . rawurlencode($environment), null, $query);
    }

    public function createEnvironments(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints', $payload, $query);
    }

    public function updateEnvironments(string $environment, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/endpoints/' . rawurlencode($environment), $payload, $query);
    }

    public function deleteEnvironments(string $environment, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/endpoints/' . rawurlencode($environment), null, $query);
    }

    public function listStacks(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/stacks', null, $query);
    }

    public function getStacks(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/stacks/' . rawurlencode($id), null, $query);
    }

    public function createStacks(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/stacks/create/standalone/string', $payload, $query);
    }

    public function updateStacks(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/stacks/' . rawurlencode($id), $payload, $query);
    }

    public function deleteStacks(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/stacks/' . rawurlencode($id), null, $query);
    }

    public function redeployStack(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/stacks/' . rawurlencode($id), $payload, $query);
    }

    public function stackFile(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/stacks/' . rawurlencode($id) . '/file', null, $query);
    }

    public function tagImage(string $environment, string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/endpoints/' . rawurlencode($environment) . '/docker/images/' . rawurlencode($id) . '/tag', null, $query);
    }
}
