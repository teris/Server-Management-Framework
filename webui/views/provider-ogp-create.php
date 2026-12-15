<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Csrf, View};
$escape = View::escape(...);
$t = static fn (string $key, array $params = []): string => View::t($key, $params, module: $module);
$core = View::t(...);
?>
<div class="page-heading">
<div><p class="eyebrow"><?= $core('workspace') ?> / <?= $t('module_title') ?></p>
<h1><?= $t('home_create_title') ?></h1>
<p class="muted"><?= $t('home_create_help') ?></p></div>
<div class="heading-actions"><a class="button secondary" href="<?= $escape(View::url($module)) ?>"><?= $core('back') ?></a></div>
</div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel">
<form method="get" action="?" class="form-grid" id="ogp-create-reload">
<input type="hidden" name="route" value="<?= $escape($module) ?>"><input type="hidden" name="view" value="create">
<label><?= $t('home_create_agent') ?><select name="remote_server_id" required onchange="this.form.submit()">
<option value=""><?= $t('home_create_choose') ?></option>
<?php foreach ($agents as $agent): ?>
<option value="<?= $escape($agent['id']) ?>" <?= $remoteServerId === $agent['id'] ? 'selected' : '' ?>><?= $escape($agent['name'] . ($agent['id'] !== '' ? ' (#' . $agent['id'] . ')' : '')) ?></option>
<?php endforeach ?>
</select></label>
<label><?= $t('home_create_system') ?><select name="system" onchange="this.form.submit()">
<option value="linux" <?= $system === 'linux' ? 'selected' : '' ?>>linux</option>
<option value="windows" <?= $system === 'windows' ? 'selected' : '' ?>>windows</option>
</select></label>
<label><?= $t('home_create_architecture') ?><select name="architecture" onchange="this.form.submit()">
<option value="64" <?= $architecture === '64' ? 'selected' : '' ?>>64</option>
<option value="32" <?= $architecture === '32' ? 'selected' : '' ?>>32</option>
</select></label>
</form>
</section>
<?php if ($remoteServerId !== ''): ?>
<section class="panel">
<form method="post">
<?= Csrf::field() ?>
<input type="hidden" name="remote_server_id" value="<?= $escape($remoteServerId) ?>">
<input type="hidden" name="system" value="<?= $escape($system) ?>">
<input type="hidden" name="architecture" value="<?= $escape($architecture) ?>">
<label><?= $t('home_create_server_name') ?><input name="server_name" required maxlength="128" <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_ip') ?><select name="ip" required <?= $canWrite ? '' : 'disabled' ?>>
<option value=""><?= $t('home_create_choose') ?></option>
<?php foreach ($ips as $row): ?>
<option value="<?= $escape($row['ip']) ?>"><?= $escape($row['ip']) ?></option>
<?php endforeach ?>
</select></label>
<label><?= $t('home_create_port') ?><input name="port" type="number" min="1" max="65535" required <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_game') ?><select name="home_cfg_id" id="ogp-home-cfg" required <?= $canWrite ? '' : 'disabled' ?>>
<option value=""><?= $t('home_create_choose') ?></option>
<?php foreach ($games as $game): ?>
<option value="<?= $escape($game['home_cfg_id']) ?>" data-mods="<?= $escape(json_encode($game['mods'], JSON_THROW_ON_ERROR)) ?>"><?= $escape($game['name'] . ' (#' . $game['home_cfg_id'] . ')') ?></option>
<?php endforeach ?>
</select></label>
<label><?= $t('home_create_mod') ?><select name="mod_cfg_id" id="ogp-mod-cfg" required <?= $canWrite ? '' : 'disabled' ?>><option value=""><?= $t('home_create_choose') ?></option></select></label>
<label><?= $t('home_create_control_password') ?><input name="control_password" type="password" autocomplete="new-password" <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_ftp_password') ?><input name="ftp_password" type="password" autocomplete="new-password" <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_slots') ?><input name="slots" type="number" min="0" value="0" <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_affinity') ?><input name="affinity" value="0" <?= $canWrite ? '' : 'disabled' ?>></label>
<label><?= $t('home_create_nice') ?><input name="nice" type="number" value="0" <?= $canWrite ? '' : 'disabled' ?>></label>
<label class="checkbox"><input type="checkbox" name="enable_ftp" value="1" <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_create_enable_ftp') ?></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required <?= $canWrite ? '' : 'disabled' ?>><?= $core('confirmed_change') ?></label>
<div class="form-actions"><button <?= $canWrite ? '' : 'disabled' ?>><?= $t('home_create_submit') ?></button></div>
</form>
</section>
<script>
(function () {
  var home = document.getElementById('ogp-home-cfg');
  var mod = document.getElementById('ogp-mod-cfg');
  if (!home || !mod) return;
  function fillMods() {
    var option = home.options[home.selectedIndex];
    var mods = [];
    try { mods = JSON.parse(option.getAttribute('data-mods') || '[]'); } catch (e) { mods = []; }
    mod.innerHTML = '';
    var blank = document.createElement('option');
    blank.value = ''; blank.textContent = <?= json_encode(View::t('home_create_choose', module: 'opengamepanel'), JSON_THROW_ON_ERROR) ?>;
    mod.appendChild(blank);
    mods.forEach(function (item) {
      var opt = document.createElement('option');
      opt.value = item.mod_cfg_id;
      opt.textContent = (item.mod_name || item.mod_key || item.mod_cfg_id) + ' (#' + item.mod_cfg_id + ')';
      mod.appendChild(opt);
    });
  }
  home.addEventListener('change', fillMods);
  fillMods();
})();
</script>
<?php elseif (!$agents): ?>
<p class="empty-note"><?= $t('home_create_no_agents') ?></p>
<?php endif ?>
