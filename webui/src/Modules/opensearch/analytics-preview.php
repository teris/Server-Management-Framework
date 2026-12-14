<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Icons, View};

$escape = View::escape(...);
$h = static fn (string $key): string => View::t($key, module: 'opensearch');
?>
<div class="page-heading"><div><p class="eyebrow"><?= $h('module_title') ?></p><h1><?= $h('analytics_title') ?></h1><p class="muted"><?= $h('analytics_description') ?></p></div><span class="badge warning"><?= $h('analytics_design_badge') ?></span></div>
<nav class="tabs"><a class="active" href="?route=opensearch&amp;view=analytics"><?= $h('analytics_tab') ?></a><?php if($auth->allows('view')): ?><a href="?route=opensearch&amp;view=api"><?= $h('analytics_api_tab') ?></a><?php endif ?></nav>
<p class="alert" role="status"><?= $h('analytics_preview_notice') ?></p>
<div class="form-grid"><label><?= $h('analytics_system') ?><select disabled aria-describedby="analytics-design-note"><option>Shopware 6</option></select></label><p class="muted" id="analytics-design-note"><?= $h('analytics_switcher_note') ?></p></div>
<div class="metric-grid"><section class="metric-card"><span><?= $h('analytics_widget_count') ?></span><strong><?= count($widgets) ?></strong></section><section class="metric-card"><span><?= $h('analytics_dataset_count') ?></span><strong><?= count($source['source']['datasets']) ?></strong></section><section class="metric-card"><span><?= $h('analytics_table_count') ?></span><strong><?= count($model['tables']) ?></strong></section></div>
<div class="heading-actions"><a class="button secondary" href="#analytics-widgets"><?= $h('analytics_widgets') ?></a><a class="button secondary" href="#analytics-architecture"><?= $h('analytics_architecture') ?></a><a class="button secondary" href="#analytics-schema"><?= $h('analytics_schema') ?></a><a class="button secondary" href="#analytics-examples"><?= $h('analytics_examples') ?></a></div>
<section class="panel" id="analytics-widgets"><div class="section-heading"><h2><?= $h('analytics_widgets') ?></h2><span class="badge"><?= $h('analytics_design_badge') ?></span></div><div class="connection-grid">
<?php foreach ($widgets as $id=>[$class,$dataset]): ?>
<article class="panel analytics-preview-widget"><div class="section-heading"><h3><?= $h('analytics_widget_'.$id) ?></h3><span class="provider-symbol"><?= Icons::svg('grid') ?></span></div><p class="muted"><?= $h('analytics_widget_'.$id.'_description') ?></p><code><?= $escape(implode(', ', $source['source']['datasets'][$dataset]['index_patterns'])) ?></code><details><summary><?= $h('analytics_module_details') ?></summary><p><code><?= $escape($class) ?></code></p><p class="muted"><?= $h('analytics_widget_controls') ?></p></details></article>
<?php endforeach ?></div></section>
<section class="panel" id="analytics-architecture"><h2><?= $h('analytics_architecture') ?></h2><p class="muted"><?= $h('analytics_architecture_description') ?></p><div class="table-wrap"><table><thead><tr><th><?= $h('analytics_component') ?></th><th><?= $h('analytics_responsibility') ?></th></tr></thead><tbody>
<?php foreach (['TenantAccess','SourceRepository','FilterSet','OpenSearchAnalyticsService','WidgetRegistry','DashboardStateRepository','ExportService'] as $component): ?><tr><td><code><?= $component ?>.php</code></td><td><?= $h('analytics_component_'.$component) ?></td></tr><?php endforeach ?></tbody></table></div><details><summary><?= $h('analytics_directory_structure') ?></summary><pre><code>webui/src/Modules/opensearch/
  Analytics/
    AnalyticsController.php
    TenantAccess.php
    SourceRepository.php
    DashboardStateRepository.php
    FilterSet.php
    OpenSearchAnalyticsService.php
    WidgetRegistry.php / WidgetInterface.php
    ExportService.php
    Widgets/*.php
  views/dashboard.php
  views/partials/filter-header.php
  views/partials/widget.php
  views/modals/widget-manager.php
  views/modals/widget-settings.php
  views/modals/widget-details.php
  lang/de.xml / en.xml
webui/public/ui/opensearch-analytics.js
webui/public/ui/opensearch-analytics.css
webui/bin/analytics-export.php</code></pre></details></section>
<section class="panel" id="analytics-schema"><h2><?= $h('analytics_schema') ?></h2><p class="muted"><?= $h('analytics_schema_description') ?></p>
<?php foreach ($model['tables'] as $name=>$table): ?><details><summary><code><?= $escape($name) ?></code></summary><p><?= $h('analytics_primary_key') ?>: <code><?= $escape(implode(' + ', $table['primary_key'])) ?></code></p><div class="table-wrap"><table><thead><tr><th><?= $h('analytics_column') ?></th><th><?= $h('analytics_data_type') ?></th></tr></thead><tbody><?php foreach ($table['columns'] as $column=>$type): ?><tr><td><code><?= $escape($column) ?></code></td><td><code><?= $escape($type) ?></code></td></tr><?php endforeach ?></tbody></table></div></details><?php endforeach ?></section>
<section class="panel" id="analytics-examples"><h2><?= $h('analytics_examples') ?></h2><p class="muted"><?= $h('analytics_example_notice') ?></p><div class="form-actions"><?php foreach ($documents as $id=>$filename): ?><a class="button secondary" href="<?= $escape(View::url('opensearch',['view'=>'analytics-document','document'=>$id])) ?>"><?= $h('analytics_document_'.$id) ?> ↓</a><?php endforeach ?></div><details><summary><?= $h('analytics_document_layout') ?></summary><pre><code data-highlight="json"><?= $escape(json_encode($layout, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?></code></pre></details><details><summary><?= $h('analytics_document_source') ?></summary><pre><code data-highlight="json"><?= $escape(json_encode($source, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)) ?></code></pre></details></section>
