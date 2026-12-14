<?php
declare(strict_types=1);

use Smf\WebUi\Core\View;

$t = View::t(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('module_title', module: $route['language_module']) ?></h1><p class="muted"><?= $t('module_description', module: $route['language_module']) ?></p></div></div>
<?php if ($error !== null): ?><p role="alert" class="alert error"><?= View::escape($error) ?></p><?php endif ?>
<section class="panel"><p class="muted"><?= $t('module_description', module: $route['language_module']) ?></p></section>
