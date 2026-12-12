<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class Docker extends Provider
{
    protected const ID = 'docker';

    public function listContainers(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/containers/json', null, $query + ['all' => 'true']);
    }

    public function getContainers(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/containers/' . rawurlencode($id) . '/json', null, $query);
    }

    public function createContainers(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/create', $payload, $query);
    }

    public function updateContainers(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/update', $payload, $query);
    }

    public function deleteContainers(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/containers/' . rawurlencode($id), null, $query);
    }

    public function listImages(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/images/json', null, $query);
    }

    public function getImages(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/images/' . rawurlencode($id) . '/json', null, $query);
    }

    public function createImages(array $query = []): ResponseInterface
    {
        return $this->request('POST', '/images/create', null, $query);
    }

    public function deleteImages(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/images/' . rawurlencode($id), null, $query);
    }

    public function listVolumes(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/volumes', null, $query);
    }

    public function getVolumes(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/volumes/' . rawurlencode($id), null, $query);
    }

    public function createVolumes(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/volumes/create', $payload, $query);
    }

    public function updateVolumes(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/volumes/' . rawurlencode($id), $payload, $query);
    }

    public function deleteVolumes(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/volumes/' . rawurlencode($id), null, $query);
    }

    public function listNetworks(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/networks', null, $query);
    }

    public function getNetworks(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/networks/' . rawurlencode($id), null, $query);
    }

    public function createNetworks(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/networks/create', $payload, $query);
    }

    public function deleteNetworks(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/networks/' . rawurlencode($id), null, $query);
    }

    public function startContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/start', null, $query);
    }

    public function stopContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/stop', null, $query);
    }

    public function restartContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/restart', null, $query);
    }

    public function killContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/kill', null, $query);
    }

    public function pauseContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/pause', null, $query);
    }

    public function unpauseContainer(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/containers/' . rawurlencode($id) . '/unpause', null, $query);
    }

    public function containerLogs(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/containers/' . rawurlencode($id) . '/logs', null, $query);
    }

    public function pullImage(array $query = []): ResponseInterface
    {
        return $this->request('POST', '/images/create', null, $query);
    }

    public function connectNetwork(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/networks/' . rawurlencode($id) . '/connect', $payload, $query);
    }

    public function disconnectNetwork(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/networks/' . rawurlencode($id) . '/disconnect', $payload, $query);
    }

    public function version(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/version', null, $query);
    }

    public function tagImage(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/images/' . rawurlencode($id) . '/tag', null, $query);
    }
}
