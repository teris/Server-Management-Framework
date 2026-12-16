<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\WebUi\Core\Auth;

/**
 * Named layout templates scoped to a tenant/source.
 * Applying copies the layout onto the caller's personal dashboard only.
 */
final class LayoutTemplates
{
    private const LIMIT = 20;

    public function __construct(private readonly SourceRepository $repository) {}

    private static function key(array $source): string
    {
        return 'analytics_layout_templates:' . $source['tenant_id'] . ':' . $source['id'];
    }

    public function list(Auth $auth, array $source): array
    {
        $source = (new TenantAccess($this->repository))->source($auth, $source['tenant_id'], $source['id']);
        return ['templates' => $this->rows($source)];
    }

    public function save(Auth $auth, array $source, string $name, array $layout): array
    {
        $source = (new TenantAccess($this->repository))->source($auth, $source['tenant_id'], $source['id']);
        if (!in_array($source['member_role'], ['manager'], true) && !$auth->allows('configure')) {
            throw new AnalyticsException('forbidden', 403);
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new AnalyticsException('invalid');
        }
        $layout = WidgetRegistry::layout($layout, $source['config']);
        $templates = $this->rows($source);
        if (count($templates) >= self::LIMIT) {
            throw new AnalyticsException('template_limit', 409);
        }
        $id = bin2hex(random_bytes(8));
        $templates[] = [
            'id' => $id,
            'name' => $name,
            'layout' => $layout,
            'system_type' => $source['system_type'],
            'created_at' => time(),
            'created_by' => $auth->username(),
        ];
        $this->repository->database->saveSetting(self::key($source), $templates);
        $this->repository->database->record($auth->username(), 'opensearch', 'analytics_layout_template_saved', $source['tenant_id'] . ':' . $source['id'] . ':' . $id, true);
        return ['templates' => $templates];
    }

    public function delete(Auth $auth, array $source, string $id): array
    {
        $source = (new TenantAccess($this->repository))->source($auth, $source['tenant_id'], $source['id']);
        if (!in_array($source['member_role'], ['manager'], true) && !$auth->allows('configure')) {
            throw new AnalyticsException('forbidden', 403);
        }
        if (!preg_match('/^[a-f0-9]{16}$/D', $id)) {
            throw new AnalyticsException('invalid');
        }
        $before = $this->rows($source);
        $templates = array_values(array_filter($before, static fn (array $row): bool => $row['id'] !== $id));
        if (count($templates) === count($before)) {
            throw new AnalyticsException('template_missing', 404);
        }
        $this->repository->database->saveSetting(self::key($source), $templates);
        $this->repository->database->record($auth->username(), 'opensearch', 'analytics_layout_template_deleted', $source['tenant_id'] . ':' . $source['id'] . ':' . $id, true);
        return ['templates' => $templates];
    }

    /** Copy a template onto the current user's personal dashboard (isolation preserved). */
    public function apply(Auth $auth, array $source, string $id, int $revision): array
    {
        $source = (new TenantAccess($this->repository))->source($auth, $source['tenant_id'], $source['id']);
        if (!preg_match('/^[a-f0-9]{16}$/D', $id)) {
            throw new AnalyticsException('invalid');
        }
        $template = null;
        foreach ($this->rows($source) as $row) {
            if ($row['id'] === $id) {
                $template = $row;
                break;
            }
        }
        if ($template === null) {
            throw new AnalyticsException('template_missing', 404);
        }
        $states = new DashboardStateRepository($this->repository);
        $current = $states->load($auth, $source);
        $filters = $current['filters'];
        $saved = $states->save($auth, $source, $revision, $template['layout'], $filters);
        $this->repository->database->record($auth->username(), 'opensearch', 'analytics_layout_template_applied', $source['tenant_id'] . ':' . $source['id'] . ':' . $id, true);
        return ['state' => $saved, 'templates' => $this->rows($source)];
    }

    private function rows(array $source): array
    {
        $stored = $this->repository->database->setting(self::key($source), []);
        if (!is_array($stored)) {
            return [];
        }
        $out = [];
        foreach ($stored as $row) {
            if (!is_array($row) || !is_string($row['id'] ?? null) || !is_string($row['name'] ?? null) || !is_array($row['layout'] ?? null)) {
                continue;
            }
            try {
                $layout = WidgetRegistry::layout($row['layout'], $source['config']);
            } catch (AnalyticsException) {
                continue;
            }
            $out[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'layout' => $layout,
                'system_type' => is_string($row['system_type'] ?? null) ? $row['system_type'] : $source['system_type'],
                'created_at' => is_int($row['created_at'] ?? null) ? $row['created_at'] : 0,
                'created_by' => is_string($row['created_by'] ?? null) ? $row['created_by'] : '',
            ];
        }
        return $out;
    }
}
