<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\WebUi\Core\Auth;

final class TenantAccess
{
    public function __construct(private readonly SourceRepository $repository){}
    public function source(Auth $auth,string $tenant,string $id,string $permission='read',bool $enabled=true): array
    {
        $source=$this->repository->access($auth,$tenant,$id,$enabled);
        if($permission==='export'&&!in_array($source['member_role'],['analyst','manager'],true))throw new AnalyticsException('forbidden',403);
        if($permission==='configure'&&!$auth->allows('configure'))throw new AnalyticsException('forbidden',403);
        return $source;
    }
}
