const operation = document.querySelector('#operation');

function showFields() {
    const option = operation.selectedOptions[0];
    if (!option) return;
    const { method, path, body } = option.dataset;
    document.querySelector('#operation-path').textContent = [method, path].join(' ');
    document.querySelector('#operation-body').hidden = body !== '1';
    document.querySelector('#path-parameters').hidden = !path.includes('{');
    const query = document.querySelector('#query-parameters');
    if (query) query.hidden = method === 'RPC';
}

if (operation) {
    operation.addEventListener('change', showFields);
    showFields();
}
