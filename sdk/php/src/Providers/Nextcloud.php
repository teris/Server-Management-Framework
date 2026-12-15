<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class Nextcloud extends Provider
{
    protected const ID = 'nextcloud';

    public function status(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/status.php', null, $query);
    }

    public function serverInfo(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/apps/serverinfo/api/v1/info', null, $query + ['format' => 'json']);
    }

    public function listUsers(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/users', null, $query);
    }

    public function getUsers(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/users/' . rawurlencode($id), null, $query);
    }

    public function createUsers(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/ocs/v2.php/cloud/users', $payload, $query);
    }

    public function updateUsers(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/ocs/v2.php/cloud/users/' . rawurlencode($id), $payload, $query);
    }

    public function deleteUsers(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/ocs/v2.php/cloud/users/' . rawurlencode($id), null, $query);
    }

    public function listGroups(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/groups', null, $query);
    }

    public function getGroups(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/groups/' . rawurlencode($id), null, $query);
    }

    public function createGroups(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/ocs/v2.php/cloud/groups', $payload, $query);
    }

    public function deleteGroups(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/ocs/v2.php/cloud/groups/' . rawurlencode($id), null, $query);
    }

    public function addUserToGroup(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/ocs/v2.php/cloud/users/' . rawurlencode($id) . '/groups', $payload, $query);
    }

    public function removeUserFromGroup(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/ocs/v2.php/cloud/users/' . rawurlencode($id) . '/groups', $payload, $query);
    }

    public function listApps(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/apps', null, $query);
    }

    public function enableApp(string $id, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/ocs/v2.php/cloud/apps/' . rawurlencode($id), null, $query);
    }

    public function disableApp(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/ocs/v2.php/cloud/apps/' . rawurlencode($id), null, $query);
    }

    public function updateGroups(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/ocs/v2.php/cloud/groups/' . rawurlencode($id), $payload, $query);
    }

    public function getApp(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/apps/' . rawurlencode($id), null, $query);
    }

    public function enableUser(string $id): ResponseInterface
    {
        return $this->request('PUT', '/ocs/v2.php/cloud/users/' . rawurlencode($id) . '/enable');
    }

    public function disableUser(string $id): ResponseInterface
    {
        return $this->request('PUT', '/ocs/v2.php/cloud/users/' . rawurlencode($id) . '/disable');
    }

    public function getUserGroups(string $id): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/users/' . rawurlencode($id) . '/groups');
    }

    public function getAppsStatus(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/apps', null, $query + ['filter' => ['enabled']]);
    }

    public function capabilities(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ocs/v2.php/cloud/capabilities', null, $query + ['format' => 'json']);
    }
}
