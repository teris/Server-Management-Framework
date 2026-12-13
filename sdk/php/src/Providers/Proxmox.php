<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class Proxmox extends Provider
{
    protected const ID = 'proxmox';

    /** Optional headless SSH jobs; provider REST access stays unchanged. */
    public function hostRequest(string $action,array $options): ResponseInterface
    {
        return \Smf\Sdk\Host\HostExecution::request($action,$options);
    }

    public function listNodes(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes', null, $query);
    }

    public function nodeStatus(string $node, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/status', null, $query);
    }

    public function listQemu(string $node, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/qemu', null, $query);
    }

    public function createQemu(string $node, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu', $payload, $query);
    }

    public function getQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/current', null, $query);
    }

    public function updateQemu(string $node, string $vmid, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/config', $payload, $query);
    }

    public function deleteQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid), null, $query);
    }

    public function startQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/start', null, $query);
    }

    public function stopQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/stop', null, $query);
    }

    public function shutdownQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/shutdown', null, $query);
    }

    public function rebootQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/reboot', null, $query);
    }

    public function suspendQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/suspend', null, $query);
    }

    public function resumeQemu(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/qemu/' . rawurlencode($vmid) . '/status/resume', null, $query);
    }

    public function listLxc(string $node, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/lxc', null, $query);
    }

    public function createLxc(string $node, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc', $payload, $query);
    }

    public function getLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/current', null, $query);
    }

    public function updateLxc(string $node, string $vmid, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/config', $payload, $query);
    }

    public function deleteLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid), null, $query);
    }

    public function startLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/start', null, $query);
    }

    public function stopLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/stop', null, $query);
    }

    public function shutdownLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/shutdown', null, $query);
    }

    public function rebootLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/reboot', null, $query);
    }

    public function suspendLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/suspend', null, $query);
    }

    public function resumeLxc(string $node, string $vmid, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/lxc/' . rawurlencode($vmid) . '/status/resume', null, $query);
    }

    public function listStorage(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/storage', null, $query);
    }

    public function getStorage(string $storage, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/storage/' . rawurlencode($storage), null, $query);
    }

    public function createStorage(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/storage', $payload, $query);
    }

    public function updateStorage(string $storage, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/storage/' . rawurlencode($storage), $payload, $query);
    }

    public function deleteStorage(string $storage, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/storage/' . rawurlencode($storage), null, $query);
    }

    public function listNetwork(string $node, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/network', null, $query);
    }

    public function getNetwork(string $node, string $iface, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/network/' . rawurlencode($iface), null, $query);
    }

    public function createNetwork(string $node, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/network', $payload, $query);
    }

    public function updateNetwork(string $node, string $iface, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/nodes/' . rawurlencode($node) . '/network/' . rawurlencode($iface), $payload, $query);
    }

    public function deleteNetwork(string $node, string $iface, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/nodes/' . rawurlencode($node) . '/network/' . rawurlencode($iface), null, $query);
    }

    public function listUsers(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/access/users', null, $query);
    }

    public function getUsers(string $userid, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/access/users/' . rawurlencode($userid), null, $query);
    }

    public function createUsers(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/access/users', $payload, $query);
    }

    public function updateUsers(string $userid, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/access/users/' . rawurlencode($userid), $payload, $query);
    }

    public function deleteUsers(string $userid, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/access/users/' . rawurlencode($userid), null, $query);
    }

    public function getToken(string $userid, string $tokenid, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/access/users/' . rawurlencode($userid) . '/token/' . rawurlencode($tokenid), null, $query);
    }

    public function createToken(string $userid, string $tokenid, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/access/users/' . rawurlencode($userid) . '/token/' . rawurlencode($tokenid), $payload, $query);
    }

    public function updateToken(string $userid, string $tokenid, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/access/users/' . rawurlencode($userid) . '/token/' . rawurlencode($tokenid), $payload, $query);
    }

    public function deleteToken(string $userid, string $tokenid, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/access/users/' . rawurlencode($userid) . '/token/' . rawurlencode($tokenid), null, $query);
    }

    public function listTokens(string $userid, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/access/users/' . rawurlencode($userid) . '/token', null, $query);
    }

    public function backup(string $node, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/nodes/' . rawurlencode($node) . '/vzdump', $payload, $query);
    }

    public function listBackups(string $node, string $storage, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/nodes/' . rawurlencode($node) . '/storage/' . rawurlencode($storage) . '/content', null, $query + ['content' => 'backup']);
    }

    public function listBackupJobs(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/cluster/backup', null, $query);
    }

    public function getBackupJobs(string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/cluster/backup/' . rawurlencode($id), null, $query);
    }

    public function createBackupJobs(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/cluster/backup', $payload, $query);
    }

    public function updateBackupJobs(string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/cluster/backup/' . rawurlencode($id), $payload, $query);
    }

    public function deleteBackupJobs(string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/cluster/backup/' . rawurlencode($id), null, $query);
    }
}
