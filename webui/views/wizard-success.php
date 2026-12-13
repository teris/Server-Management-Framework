<?php
declare(strict_types=1);
use Smf\WebUi\Core\View;
?>
<section class="panel wizard-success" data-wizard-success role="status" aria-labelledby="wizard-success-heading"><h2 id="wizard-success-heading"><?= View::t('wizard_success_title') ?></h2><p><?= View::t('wizard_success_description') ?></p>
<?php if ($wizardSuccess['links']): ?><nav aria-label="<?= View::t('wizard_next_actions') ?>" class="form-actions"><?php foreach ($wizardSuccess['links'] as $link): ?><a class="button secondary" data-wizard-next href="<?= View::escape($link['url']) ?>"><?= View::t($link['label']) ?></a><?php endforeach ?></nav><?php endif ?></section>
