<?php
declare(strict_types=1);
namespace Smf\WebUi\Modules\OpenSearch\Analytics;

use Smf\WebUi\Core\Auth;

final class DashboardStateRepository
{
    public function __construct(private readonly SourceRepository $repository){}
    public function load(Auth $auth,array $source): array
    {
        $rows=$this->repository->rows('SELECT * FROM webui_analytics_dashboards WHERE tenant_id=? AND source_id=? AND username=?',[$source['tenant_id'],$source['id'],$auth->username()]);
        if(!$rows)return ['revision'=>0,'layout'=>WidgetRegistry::defaultLayout($source['config']),'filters'=>FilterSet::input([])];
        $row=$rows[0];$layout=json_decode($row['layout_json'],true,64,JSON_THROW_ON_ERROR);
        $layout=array_values(array_filter($layout,static fn($item)=>isset($source['config']['widgets'][$item['id']??''])));
        return ['revision'=>(int)$row['revision'],'layout'=>WidgetRegistry::layout($layout,$source['config']),'filters'=>FilterSet::input(json_decode($row['filters_json'],true,64,JSON_THROW_ON_ERROR))];
    }
    public function save(Auth $auth,array $source,int $revision,array $layout,array $filters): array
    {
        $layout=WidgetRegistry::layout($layout,$source['config']);$filters=FilterSet::input($filters);
        $parameters=[json_encode($layout,JSON_THROW_ON_ERROR),json_encode($filters,JSON_THROW_ON_ERROR),time(),$source['tenant_id'],$source['id'],$auth->username()];
        $connection=$this->repository->database->getConnection();
        if($revision===0){
            try{$connection->prepare('INSERT INTO webui_analytics_dashboards (layout_json,filters_json,updated_at,tenant_id,source_id,username,revision) VALUES (?,?,?,?,?,?,1)')->execute($parameters);}
            catch(\PDOException){throw new AnalyticsException('conflict',409);}
        }else{
            $statement=$connection->prepare('UPDATE webui_analytics_dashboards SET layout_json=?,filters_json=?,updated_at=?,revision=revision+1 WHERE tenant_id=? AND source_id=? AND username=? AND revision=?');
            $statement->execute([...$parameters,$revision]);if($statement->rowCount()!==1)throw new AnalyticsException('conflict',409);
        }
        return $this->load($auth,$source);
    }
}
