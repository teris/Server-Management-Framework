<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Csrf, View};

$t = View::t(...);
$module = $route['language_module'];
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('workspace') ?></p><h1><?= $t('module_title', module: $module) ?></h1><p class="muted"><?= $t('module_description', module: $module) ?></p></div></div>
<?php if ($error !== null): ?><p role="alert" class="alert error"><?= View::escape($error) ?></p><?php endif ?>
<?php if (!empty($notice)): ?><p class="alert success"><?= View::escape($t($notice, module: $module)) ?></p><?php endif ?>
<section class="panel">
<p class="muted"><?= $t('module_description', module: $module) ?></p>
<!-- Example POST form (enable when controller handles the action):
<form method="post"><?= Csrf::field() ?>
<input type="hidden" name="action" value="example">
<label class="checkbox"><input name="confirm" type="checkbox" value="1" required><?= $t('confirmed_change') ?></label>
<button type="submit"><?= $t('save') ?></button>
</form>
-->
</section>
