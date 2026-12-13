const operation = document.querySelector('#operation');
const submit = document.querySelector('[data-operation-submit]');
const confirmation = document.querySelector('[data-write-confirmation]');

function setWriteState(write) {
    if (confirmation) {
        confirmation.hidden = !write;
        const checkbox = confirmation.querySelector('input');
        if (checkbox) checkbox.required = write;
    }
    if (submit) submit.disabled = write && submit.dataset.readonlyMode === '1';
}

function showFields() {
    const option = operation?.selectedOptions[0];
    if (!option) return;
    const { method, path, body, readonly } = option.dataset;
    document.querySelector('#operation-path').textContent = [method, path].join(' ');
    document.querySelector('#operation-body').hidden = body !== '1';
    document.querySelector('#path-parameters').hidden = !path.includes('{');
    const query = document.querySelector('#query-parameters');
    if (query) query.hidden = method === 'RPC';
    setWriteState(readonly !== '1');
}
if (operation) {
    operation.addEventListener('change', showFields);
    showFields();
}
const rawMethod = document.querySelector('#raw-method');
if (rawMethod) {
    const rawProvider = document.querySelector('#raw-provider');
    const rawEndpoint = document.querySelector('#raw-endpoint');
    const readOperations = JSON.parse(document.querySelector('#raw-form').dataset.rpcReads);
    const update = () => {
        const read = rawMethod.value === 'GET' || (rawMethod.value === 'RPC' && (readOperations[rawProvider.value] || []).includes(rawEndpoint.value.trim()));
        setWriteState(!read);
    };
    rawMethod.addEventListener('change', update);
    rawProvider.addEventListener('change', update);
    rawEndpoint.addEventListener('input', update);
    update();
}

document.querySelectorAll('[data-resource-search]').forEach(input => {
    const table = document.getElementById(input.dataset.resourceSearch);
    if (!table) return;
    const group = document.querySelector('[data-resource-filters="' + table.id + '"]');
    let kind = '';
    const filter = () => {
        const query = input.value.toLocaleLowerCase().trim();
        table.querySelectorAll('[data-resource-row]').forEach(row => {
            row.hidden = !(row.dataset.search.includes(query) && (!kind || row.dataset.kind === kind));
        });
    };
    input.addEventListener('input', filter);
    if (group) group.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
        kind = button.dataset.kind;
        group.querySelectorAll('button').forEach(item => item.classList.toggle('selected', item === button));
        filter();
    }));
});

function formatTimes(root = document) {
    root.querySelectorAll('time[data-timestamp]').forEach(element => {
        const date = new Date(element.dataset.timestamp.replace(' ', 'T') + 'Z');
        if (!Number.isNaN(date.getTime())) {
            element.textContent = new Intl.DateTimeFormat(document.documentElement.lang, { dateStyle: 'short', timeStyle: 'short', timeZone: document.documentElement.dataset.timezone || 'Europe/Berlin' }).format(date);
        }
    });
}
formatTimes();
