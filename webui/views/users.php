<?php
declare(strict_types=1);
use Smf\WebUi\Core\{Auth, Csrf, UserStore, View};
$t = View::t(...); $escape = View::escape(...);
?>
<div class="page-heading"><div><p class="eyebrow"><?= $t('account') ?></p><h1><?= $t('user_management') ?></h1><p class="muted"><?= $t('users_description') ?></p></div><a class="button" href="?route=users&amp;view=create">＋ <?= $t('new_user') ?></a></div>
<?php if ($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if (is_array($inviteOnce ?? null)): ?>
<section class="panel" role="status"><h2><?= $t('invite_created') ?></h2>
<p><?= $t('invite_copy_once', ['user' => (string) ($inviteOnce['username'] ?? '')]) ?></p>
<p><code class="breakable"><?= $escape((string) ($inviteOnce['url'] ?? '')) ?></code></p>
<p class="muted"><?= $t('invite_expires') ?> <time datetime="<?= $escape(gmdate('c', (int) ($inviteOnce['expires_at'] ?? 0))) ?>" data-timestamp="<?= $escape(gmdate('Y-m-d H:i:s', (int) ($inviteOnce['expires_at'] ?? 0))) ?>"><?= $escape(gmdate('Y-m-d H:i', (int) ($inviteOnce['expires_at'] ?? 0))) ?></time></p>
<p class="muted"><?= $t('invite_token_warning') ?></p>
</section>
<?php endif ?>
<?php if ($record): ?>
<section class="panel"><h2><?= $t($view === 'create' ? 'new_user' : ($view === 'delete' ? 'delete_user' : 'edit_user')) ?></h2>
<form method="post" id="user-form"><?= Csrf::field() ?><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<?php if ($view === 'delete'): ?><input type="hidden" name="action" value="delete"><p><?= $t('delete_user_description', ['user' => $target]) ?></p><label><?= $t('confirm_user_name') ?><input name="target_name" required autocomplete="off"></label>
<?php else: ?><input type="hidden" name="action" value="<?= $view === 'create' ? 'create' : 'update' ?>">
<div class="form-grid"><label><?= $t('username') ?><input name="username" value="<?= $escape($record['username']) ?>" pattern="[a-zA-Z0-9._-]{1,128}" maxlength="128" required <?= $view === 'create' ? '' : 'readonly' ?> autocomplete="off"></label>
<?php require __DIR__ . '/profile-fields.php'; ?>
<label><?= $t('role') ?><select name="role"><?php foreach (UserStore::ROLES as $role): ?><option value="<?= $role ?>" <?= $record['role'] === $role ? 'selected' : '' ?>><?= $t($role) ?></option><?php endforeach ?></select></label>
<label class="checkbox"><input type="checkbox" name="enabled" value="1" <?= $record['enabled'] ? 'checked' : '' ?>><?= $t('account_enabled') ?></label>
<?php if ($view === 'create'): ?><label class="checkbox"><input type="checkbox" name="create_invite" value="1" id="create-invite"><?= $t('create_with_invite') ?></label><?php endif ?>
<label><?= $t($view === 'create' ? 'password' : 'reset_password') ?><input type="password" name="password" autocomplete="new-password" maxlength="72" aria-describedby="account-password-policy"></label><label><?= $t('repeat_password') ?><input type="password" name="password_confirm" autocomplete="new-password" maxlength="72"></label></div>
<?php if ($view === 'create'): ?><p class="muted"><?= $t('create_with_invite_help') ?></p><?php else: ?><p class="muted"><?= $t('password_leave_blank') ?></p><?php endif ?>
<p id="account-password-policy" class="muted"><?= $escape($passwordPolicyText) ?></p>
<?php if ($passwordPolicyError): ?><p role="alert" class="alert error"><?= $t('password_policy_configuration') ?></p><?php endif ?>
<?php endif ?>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label><div class="form-actions"><a class="button secondary" href="?route=users"><?= $t('cancel') ?></a><button class="<?= $view === 'delete' ? 'danger' : '' ?>"><?= $t($view === 'delete' ? 'delete_user' : 'save_user') ?></button></div>
</form>
<?php if ($view === 'edit' && $record['username'] !== $actor): ?>
<form method="post" class="form-grid"><?= Csrf::field() ?><input type="hidden" name="revision" value="<?= $escape($revision) ?>"><input type="hidden" name="action" value="invite">
<p class="muted"><?= $t('invite_existing_help') ?></p>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= $t('confirmed_change') ?></label>
<button class="secondary"><?= $t('issue_password_invite') ?></button>
</form>
<?php endif ?>
</section>
<?php endif ?>
<section class="panel resource-panel"><div class="section-heading"><h2><?= $t('local_users') ?></h2><span class="muted"><?= count($users) ?></span></div><label class="search-field"><span class="sr-only"><?= $t('search') ?></span><input type="search" data-resource-search="users-table" placeholder="<?= $t('search_placeholder') ?>"></label>
<div class="table-wrap"><table id="users-table"><thead><tr><th><?= $t('username') ?></th><th><?= $t('display_name') ?></th><th><?= $t('email') ?></th><th><?= $t('role') ?></th><th><?= $t('state') ?></th><th><?= $t('actions') ?></th></tr></thead><tbody>
<?php foreach ($users as $user): ?><tr data-resource-row data-search="<?= $escape(strtolower($user['username'] . ' ' . $user['display_name'] . ' ' . $user['email'])) ?>"><td><strong><?= $escape($user['username']) ?></strong></td><td><?= $escape($user['display_name'] ?: '—') ?></td><td><?= $escape($user['email'] ?: '—') ?></td><td><?= $t($user['role']) ?></td><td><span class="badge <?= $user['enabled'] ? 'online' : 'offline' ?>"><?= $t($user['enabled'] ? 'enabled' : 'disabled') ?></span></td><td><a class="table-link" href="<?= $escape(View::url('users', ['view' => 'edit', 'user' => $user['username']])) ?>"><?= $t('edit_user') ?></a><?php if ($user['username'] !== $actor): ?> · <a class="table-link danger-text" href="<?= $escape(View::url('users', ['view' => 'delete', 'user' => $user['username']])) ?>"><?= $t('delete') ?></a><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div></section>
<section class="panel resource-panel permissions-matrix-panel" aria-labelledby="permissions-heading"><h2 id="permissions-heading"><?= $t('permissions_matrix') ?></h2><p class="muted"><?= $t('permissions_description') ?></p>
<div class="table-wrap"><table id="permissions-matrix" class="permissions-matrix"><caption class="sr-only"><?= $t('permissions_matrix') ?></caption><thead><tr><th scope="col"><?= $t('permission') ?></th><?php foreach (UserStore::ROLES as $role): ?><th scope="col"><?= $t($role) ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach (['view', 'operate', 'raw', 'configure', 'users', 'analytics'] as $permission): ?><tr><th scope="row"><?= $t('permission_' . $permission) ?></th><?php foreach (UserStore::ROLES as $role): $granted = in_array($permission, Auth::permissions()[$role], true); ?><td class="<?= $granted ? 'permission-yes' : 'permission-no' ?>"><span aria-hidden="true"><?= $granted ? '✓' : '—' ?></span><span class="sr-only"><?= $t($granted ? 'permission_granted' : 'permission_denied') ?></span></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div><p class="muted"><?= $t('permissions_scope') ?></p><p class="muted"><?= $t('permissions_analytics_help') ?></p></section>
