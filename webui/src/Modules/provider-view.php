<?php
declare(strict_types=1);

use Smf\WebUi\Core\{Csrf, View};

$escape = View::escape(...);
?>
<h1><?= $escape($route['label']) ?></h1>
<?php if ($error !== null): ?><p role="alert" class="error"><?= $escape($error) ?></p><?php endif ?>
<section class="panel">
    <form method="post">
        <?= Csrf::field() ?>
        <label>Operation
            <select name="operation" id="operation" required>
                <?php foreach ($operations as $id => $operation): ?>
                    <option value="<?= $escape($id) ?>" data-body="<?= isset($operation['body']) ? '1' : '0' ?>"
                            data-path="<?= $escape($operation['path']) ?>" data-method="<?= $escape($operation['method']) ?>"
                            <?= $selected === $id ? 'selected' : '' ?>>
                        <?= $escape(str_replace('_', ' ', $id)) ?>
                    </option>
                <?php endforeach ?>
            </select>
        </label>
        <p id="operation-path" class="endpoint"></p>
        <label id="path-parameters">Pfadparameter (JSON)<textarea name="path_parameters" rows="2" placeholder='{"id":"…"}'></textarea></label>
        <?php if ($auth->allows('operate')): ?>
            <label id="query-parameters">Query (JSON)<textarea name="query" rows="2" placeholder="{}"></textarea></label>
        <?php endif ?>
        <label id="operation-body">Parameter (JSON)<textarea name="payload" rows="5" placeholder="{}"></textarea></label>
        <button>Ausführen</button>
    </form>
</section>
<?php View::result($response); ?>
