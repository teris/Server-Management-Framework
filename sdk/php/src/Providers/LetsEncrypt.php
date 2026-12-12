<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class LetsEncrypt extends Provider
{
    protected const ID = 'letsencrypt';

    public function listCertificates(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/api/public/sentry/inventory', null, $query);
    }

    public function certificateStatus(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/api/public/sentry/inventory', null, $query);
    }

    public function renewalJobs(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/api/public/sentry/renewal', null, $query);
    }

    public function renewCertificate(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/api/public/sentry/renewal', $payload, $query);
    }

    public function listArchivedCertificates(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/certificates/archive', null, $query);
    }

    public function archiveCertificate(string $name, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/certificates/' . rawurlencode($name) . '/archive', null, $query);
    }

    public function deleteCertificate(string $name, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/certificates/' . rawurlencode($name), null, $query);
    }

    public function issueCertificate(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/certificates', $payload, $query);
    }

    public function getCertificate(string $name, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/certificates/' . rawurlencode($name), null, $query);
    }
}
