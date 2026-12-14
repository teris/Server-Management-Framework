<?php
declare(strict_types=1);
use Smf\WebUi\Core\{ActionPolicy,Csrf,ProxmoxManagement,View};
$escape=View::escape(...);$mt=static fn(string $key):string=>View::t($key,module:$module);
$applyChanges=$draft?ProxmoxManagement::applyChanges($fields,$values):[];
$applyWorst=$applyChanges?ProxmoxManagement::applyWorst(array_values($applyChanges)):'';
?>
<section class="panel" data-management-form data-unsaved-confirm="<?= View::t('mg_unsaved_confirm') ?>"><div class="section-heading"><div><h1><?= $mt($title) ?></h1><p class="muted"><?= $escape($record['company_name']??$record['domain']??$record['origin']??$record['email']??$record['username']??$arguments['id']??$arguments['node']??'') ?></p></div><a class="text-link" href="<?= $escape($backUrl) ?>"><?= View::t('back') ?></a></div>
<p class="alert" data-unsaved-notice role="status" hidden><?= View::t('mg_unsaved_notice') ?></p>
<?php if($error): ?><p role="alert" class="alert error"><?= $escape($error) ?></p><?php endif ?>
<?php if($draft): ?><p class="alert"><?= $mt($impact) ?></p>
<?php if($applyWorst): ?><p class="alert apply-summary" data-apply-summary="<?= $escape($applyWorst) ?>"><?= $mt('pve_apply_summary_'.$applyWorst) ?></p><?php endif ?>
<dl class="review-list"><?php foreach($fields as $key=>$field): if(($values[$key]??'')===(string)($field['default']??''))continue; $apply=$applyChanges[$key]??($field['apply']??''); ?>
<dt><?= $mt($field['label']) ?><?php if($apply!==''): ?> <span class="badge apply-<?= $escape($apply) ?>" data-apply="<?= $escape($apply) ?>"><?= $mt('pve_apply_'.$apply) ?></span><?php endif ?></dt>
<dd><?php if(($field['type']==='password'||!empty($field['secret']))): ?><?= View::t($values[$key]!==''?'mg_secret_supplied':'mg_secret_unchanged') ?><?php elseif($field['type']==='checkbox'): ?><?= View::t($values[$key]==='1'?'enabled':'disabled') ?><?php else: ?><?= $escape($field['options'][$values[$key]]??($values[$key]===''?'—':$values[$key])) ?><?php endif ?><?php if(!empty($field['apply_help'])): ?><small class="muted"><?= $mt($field['apply_help']) ?></small><?php endif ?></dd>
<?php endforeach ?></dl>
<form method="post" action="<?= $escape($targetUrl) ?>"><?= Csrf::field() ?><input type="hidden" name="action" value="commit"><input type="hidden" name="draft_token" value="<?= $escape($draft['token']) ?>"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required><?= View::t('confirmed_change') ?></label><button <?= ActionPolicy::readOnly()?'disabled':'' ?>><?= View::t('mg_execute') ?></button></form>
<?php else: $groups=[];foreach($fields as $key=>$field)$groups[$field['section']??'general'][$key]=$field; ?><form method="post" action="<?= $escape($targetUrl) ?>"><?= Csrf::field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="revision" value="<?= $escape($revision) ?>">
<?php foreach($groups as $section=>$group): ?><details class="management-section" open><summary><?= $mt(reset($group)['section_label']??'mg_fields') ?></summary><div class="form-grid">
<?php foreach($group as $key=>$field): ?><label class="<?= $field['type']==='textarea'?'span-full':'' ?> <?= $field['type']==='checkbox'?'checkbox':'' ?>"><?= $mt($field['label']) ?><?php if(!empty($field['apply'])): ?> <span class="badge apply-<?= $escape($field['apply']) ?>"><?= $mt('pve_apply_'.$field['apply']) ?></span><?php endif ?>
<?php if($field['type']==='select'): ?><select name="<?= $escape($key) ?>" <?= !empty($field['required'])?'required':'' ?>><?php foreach($field['options'] as $value=>$label): ?><option value="<?= $escape($value) ?>" <?= (string)$value===($values[$key]??'')?'selected':'' ?>><?= $escape($label) ?></option><?php endforeach ?></select>
<?php elseif($field['type']==='textarea'): ?><textarea name="<?= $escape($key) ?>" rows="4" <?= !empty($field['required'])?'required':'' ?>><?= $escape(!empty($field['secret'])?'':($values[$key]??'')) ?></textarea>
<?php else: ?><input type="<?= $escape($field['type']) ?>" name="<?= $escape($key) ?>" <?= $field['type']==='checkbox'?'value="1"'.(($values[$key]??'')==='1'?' checked':''):'value="'.$escape(($field['type']==='password'||!empty($field['secret']))?'':($values[$key]??'')).'"' ?> <?= !empty($field['required'])?'required':'' ?> <?= isset($field['min'])?'min="'.$field['min'].'" max="'.$field['max'].'"':'' ?> <?= ($field['type']==='password'||!empty($field['secret']))?'autocomplete="new-password"':'' ?>><?php endif ?>
<?php if(!empty($field['help'])): ?><small class="muted"><?= $mt($field['help']) ?></small><?php endif ?>
<?php if(!empty($field['apply_help'])): ?><small class="muted"><?= $mt($field['apply_help']) ?></small><?php endif ?></label><?php endforeach ?></div></details><?php endforeach ?><div class="form-actions"><button><?= View::t('mg_review') ?></button></div></form><?php endif ?></section>
