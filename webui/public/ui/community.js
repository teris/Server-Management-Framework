(() => {
  'use strict';
  const app=document.querySelector('#community-scripts');if(!app)return;
  const texts=JSON.parse(app.dataset.translations),t=key=>texts[key]||key,$=selector=>app.querySelector(selector);
  const el=(tag,text,cls)=>{const node=document.createElement(tag);if(text!==undefined)node.textContent=text;if(cls)node.className=cls;return node;};
  let catalogue,scripts=[],pageIndex=0,selected,definition,plan=null,fingerprint='',activeJob=null,offset=0,pollTimer,detailEpoch=0,jobEpoch=0,retryOf='',retryId='';
  const form=$('[data-community-install-form]');
  async function api(action,data={}){
    const body=new URLSearchParams({csrf:document.body.dataset.csrf,payload:JSON.stringify({action,...data}),confirm:data.confirm===true?'1':''});
    const response=await fetch('?route=proxmox&view=community-api',{method:'POST',body,headers:{accept:'application/json'}});let json;
    try{json=await response.json();}catch{throw new Error(t('request_failed'));}
    if(!response.ok||!json.success)throw new Error(json.error||t('request_failed'));return json.data;
  }
  function error(selector,message){const target=$(selector);target.textContent=message;target.hidden=!message;}
  function render(){
    const query=$('[data-community-search]').value.toLowerCase(),category=$('[data-community-category]').value,type=$('[data-community-type]').value;
    scripts=catalogue.data.scripts.filter(s=>!s.is_dev&&(!type||s.type===type)&&(!category||s.categories.includes(category))&&(!query||(s.name+' '+s.description+' '+s.slug).toLowerCase().includes(query)));
    pageIndex=Math.min(pageIndex,Math.max(0,Math.ceil(scripts.length/48)-1));const list=$('[data-community-list]');list.replaceChildren();
    scripts.slice(pageIndex*48,(pageIndex+1)*48).forEach(script=>{
      const card=el('article',undefined,'panel community-card');card.append(el('span',t('pve_script_type_'+script.type),'badge'),el('h2',script.name),el('p',script.description,'muted community-description'));
      const actions=el('div',undefined,'form-actions');['standard','advanced'].forEach(mode=>{const button=el('button',t('pve_'+mode+'_install'),'secondary');button.type='button';button.disabled=app.dataset.operate!=='1';button.addEventListener('click',()=>open(script,mode));actions.append(button);});card.append(actions);list.append(card);
    });
    $('[data-community-count]').textContent=scripts.length+' '+t('pve_scripts')+' · '+t('pve_catalog_updated')+' '+new Date(catalogue.fetched_at*1000).toLocaleString(document.documentElement.lang)+(catalogue.stale?' · '+t('pve_catalog_stale'):'');
    $('[data-community-page]').textContent=(pageIndex+1)+' / '+Math.max(1,Math.ceil(scripts.length/48));$('[data-community-prev]').disabled=pageIndex===0;$('[data-community-next]').disabled=(pageIndex+1)*48>=scripts.length;
  }
  async function load(sync=false){try{catalogue=await api(sync?'sync':'catalogue');const selector=$('[data-community-category]'),old=selector.value;selector.replaceChildren(el('option',t('all')));selector.firstChild.value='';catalogue.data.categories.forEach(category=>{const option=el('option',category.name);option.value=category.id;selector.append(option);});selector.value=old;render();error('[data-community-error]','');}catch(e){error('[data-community-error]',e.message);}}
  $('[data-community-sync]').addEventListener('click',()=>load(true));
  ['[data-community-search]','[data-community-category]','[data-community-type]'].forEach(selector=>$(selector).addEventListener('input',()=>{pageIndex=0;render();}));
  $('[data-community-prev]').addEventListener('click',()=>{pageIndex--;render();});$('[data-community-next]').addEventListener('click',()=>{pageIndex++;render();});
  app.querySelectorAll('[data-community-close]').forEach(button=>button.addEventListener('click',()=>{const dialog=button.closest('dialog');if(dialog.id==='community-install')clearInstall();dialog.close();}));
  function parameters(){
    if(form.elements.mode.value==='standard')return {};
    const values={};$('[data-community-fields]').querySelectorAll('input,textarea,select').forEach(input=>values[input.name]=input.value);return values;
  }
  function requestData(){return {slug:selected.slug,node:$('[data-community-node]').value,mode:form.elements.mode.value,parameters:parameters(),container:form.elements.container.value,retry_of:retryOf};}
  function invalidate(){plan=null;$('[data-community-start]').disabled=true;$('[data-community-plan]').hidden=true;}
  function modeFields(){const advanced=form.elements.mode.value==='advanced';$('[data-community-fields]').hidden=!advanced;$('[data-community-mode-help]').textContent=t(advanced?'pve_advanced_help':'pve_standard_help');invalidate();}
  async function open(script,mode,retry=null){
    retryOf=retry?.retry_of||'';
    const version=++detailEpoch;selected=script;definition=null;form.reset();fingerprint='';invalidate();error('[data-community-install-error]','');$('[data-community-fingerprint]').textContent='';$('[data-community-fields]').replaceChildren();$('[data-community-title]').textContent=script.name;$('[data-community-description]').textContent=script.description;$('[data-community-notes]').textContent=t('background_loading');$('#community-install').showModal();
    try{
      const data=await api('detail',{slug:script.slug,node:$('[data-community-node]').value});if(version!==detailEpoch)return;definition=data.parameters;
      $('[data-community-notes]').textContent=data.notes.join(' ');form.elements.mode.querySelector('[value=advanced]').disabled=!definition.advanced;form.elements.mode.value=mode==='advanced'&&definition.advanced?'advanced':'standard';
      for(const [key,field] of Object.entries(definition.fields)){
        const label=el('label',field.label||t('pve_parameter_'+key));let input;
        if(field.type==='select'){input=el('select');Object.entries(field.options).forEach(([value,text])=>{const option=el('option',text);option.value=value;input.append(option);});}
        else if(field.type==='textarea'){input=el('textarea');input.rows=3;}
        else{input=el('input');input.type=field.type;input.autocomplete=field.type==='password'?'new-password':'off';if(field.min!==undefined)input.min=field.min;if(field.max!==undefined)input.max=field.max;}
        input.name=key;input.value=field.type==='password'?'':(retry?.parameters?.[key]??field.default);label.append(input);if(field.help)label.append(el('small',field.help,'muted'));$('[data-community-fields]').append(label);
      }
      const container=form.elements.container;container.replaceChildren(el('option',t('pve_target_host')));container.firstChild.value='';data.containers.forEach(guest=>{const option=el('option',guest.id+' · '+guest.name);option.value=guest.id;container.append(option);});$('[data-community-container-label]').hidden=script.type!=='addon';modeFields();
      if(mode==='advanced'&&!definition.advanced)$('[data-community-mode-help]').textContent=t('pve_advanced_unavailable');
    }catch(e){error('[data-community-install-error]',e.message);}
  }
  form.elements.mode.addEventListener('change',modeFields);
  form.addEventListener('input',event=>{if(!['ssh_password','private_key','passphrase','confirm','fingerprint_confirmed'].includes(event.target.name))invalidate();if(['host','port','username'].includes(event.target.name)){fingerprint='';$('[data-community-fingerprint]').textContent='';form.elements.fingerprint_confirmed.checked=false;}});
  form.elements.authentication.addEventListener('change',()=>{const key=form.elements.authentication.value==='key';app.querySelectorAll('[data-community-key]').forEach(label=>label.hidden=!key);$('[data-community-password]').hidden=key;form.elements.ssh_password.value='';form.elements.private_key.value='';form.elements.passphrase.value='';});
  $('[data-community-probe]').addEventListener('click',async()=>{try{const result=await api('probe',{connection:{host:form.elements.host.value,port:Number(form.elements.port.value),username:form.elements.username.value}});fingerprint=result.fingerprint;$('[data-community-fingerprint]').textContent=fingerprint;form.elements.fingerprint_confirmed.checked=false;}catch(e){error('[data-community-install-error]',e.message);}});
  $('[data-community-review]').addEventListener('click',async()=>{if(!definition)return;try{plan=await api('prepare',requestData());$('[data-community-plan-text]').textContent=JSON.stringify(plan.plan,null,2);$('[data-community-plan]').hidden=false;$('[data-community-start]').disabled=false;error('[data-community-install-error]','');}catch(e){error('[data-community-install-error]',e.message);}});
  form.addEventListener('submit',async event=>{
    event.preventDefault();if(!plan)return;
    const button=$('[data-community-start]');button.disabled=true;
    try{
      const job=await api('start',{...requestData(),token:plan.token,confirm:form.elements.confirm.checked,fingerprint_confirmed:form.elements.fingerprint_confirmed.checked,connection:{host:form.elements.host.value,port:Number(form.elements.port.value),username:form.elements.username.value,password:form.elements.ssh_password.value,private_key:form.elements.private_key.value,passphrase:form.elements.passphrase.value,fingerprint}});
      form.reset();plan=null;$('#community-install').close();openJob(job.id,job.name);
    }catch(e){error('[data-community-install-error]',e.message);invalidate();}
  });
  function clearInstall(){detailEpoch++;form.reset();fingerprint='';definition=null;retryOf='';invalidate();}
  $('#community-install').addEventListener('close',clearInstall);
  $('#community-install').addEventListener('cancel',clearInstall);
  function clean(text){return text.replace(/\x1b\][^\x07]*(?:\x07|\x1b\\)/g,'').replace(/\x1b\[[0-?]*[ -/]*[@-~]/g,'').replace(/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/g,'');}
  async function poll(){
    if(!activeJob||!$('#community-terminal').open)return;
    try{
      const epoch=jobEpoch;const data=await api('status',{id:activeJob,offset});if(epoch!==jobEpoch||!activeJob)return;offset=data.offset;const terminal=$('[data-community-terminal]'),follow=terminal.scrollHeight-terminal.scrollTop-terminal.clientHeight<60;
      if(data.text)terminal.append(document.createTextNode(clean(data.text)));if(follow)terminal.scrollTop=terminal.scrollHeight;
      $('[data-community-job-state]').textContent=t('pve_job_'+data.state);if(data.error)error('[data-community-terminal-error]',t('pve_'+data.error));
      const running=['queued','connecting','running'].includes(data.state);$('[data-community-input-form]').hidden=data.state!=='running';$('[data-community-cancel-form]').hidden=!running;
      if(running||data.has_more)pollTimer=setTimeout(poll,data.has_more?20:1000);else loadJobs();
    }catch(e){error('[data-community-terminal-error]',e.message);pollTimer=setTimeout(poll,3000);}
  }
  function openJob(id,name){clearTimeout(pollTimer);jobEpoch++;activeJob=id;offset=0;$('[data-community-terminal]').replaceChildren();$('[data-community-job-title]').textContent=name;error('[data-community-terminal-error]','');if(!$('#community-terminal').open)$('#community-terminal').showModal();poll();}
  $('#community-terminal').addEventListener('close',()=>{clearTimeout(pollTimer);jobEpoch++;activeJob=null;loadJobs();});
  $('[data-community-input-form]').addEventListener('submit',async event=>{event.preventDefault();try{await api('input',{id:activeJob,text:event.target.elements.text.value+'\n',confirm:event.target.elements.confirm.checked});event.target.elements.text.value='';}catch(e){error('[data-community-terminal-error]',e.message);}});
  app.querySelectorAll('[data-terminal-key]').forEach(button=>button.addEventListener('click',async()=>{const input=$('[data-community-input-form]');if(!input.reportValidity())return;try{const keys={up:'\x1b[A',down:'\x1b[B',tab:'\t',enter:'\n',escape:'\x1b'};await api('input',{id:activeJob,text:keys[button.dataset.terminalKey],confirm:input.elements.confirm.checked});}catch(e){error('[data-community-terminal-error]',e.message);}}));
  $('[data-community-cancel-form]').addEventListener('submit',async event=>{event.preventDefault();try{await api('cancel',{id:activeJob,confirm:event.target.elements.confirm.checked});event.target.reset();}catch(e){error('[data-community-terminal-error]',e.message);}});
  async function loadJobs(){
    const list=$('[data-community-jobs]');if(!list)return;
    try{const jobs=await api('jobs');list.replaceChildren();jobs.forEach(job=>{const row=el('div',undefined,'section-heading'),button=el('button',job.script_name+' · '+job.node,'secondary');button.type='button';button.addEventListener('click',()=>openJob(job.id,job.script_name));row.append(button,el('span',t('pve_job_'+job.state),'badge'));if(job.state==='failed'){const retry=el('button',t('pve_retry'),'secondary');retry.type='button';retry.disabled=app.dataset.operate!=='1';retry.addEventListener('click',()=>{retryId=job.id;document.querySelector('[data-community-retry-form]').reset();document.querySelector('#community-retry').showModal();});row.append(retry);}list.append(row);});if(!jobs.length)list.append(el('p',t('pve_no_jobs'),'muted'));}catch(e){list.textContent=e.message;}
  }
  document.querySelector('#community-retry [data-community-close]').addEventListener('click',()=>document.querySelector('#community-retry').close());
  document.querySelector('[data-community-retry-form]').addEventListener('submit',async event=>{event.preventDefault();try{const retry=await api('retry',{id:retryId,confirm:event.target.elements.confirm.checked}),script=catalogue.data.scripts.find(item=>item.slug===retry.slug&&!item.is_dev);if(!script)throw new Error(t('pve_retry_unavailable'));document.querySelector('#community-retry').close();$('[data-community-node]').value=retry.node;await open(script,retry.mode,retry);}catch(e){error('[data-community-error]',e.message);document.querySelector('#community-retry').close();}});
  load();loadJobs();
})();
