<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class OVH extends Provider
{
    protected const ID = 'ovh';

    public function listVps(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/vps', null, $query);
    }

    public function getVps(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/vps/' . rawurlencode($service), null, $query);
    }

    public function rebootVps(string $service, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/vps/' . rawurlencode($service) . '/reboot', null, $query);
    }

    public function listVpsIps(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/vps/' . rawurlencode($service) . '/ips', null, $query);
    }

    public function listDedicated(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server', null, $query);
    }

    public function getDedicated(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service), null, $query);
    }

    public function getDedicatedHardware(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service) . '/specifications/hardware', null, $query);
    }

    public function getDedicatedNetwork(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service) . '/specifications/network', null, $query);
    }

    public function rebootDedicated(string $service, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/dedicated/server/' . rawurlencode($service) . '/reboot', null, $query);
    }

    public function listDomains(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/domain', null, $query);
    }

    public function getDomains(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/domain/' . rawurlencode($service), null, $query);
    }

    public function listIps(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ip', null, $query);
    }

    public function getIps(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/ip/' . rawurlencode($service), null, $query);
    }

    public function moveFailoverIp(string $ip, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/ip/' . rawurlencode($ip) . '/move', $payload, $query);
    }

    public function listVirtualMacs(string $service, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service) . '/virtualMac', null, $query);
    }

    public function getVirtualMac(string $service, string $mac, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service) . '/virtualMac/' . rawurlencode($mac), null, $query);
    }

    public function listVirtualMacAddresses(string $service, string $mac, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/dedicated/server/' . rawurlencode($service) . '/virtualMac/' . rawurlencode($mac) . '/virtualAddress', null, $query);
    }

    public function createVirtualMac(string $service, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/dedicated/server/' . rawurlencode($service) . '/virtualMac', $payload, $query);
    }

    public function deleteVirtualMac(string $service, string $mac, string $ip, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/dedicated/server/' . rawurlencode($service) . '/virtualMac/' . rawurlencode($mac) . '/virtualAddress/' . rawurlencode($ip), null, $query);
    }

    public function listDnsZones(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/domain/zone', null, $query);
    }

    public function listDnsRecords(string $zone, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/domain/zone/' . rawurlencode($zone) . '/record', null, $query);
    }

    public function getDnsRecords(string $zone, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/domain/zone/' . rawurlencode($zone) . '/record/' . rawurlencode($id), null, $query);
    }

    public function createDnsRecords(string $zone, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/domain/zone/' . rawurlencode($zone) . '/record', $payload, $query);
    }

    public function updateDnsRecords(string $zone, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/domain/zone/' . rawurlencode($zone) . '/record/' . rawurlencode($id), $payload, $query);
    }

    public function deleteDnsRecords(string $zone, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/domain/zone/' . rawurlencode($zone) . '/record/' . rawurlencode($id), null, $query);
    }

    public function refreshDns(string $zone, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/domain/zone/' . rawurlencode($zone) . '/refresh', null, $query);
    }
}
