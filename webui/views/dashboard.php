<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, DashboardOverview, Icons, UiState, View};
$escape=View::escape(...);$t=View::t(...);
$layout=UiState::layout($database,$auth->username());$layoutById=array_column($layout,null,'id');
$allowedWidgets=UiState::allowedWidgets($database);
$widgetTitle=static function(string $id) use($t): string {
    if (str_starts_with($id, 'ext_')) {
        $key = 'widget_'.$id;
        $text = $t($key);
        return $text !== $key ? $text : $t('extension_widget');
    }
    return $t('widget_'.$id);
};
$variables=get_defined_vars();
$renderWidget=static function(string $widgetId) use($variables):void {
    extract($variables,EXTR_SKIP);
    if(in_array($widgetId,['cpu','memory','storage','io','network','latency'],true)) { ?>
        <div class="chart-wrap" data-chart-state="loading"><canvas data-metric-chart="<?= $widgetId ?>" aria-label="<?= $t('widget_'.$widgetId) ?>"></canvas><div class="chart-empty" data-chart-empty="<?= $widgetId ?>" role="status" aria-live="polite"><span class="chart-spinner" aria-hidden="true"></span><span class="chart-empty-text sr-only"><?= $t('metrics_loading') ?></span></div></div><p class="metric-coverage muted" data-metric-coverage></p>
    <?php } else {
        $file = __DIR__.'/widgets/'.$widgetId.'.php';
        if (is_file($file) && preg_match('/^[a-z][a-z0-9_]*$/D', $widgetId)) {
            require $file;
        }
    }
};
$widget=static function(string $id,array $position=[])use($renderWidget,$widgetTitle):void{?>
<div class="grid-stack-item" gs-id="<?= $id ?>" gs-x="<?= $position['x']??0 ?>" gs-y="<?= $position['y']??0 ?>" gs-w="<?= $position['w']??6 ?>" gs-h="<?= $position['h']??4 ?>" gs-min-w="2" gs-min-h="2"><div class="grid-stack-item-content dashboard-widget"><header class="widget-header"><span class="widget-handle"><?= Icons::svg('grip') ?><strong><?= $widgetTitle($id) ?></strong></span><button type="button" class="icon-button widget-remove" data-widget-remove="<?= $id ?>" aria-label="<?= View::t('remove_widget') ?>" hidden><?= Icons::svg('close') ?></button></header><div class="widget-body"><?php $renderWidget($id);?></div></div></div>
<?php };
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('infrastructure') ?></p><h1><?= $t('dashboard_title') ?></h1><p class="muted"><?= $t('dashboard_live_description') ?></p></div><div class="heading-actions"><button class="secondary" type="button" data-widget-edit aria-controls="dashboard-grid" aria-pressed="false"><?= $t('customize_dashboard') ?></button><?php if($auth->allows('configure')):?><a class="button" href="?route=setup">＋ <?= $t('new_connection') ?></a><?php endif ?></div></div>
<?php $layoutTemplates=UiState::templates($database); $layoutRevision=UiState::layoutRevision($database,$auth->username()); ?>
<div class="dashboard-toolbar"><div class="filter-group" data-timeframe role="group" aria-label="<?= $t('default_timeframe') ?>"><?php foreach(['15m','1h','24h','7d'] as $range):?><button type="button" data-range="<?= $range ?>" aria-pressed="<?= $uiPreferences['timeframe']===$range?'true':'false' ?>" class="<?= $uiPreferences['timeframe']===$range?'selected':'' ?>"><?= $range ?></button><?php endforeach ?></div><div class="heading-actions"><label class="checkbox compact"><input type="checkbox" data-compare-previous <?= !empty($uiPreferences['compare_previous'])?'checked':'' ?>><?= $t('metrics_compare_previous') ?></label><span class="refresh-status" data-dashboard-refresh-status role="status" aria-live="polite"><?= $t('dashboard_refresh_active',['seconds'=>$uiPreferences['poll_interval']]) ?></span><button class="secondary" type="button" data-dashboard-auto aria-pressed="<?= $uiPreferences['auto_refresh']?'true':'false' ?>"><?= $t('auto_refresh') ?></button><button class="secondary" type="button" data-dashboard-refresh>↻ <?= $t('refresh') ?></button></div></div>
<div class="widget-edit-toolbar" data-widget-toolbar hidden><label><?= $t('widget_library') ?><select data-widget-library><?php foreach($allowedWidgets as $id):?><option value="<?= $id ?>"><?= $widgetTitle($id) ?></option><?php endforeach ?></select></label><button class="secondary" type="button" data-widget-add><?= $t('add_widget') ?></button><button class="secondary" type="button" data-widget-reset><?= $t('reset_layout') ?></button>
<label><?= $t('layout_templates') ?><select data-layout-template><option value=""><?= $t('layout_template_select') ?></option><?php foreach($layoutTemplates as $template):?><option value="<?= $escape($template['id']) ?>"><?= $escape($template['name']) ?></option><?php endforeach ?></select></label>
<button class="secondary" type="button" data-layout-template-apply><?= $t('layout_template_apply') ?></button>
<?php if($auth->role()==='admin'): ?><label><?= $t('layout_template_name') ?><input type="text" data-layout-template-name maxlength="80" autocomplete="off"></label><button class="secondary" type="button" data-layout-template-save><?= $t('layout_template_save') ?></button><button class="secondary" type="button" data-layout-template-delete><?= $t('layout_template_delete') ?></button><?php endif ?>
<label class="checkbox"><input type="checkbox" data-layout-confirm value="1"><?= $t('confirmed_change') ?></label>
<button class="secondary" type="button" data-widget-cancel><?= $t('cancel') ?></button><button type="button" data-widget-save><?= $t('save_layout') ?></button></div>
<p class="muted" data-inventory-status role="status"><?= $t('background_loading') ?></p>
<div id="dashboard-root" data-provider-ids="<?= $escape(json_encode(array_keys($providersForDashboard ?? $providers),JSON_THROW_ON_ERROR)) ?>" data-default-layout="<?= $escape(json_encode(UiState::DEFAULT_LAYOUT,JSON_THROW_ON_ERROR)) ?>" data-layout-revision="<?= (int)$layoutRevision ?>" data-templates="<?= $escape(json_encode($layoutTemplates,JSON_THROW_ON_ERROR)) ?>" data-is-admin="<?= $auth->role()==='admin'?'1':'0' ?>" data-refresh="<?= ($_GET['refresh']??'')==='1'?'1':'0' ?>"><div class="grid-stack" id="dashboard-grid"><?php foreach($layout as $position)$widget($position['id'],$position);?></div></div>
<?php foreach($allowedWidgets as $id):?><template data-widget-template="<?= $id ?>"><?php $widget($id);?></template><?php endforeach ?>
<noscript><p class="alert"><?= $t('dashboard_noscript') ?></p></noscript>
