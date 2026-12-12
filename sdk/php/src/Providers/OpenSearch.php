<?php
declare(strict_types=1);

namespace Smf\Sdk\Providers;

use Smf\Sdk\Contracts\ResponseInterface;

final class OpenSearch extends Provider
{
    protected const ID = 'opensearch';

    public function clusterHealth(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_cluster/health', null, $query);
    }

    public function nodes(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_nodes', null, $query);
    }

    public function nodeStats(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_nodes/stats', null, $query);
    }

    public function listIndices(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_cat/indices', null, $query + ['format' => 'json']);
    }

    public function listAliases(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_alias', null, $query);
    }

    public function listSnapshotRepositories(array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_snapshot', null, $query);
    }

    public function getIndex(string $index, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/' . rawurlencode($index), null, $query);
    }

    public function createIndex(string $index, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/' . rawurlencode($index), $payload, $query);
    }

    public function updateIndex(string $index, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/' . rawurlencode($index) . '/_settings', $payload, $query);
    }

    public function deleteIndex(string $index, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/' . rawurlencode($index), null, $query);
    }

    public function getDocument(string $index, string $id, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/' . rawurlencode($index) . '/_doc/' . rawurlencode($id), null, $query);
    }

    public function putDocument(string $index, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/' . rawurlencode($index) . '/_doc/' . rawurlencode($id), $payload, $query);
    }

    public function updateDocument(string $index, string $id, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/' . rawurlencode($index) . '/_update/' . rawurlencode($id), $payload, $query);
    }

    public function deleteDocument(string $index, string $id, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/' . rawurlencode($index) . '/_doc/' . rawurlencode($id), null, $query);
    }

    public function search(string $index, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/' . rawurlencode($index) . '/_search', $payload, $query);
    }

    public function updateAliases(array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/_aliases', $payload, $query);
    }

    public function listSnapshots(string $repository, array $query = []): ResponseInterface
    {
        return $this->request('GET', '/_snapshot/' . rawurlencode($repository) . '/_all', null, $query);
    }

    public function createSnapshot(string $repository, string $snapshot, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('PUT', '/_snapshot/' . rawurlencode($repository) . '/' . rawurlencode($snapshot), $payload, $query);
    }

    public function restoreSnapshot(string $repository, string $snapshot, array $payload, array $query = []): ResponseInterface
    {
        return $this->request('POST', '/_snapshot/' . rawurlencode($repository) . '/' . rawurlencode($snapshot) . '/_restore', $payload, $query);
    }

    public function deleteSnapshot(string $repository, string $snapshot, array $query = []): ResponseInterface
    {
        return $this->request('DELETE', '/_snapshot/' . rawurlencode($repository) . '/' . rawurlencode($snapshot), null, $query);
    }
}
