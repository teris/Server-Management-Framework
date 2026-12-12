<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Csrf, View};

$escape = View::escape(...);
?>
<h1>Raw-API-Konsole</h1>
<?php if ($error !== null): ?><p role="alert" class="error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel">
    <?php if (!$providerRoutes): ?>
        <p>Richte einen Provider ein, um Anfragen zu senden.</p>
    <?php else: ?>
        <form method="post">
            <?= Csrf::field() ?>
            <div class="columns">
                <label>Provider<select name="provider" required>
                    <?php foreach ($providerRoutes as $id => $module): ?>
                        <option value="<?= $escape($id) ?>" <?= $providerId === $id ? 'selected' : '' ?>><?= $escape($module['label']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Methode<select name="method">
                    <?php foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'RPC'] as $verb): ?>
                        <option <?= $method === $verb ? 'selected' : '' ?>><?= $verb ?></option>
                    <?php endforeach ?>
                </select></label>
            </div>
            <label>Endpunkt oder RPC-Operation<input name="endpoint" required placeholder="/version" value="<?= $escape($endpoint) ?>"></label>
            <div class="columns">
                <label>Query (JSON)<textarea name="query" rows="2" placeholder="{}"></textarea></label>
                <label>Header (JSON)<textarea name="headers" rows="2" placeholder="{}"></textarea></label>
            </div>
            <label>Payload-Format<select name="encoding"><option value="json">JSON-Wert</option><option value="raw">Rohtext</option></select></label>
            <label>Payload<textarea name="payload" rows="6"></textarea></label>
            <button>Anfrage senden</button>
        </form>
    <?php endif ?>
</section>
<?php View::result($response); ?>
