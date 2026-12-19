<?php
declare(strict_types=1);
?>
<label><?= $t('display_name') ?><input name="display_name" value="<?= $escape($record['display_name']) ?>" maxlength="120" autocomplete="name"></label>
<label><?= $t('email') ?><input type="email" name="email" value="<?= $escape($record['email']) ?>" maxlength="254" autocomplete="email"></label>
<p class="muted"><?= $t('profile_email_notification_help') ?></p>
<label><?= $t('timezone') ?><select name="timezone"><?php foreach ($zones as $zone): ?><option value="<?= $escape($zone) ?>" <?= $record['timezone'] === $zone ? 'selected' : '' ?>><?= $escape($zone) ?></option><?php endforeach ?></select></label>
