<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
?>
<div class="page-heading"><div><p class="eyebrow"><?= $tr('infrastructure') ?></p><h1><?= View::t('module_title',module:$routeId) ?></h1></div></div>
<section class="panel empty-state" data-disabled-provider="<?= $escape($routeId) ?>"><h2><?= $tr('disabled_provider_title') ?></h2><p class="muted"><?= $tr('disabled_provider_description') ?></p><?php if($auth->allows('configure')):?><a class="button" href="?route=providersetup&amp;provider=<?= $escape($routeId) ?>"><?= $tr('module_title', module: 'providersetup') ?></a> <a class="button secondary" href="?route=connections"><?= $tr('connections') ?></a><?php endif ?></section>
