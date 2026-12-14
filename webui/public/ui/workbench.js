(() => {
    'use strict'; const { t, toast, highlight, copy } = window.Smf;
    const form = document.querySelector('#query-builder');
    if (form) {
        const operations = JSON.parse(form.dataset.operations); const container = form.querySelector('[data-query-steps]'); const textarea = form.querySelector('#query-plan');
        let plan; try { plan = JSON.parse(textarea.value); } catch { plan = {steps:[]}; }
        function element(tag, attributes = {}, text) { const result = document.createElement(tag); Object.entries(attributes).forEach(([key,value]) => result.setAttribute(key,value)); if (text !== undefined) result.textContent = text; return result; }
        function field(label, control) { const wrapper = element('label',{},t(label)); wrapper.append(control); return wrapper; }
        function serialize() {
            try {
                const steps = [...container.children].map((row,index) => {
                    const step = { id: row.querySelector('[data-step-id]').value || 'step' + (index+1), provider: row.querySelector('[data-step-provider]').value, operation: row.querySelector('[data-step-operation]').value };
                    ['parameters','query','payload'].forEach(name => { const text = row.querySelector('[data-step-' + name + ']').value.trim(); if (text && text !== '{}') step[name] = JSON.parse(text); });
                    const filters = [...row.querySelectorAll('[data-filter-row]')].map(filter => { const raw = filter.querySelector('[data-filter-value]').value; return { field: filter.querySelector('[data-filter-field]').value, operator: filter.querySelector('[data-filter-operator]').value, value: /^-?\d+(\.\d+)?$/.test(raw) ? Number(raw) : raw }; }).filter(filter => filter.field);
                    if (filters.length) step.filters = filters; return step;
                });
                plan = {steps}; const join = Object.fromEntries([...form.querySelectorAll('[data-join-field]')].map(input => [input.dataset.joinField,input.value])); if (join.left || join.right) plan.join = join;
                textarea.value = JSON.stringify(plan,null,2); textarea.setCustomValidity('');
            } catch { textarea.setCustomValidity(t('query_invalid')); }
        }
        function addFilter(row, filter = {}) {
            const group = element('div',{'class':'query-filter','data-filter-row':''}); const name = element('input',{'data-filter-field':'',placeholder:t('query_filter_field')}); name.value = filter.field || '';
            const operator = element('select',{'data-filter-operator':''}); ['eq','ne','gt','gte','lt','lte','contains'].forEach(value => operator.append(element('option',{value},t('query_op_' + value)))); operator.value = filter.operator || 'eq';
            const value = element('input',{'data-filter-value':'',placeholder:t('query_filter_value')}); value.value = filter.value ?? '';
            const remove = element('button',{type:'button','class':'secondary','aria-label':t('remove_filter')},'×'); remove.addEventListener('click',() => { group.remove(); serialize(); });
            group.append(name,operator,value,remove); row.querySelector('[data-filters]').append(group); group.addEventListener('input',serialize); group.addEventListener('change',serialize);
        }
        function addStep(step = {}) {
            if (container.children.length >= 4) { toast(t('query_limit_notice')); return; }
            const row = element('section',{'class':'query-step'}); const heading = element('div',{'class':'section-heading'}); heading.append(element('strong',{},t('query_step')));
            const remove = element('button',{type:'button','class':'secondary'},t('query_remove_step')); remove.addEventListener('click',() => { row.remove(); serialize(); }); heading.append(remove); row.append(heading);
            const fields = element('div',{'class':'form-grid'}); const id = element('input',{'data-step-id':'',required:'',pattern:'[a-z][a-z0-9_]{0,20}'}); id.value = step.id || 'step' + (container.children.length+1);
            const provider = element('select',{'data-step-provider':'',required:''}); Object.keys(operations).forEach(key => provider.append(element('option',{value:key},t('provider_'+key)))); provider.value = step.provider || Object.keys(operations)[0];
            const operation = element('select',{'data-step-operation':'',required:''});
            const populate = () => { operation.replaceChildren(); Object.entries(operations[provider.value] || {}).forEach(([key,spec]) => operation.append(element('option',{value:key},spec.label+' · '+spec.method))); if (step.operation && operations[provider.value]?.[step.operation]) operation.value = step.operation; };
            populate(); provider.addEventListener('change',() => { step.operation = ''; populate(); serialize(); });
            fields.append(field('query_step_id',id),field('provider',provider),field('operation',operation));
            ['parameters','query','payload'].forEach(name => { const control = element('textarea',{['data-step-'+name]:'',rows:'3',spellcheck:'false'}); control.value = JSON.stringify(step[name] || {},null,2); fields.append(field('query_field_'+name,control)); });
            row.append(fields,element('div',{'data-filters':''})); const add = element('button',{type:'button','class':'secondary'},t('query_add_filter')); add.addEventListener('click',() => { addFilter(row); serialize(); }); row.append(add); container.append(row);
            (step.filters || []).forEach(filter => addFilter(row,filter)); row.addEventListener('input',serialize); row.addEventListener('change',serialize);
        }
        (plan.steps || []).forEach(addStep); form.querySelectorAll('[data-join-field]').forEach(input => { if (plan.join?.[input.dataset.joinField]) input.value = plan.join[input.dataset.joinField]; input.addEventListener('input',serialize); });
        document.querySelector('[data-query-add]').addEventListener('click',() => { addStep(); serialize(); });
        if (!container.children.length && Object.keys(operations).length) { addStep(); serialize(); }
    }
    const filter = document.querySelector('[data-query-filter]'); filter?.addEventListener('input',() => { const value = filter.value.toLocaleLowerCase(); document.querySelectorAll('[data-query-results] tr').forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase().includes(value); }); });
    document.querySelector('[data-query-export]')?.addEventListener('click',() => { const data = document.querySelector('#query-result-json').textContent; const blob = new Blob([data],{type:'application/json'}); const url = URL.createObjectURL(blob); const link = document.createElement('a'); link.href = url; link.download = 'smf-query-results.json'; link.click(); setTimeout(() => URL.revokeObjectURL(url),1000); });

    document.querySelector('[data-copy-snippet]')?.addEventListener('click', async () => {
        const language = document.querySelector('[data-snippet-language]')?.value || 'php';
        const block = document.querySelector('[data-snippet="' + language + '"] code');
        if (!block) { toast(t('request_failed')); return; }
        await copy(block.textContent); 
    });

    document.querySelectorAll('[data-collection-load]').forEach(button => button.addEventListener('click', () => {
        const row = button.closest('[data-collection-row]');
        if (!row) return;
        const provider = document.querySelector('#raw-provider');
        const method = document.querySelector('#raw-method');
        const endpoint = document.querySelector('#raw-endpoint');
        if (provider) provider.value = row.dataset.provider;
        if (method) { method.value = row.dataset.method; method.dispatchEvent(new Event('change')); }
        if (endpoint) { endpoint.value = row.dataset.path; endpoint.dispatchEvent(new Event('input')); }
        toast(t('raw_collection_loaded'));
    }));

    const preview = document.querySelector('[data-response-preview]');
    preview?.querySelector('[data-response-expand]')?.addEventListener('click', async () => {
        const code = preview.querySelector('[data-response-code]');
        const embedded = preview.querySelector('[data-response-full]');
        const button = preview.querySelector('[data-response-expand]');
        try {
            let body = embedded?.value ?? '';
            if (!body && preview.dataset.expandToken) {
                const response = await fetch('?route=raw', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
                    body: new URLSearchParams({ csrf: document.body.dataset.csrf, action: 'expand_response', expand_token: preview.dataset.expandToken })
                });
                const json = await response.json();
                if (!response.ok || !json.success) throw new Error(json.error || t('raw_response_expand_expired'));
                body = json.data.body;
            }
            if (!body) throw new Error(t('raw_response_expand_expired'));
            code.textContent = body;
            delete code.dataset.highlighted;
            highlight(preview);
            button.hidden = true;
            preview.dataset.truncated = '0';
        } catch (error) {
            toast(error.message || t('request_failed'));
        }
    });

    highlight();
})();
