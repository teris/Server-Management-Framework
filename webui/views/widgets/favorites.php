<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Favorites, View};
$escape = View::escape(...);
$t = View::t(...);
$pins = Favorites::list($database, $auth->username());
?>
<section class="panel dashboard-widget" data-widget="favorites"><div class="section-heading"><h2><?= $t('favorites') ?></h2></div>
<?php if (!$pins): ?><p class="empty-note"><?= $t('favorites_empty') ?></p>
<?php else: ?><ul class="plain-list"><?php foreach ($pins as $pin): ?>
<li><a href="<?= $escape($pin['url']) ?>"><?= $escape($pin['label']) ?></a> <small class="muted"><?= $escape($pin['provider']) ?></small></li>
<?php endforeach ?></ul><?php endif ?>
</section>
