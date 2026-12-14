(() => {
  'use strict';
  const baselines=new WeakMap();
  const fingerprint=form=>JSON.stringify([...form.elements].filter(input=>input.name&&!['hidden','submit','button'].includes(input.type)).map(input=>[input.name,input.type==='checkbox'||input.type==='radio'?input.checked:input.value]));
  function dirty(section){const form=section?.querySelector('form:has([name="action"][value="review"])');return !!form&&!form.dataset.submitting&&baselines.has(form)&&baselines.get(form)!==fingerprint(form);}
  function init(scope){scope.querySelectorAll('[data-management-form]').forEach(section=>{const form=section.querySelector('form:has([name="action"][value="review"])');if(!form)return;baselines.set(form,fingerprint(form));const update=()=>{section.querySelector('[data-unsaved-notice]').hidden=!dirty(section);};form.addEventListener('input',update);form.addEventListener('change',update);form.addEventListener('submit',()=>{form.dataset.submitting='1';});});}
  function discard(section){if(dirty(section)&&!window.confirm(section.dataset.unsavedConfirm))return false;const form=section?.querySelector('form');if(form)baselines.set(form,fingerprint(form));return true;}
  window.addEventListener('beforeunload',event=>{if([...document.querySelectorAll('[data-management-form]')].some(dirty)){event.preventDefault();event.returnValue='';}});
  document.addEventListener('click',event=>{const link=event.target.closest('a[href]'),section=link?.closest('[data-management-form]');if(section&&!discard(section)){event.preventDefault();event.stopImmediatePropagation();}},true);
  init(document);
  const dialog=document.createElement('dialog');dialog.className='management-dialog';
  const content=document.createElement('div'),close=document.createElement('button');close.type='button';close.className='icon-button management-close';close.textContent='×';close.ariaLabel=JSON.parse(document.body.dataset.translations||'{}').close||document.querySelector('#command-palette [data-command-close]')?.ariaLabel||'×';
  close.addEventListener('click',()=>{if(discard(content.querySelector('[data-management-form]')))dialog.close();});dialog.addEventListener('cancel',event=>{if(!discard(content.querySelector('[data-management-form]')))event.preventDefault();});dialog.append(close,content);document.body.append(dialog);
  let busy=false;
  async function load(url,options){
    if(busy)return;busy=true;const original=content.querySelector('form'),baseline=original?baselines.get(original):undefined;
    try{
      const response=await fetch(url,options),html=await response.text(),page=new DOMParser().parseFromString(html,'text/html'),form=page.querySelector('[data-management-form]');
      if(form){content.replaceChildren(document.importNode(form,true));init(content);if(baseline!==undefined&&content.querySelector('.alert.error')){const edited=content.querySelector('form:has([name=action][value=review])');if(edited){delete edited.dataset.submitting;baselines.set(edited,baseline);edited.dispatchEvent(new Event('input',{bubbles:true}));}}if(!dialog.open)dialog.showModal();content.querySelector('input:not([type=hidden]),select,textarea,button')?.focus();}
      else if(response.redirected){location.assign(response.url);}
      else{content.replaceChildren();const error=document.createElement('p');error.className='alert error';error.textContent=page.querySelector('main .alert.error')?.textContent||JSON.parse(document.body.dataset.translations||'{}').request_failed;content.append(error);if(!dialog.open)dialog.showModal();}
    }catch{const form=content.querySelector('form');if(form)delete form.dataset.submitting;const error=document.createElement('p');error.className='alert error';error.setAttribute('role','alert');error.textContent=JSON.parse(document.body.dataset.translations||'{}').request_failed;content.prepend(error);if(!dialog.open)dialog.showModal();}
    finally{busy=false;}
  }
  document.addEventListener('click',event=>{const link=event.target.closest('a[data-management-modal]');if(!link||event.ctrlKey||event.metaKey||event.shiftKey)return;event.preventDefault();load(link.href);});
  content.addEventListener('submit',event=>{event.preventDefault();const form=event.target;load(form.getAttribute('action'),{method:'POST',body:new FormData(form)});});
  const task=document.querySelector('[data-pve-task]');
  if(task){
    const labels=JSON.parse(task.dataset.translations),t=key=>labels[key]||key;
    const auto=task.querySelector('[data-task-auto]'),output=task.querySelector('[data-task-output]'),state=task.querySelector('[data-task-state]'),hint=task.querySelector('[data-task-poll-state]'),error=task.querySelector('[data-task-error]');
    let next=Number(task.dataset.next),terminal=task.dataset.terminal==='1',more=task.dataset.more==='1',timer,pending=false;
    function schedule(){clearTimeout(timer);hint.textContent=t(terminal&&!more?'pve_task_finished':document.hidden?'pve_task_hidden':!auto.checked?'pve_task_paused':'pve_task_polling');if(auto.checked&&!document.hidden&&(!terminal||more))timer=setTimeout(poll,more?50:5000);}
    async function poll(){
      if(pending)return;pending=true;
      try{const url=new URL(task.dataset.url,location.origin);url.searchParams.set('start',String(next));const response=await fetch(url,{headers:{accept:'application/json'}}),json=await response.json();if(!response.ok||!json.success)throw new Error(json.error||t('pve_task_error'));
        const data=json.data,follow=output.scrollHeight-output.scrollTop-output.clientHeight<60;next=data.next;terminal=data.terminal;more=data.more;
        if(data.text)output.append(document.createTextNode(data.text));if(output.textContent.length>1048576)output.textContent=output.textContent.slice(-1048576);if(follow)output.scrollTop=output.scrollHeight;
        state.textContent=t('pve_task_'+data.state);error.hidden=true;
      }catch(e){error.textContent=e.message;error.hidden=false;auto.checked=false;}finally{pending=false;schedule();}
    }
    auto.addEventListener('change',schedule);document.addEventListener('visibilitychange',schedule);task.querySelector('[data-task-refresh]').addEventListener('click',poll);schedule();
  }
  const bulk=document.querySelector('#pve-bulk-form'),table=document.querySelector('#guest-table');
  if(bulk&&table){
    const labels=JSON.parse(bulk.dataset.translations),t=key=>labels[key]||key;
    const rowOf=input=>input.closest('[data-resource-row]');
    function selected(){return [...table.querySelectorAll('[data-bulk-choice]:checked')].filter(input=>!(rowOf(input)?.hidden));}
    function count(){const n=selected().length;bulk.querySelector('[data-bulk-count]').textContent=t('pve_bulk_count').replace('{count}',String(n));bulk.querySelector('[data-bulk-review]').disabled=n===0||n>50;}
    bulk.querySelector('[data-bulk-select]').addEventListener('click',()=>{table.querySelectorAll('[data-bulk-choice]').forEach(input=>{if(!rowOf(input)?.hidden)input.checked=true;});count();});
    table.addEventListener('change',count);document.querySelector('[data-resource-search="guest-table"]')?.addEventListener('input',count);document.querySelectorAll('[data-resource-filters="guest-table"] button').forEach(button=>button.addEventListener('click',count));
    bulk.addEventListener('submit',event=>{const rows=selected();if(!rows.length||rows.length>50){event.preventDefault();return;}bulk.elements.selected.value=JSON.stringify(rows.map(input=>JSON.parse(input.value)));});count();
  }
})();
