<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class ISPConfig3 extends Provider
{
    protected const ID = 'ispconfig';

    public function getClient(array $payload): ResponseInterface
    {
        return $this->rpc('client_get', $payload);
    }

    public function createClient(array $payload): ResponseInterface
    {
        return $this->rpc('client_add', $payload);
    }

    public function updateClient(array $payload): ResponseInterface
    {
        return $this->rpc('client_update', $payload);
    }

    public function deleteClient(array $payload): ResponseInterface
    {
        return $this->rpc('client_delete', $payload);
    }

    public function getWebsite(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_get', $payload);
    }

    public function createWebsite(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_add', $payload);
    }

    public function updateWebsite(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_update', $payload);
    }

    public function deleteWebsite(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_delete', $payload);
    }

    public function getDatabase(array $payload): ResponseInterface
    {
        return $this->rpc('sites_database_get', $payload);
    }

    public function createDatabase(array $payload): ResponseInterface
    {
        return $this->rpc('sites_database_add', $payload);
    }

    public function updateDatabase(array $payload): ResponseInterface
    {
        return $this->rpc('sites_database_update', $payload);
    }

    public function deleteDatabase(array $payload): ResponseInterface
    {
        return $this->rpc('sites_database_delete', $payload);
    }

    public function getMailbox(array $payload): ResponseInterface
    {
        return $this->rpc('mail_user_get', $payload);
    }

    public function createMailbox(array $payload): ResponseInterface
    {
        return $this->rpc('mail_user_add', $payload);
    }

    public function updateMailbox(array $payload): ResponseInterface
    {
        return $this->rpc('mail_user_update', $payload);
    }

    public function deleteMailbox(array $payload): ResponseInterface
    {
        return $this->rpc('mail_user_delete', $payload);
    }

    public function getDnsZone(array $payload): ResponseInterface
    {
        return $this->rpc('dns_zone_get', $payload);
    }

    public function createDnsZone(array $payload): ResponseInterface
    {
        return $this->rpc('dns_zone_add', $payload);
    }

    public function updateDnsZone(array $payload): ResponseInterface
    {
        return $this->rpc('dns_zone_update', $payload);
    }

    public function deleteDnsZone(array $payload): ResponseInterface
    {
        return $this->rpc('dns_zone_delete', $payload);
    }

    public function getDnsARecord(array $payload): ResponseInterface
    {
        return $this->rpc('dns_a_get', $payload);
    }

    public function createDnsARecord(array $payload): ResponseInterface
    {
        return $this->rpc('dns_a_add', $payload);
    }

    public function updateDnsARecord(array $payload): ResponseInterface
    {
        return $this->rpc('dns_a_update', $payload);
    }

    public function deleteDnsARecord(array $payload): ResponseInterface
    {
        return $this->rpc('dns_a_delete', $payload);
    }

    public function listWebsites(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_get', $payload);
    }

    public function listDnsZones(array $payload): ResponseInterface
    {
        return $this->rpc('dns_zone_get', $payload);
    }

    public function updateWebsiteSsl(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_update', $payload);
    }

    public function getWebsiteSsl(array $payload): ResponseInterface
    {
        return $this->rpc('sites_web_domain_get', $payload);
    }
}
