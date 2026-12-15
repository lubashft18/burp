const form = document.querySelector('#upload-form');
const input = document.querySelector('#file-input');
const dropArea = document.querySelector('#drop-area');
const button = document.querySelector('#submit-button');
const result = document.querySelector('#result');
const flagBox = document.querySelector('#flag-box');
const copyButton = document.querySelector('#copy-flag');

function updateFile() {
    const file = input.files[0];
    document.querySelector('#file-label').textContent = file ? file.name : 'Drop a file here';
    document.querySelector('#file-detail').textContent = file
        ? `${file.size.toLocaleString()} bytes · click to change`
        : 'or browse your files';
    dropArea.classList.toggle('has-file', Boolean(file));
}

input.addEventListener('change', updateFile);
for (const event of ['dragenter', 'dragover']) {
    dropArea.addEventListener(event, (e) => {
        e.preventDefault();
        dropArea.classList.add('dragging');
    });
}
for (const event of ['dragleave', 'drop']) {
    dropArea.addEventListener(event, (e) => {
        e.preventDefault();
        dropArea.classList.remove('dragging');
    });
}
dropArea.addEventListener('drop', (e) => {
    if (e.dataTransfer.files.length) {
        const transfer = new DataTransfer();
        transfer.items.add(e.dataTransfer.files[0]);
        input.files = transfer.files;
        updateFile();
    }
});

form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!input.files.length) return;
    button.disabled = true;
    button.firstElementChild.textContent = 'Checking file…';
    result.hidden = true;
    flagBox.hidden = true;
    document.querySelector('#flag-value').textContent = '';
    try {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
        const data = await response.json();
        const titles = { solved: 'Filter bypassed.', accepted: 'Upload accepted.', blocked: 'Upload blocked.', error: 'Upload unsuccessful.' };
        result.dataset.status = data.status;
        document.querySelector('#result-title').textContent = titles[data.status] || 'Upload unsuccessful.';
        document.querySelector('#result-indicator').textContent = data.status === 'solved' ? '⚑' : data.status === 'accepted' ? '✓' : '!';
        document.querySelector('#result-message').textContent = data.message;
        if (data.status === 'solved' && data.flag) {
            document.querySelector('#flag-value').textContent = data.flag;
            flagBox.hidden = false;
            copyButton.textContent = 'Copy flag';
        }
    } catch {
        result.dataset.status = 'error';
        document.querySelector('#result-title').textContent = 'Connection interrupted.';
        document.querySelector('#result-indicator').textContent = '!';
        document.querySelector('#result-message').textContent = 'Could not read the server response. Check your connection and try again.';
    } finally {
        result.hidden = false;
        button.disabled = false;
        button.firstElementChild.textContent = 'Upload file';
    }
});

copyButton.addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(document.querySelector('#flag-value').textContent);
        copyButton.textContent = 'Copied!';
    } catch {
        copyButton.textContent = 'Select the flag to copy';
    }
});
