// The uploader on the catch-up bookkeeping pages: each file is sent and read on its own, a few at a time, and its result shows beside its name.
(function () {
    'use strict';

    var root = document.getElementById('cuUp');
    if (!root) { return; }

    var api = root.dataset.api;
    var maxFiles = parseInt(root.dataset.maxFiles, 10);
    var maxBytes = parseInt(root.dataset.maxBytes, 10);
    var AT_ONCE = 3;

    var pick = document.getElementById('cuPick');
    var drop = document.getElementById('cuDrop');
    var kinds = document.getElementById('cuKinds');
    var list = document.getElementById('cuFiles');
    var note = document.getElementById('cuNote');
    var go = document.getElementById('cuGo');
    var goText = document.getElementById('cuGoText');
    var goLabel = goText.textContent;
    var tally = document.getElementById('cuTally');
    var errorBox = document.getElementById('cuError');
    var trap = root.querySelector('[data-bot-trap]');

    var ICONS = {
        done: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>',
        failed: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16.5v.5"/></svg>',
        queued: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 7v5l3 2"/></svg>',
        x: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>'
    };

    // A job token kept in the address lets a visitor come back from their books to add files.
    var params = new URLSearchParams(location.search);
    var token = /^[a-f0-9]{48}$/.test(params.get('job') || '') ? params.get('job') : null;
    var starting = null;
    var items = [];
    var running = 0;
    var building = false;

    function showError(message) {
        errorBox.textContent = message || '';
        errorBox.hidden = !message;
    }

    function post(path, fields) {
        var body = new FormData();
        Object.keys(fields).forEach(function (key) { body.append(key, fields[key]); });
        return fetch(api + path, { method: 'POST', body: body }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (data) {
                if (!data) { throw new Error('The server did not answer properly. Please try again.'); }
                if (!data.ok) { var error = new Error(data.message || 'Something went wrong.'); error.code = data.error; throw error; }
                return data;
            });
        });
    }

    function ensureJob() {
        if (token) { return Promise.resolve(token); }
        if (!starting) {
            starting = post('start.php', { audience: root.dataset.audience, website: trap ? trap.value : '' }).then(function (data) {
                token = data.job;
                return token;
            }).catch(function (error) { starting = null; throw error; });
        }
        return starting;
    }

    function describe(item) {
        if (item.state === 'queued') { return 'Waiting'; }
        if (item.state === 'reading') { return 'Reading'; }
        var file = item.result || {};
        if (item.state === 'failed' || file.status === 'failed' || file.status === 'skipped') {
            return item.error || file.message || 'This file could not be read.';
        }
        if (file.kind === 'receipt') { return 'Receipt read'; }
        var text = file.lines + (file.lines === 1 ? ' transaction' : ' transactions');
        if (file.check === 'balanced') { text += ', adds up to its closing balance'; }
        if (file.check === 'off') { text += ', does not add up to its closing balance'; }
        return file.message ? text + '. ' + file.message : text;
    }

    function stateClass(item) {
        if (item.state === 'done' && item.result && item.result.status !== 'done') { return 'is-' + item.result.status; }
        return 'is-' + item.state;
    }

    function render() {
        list.hidden = items.length === 0;
        kinds.hidden = items.length > 0;
        drop.classList.toggle('is-compact', items.length > 0);
        drop.querySelector('.cu-drop-title').textContent = items.length > 0 ? 'Drop more files here' : 'Drop your files here';

        list.innerHTML = '';
        // Files that need attention come first, so a problem is never hidden below the fold of a long list.
        var rank = function (item) {
            var cls = stateClass(item);
            return cls === 'is-failed' || cls === 'is-skipped' ? 0 : (cls === 'is-reading' ? 1 : (cls === 'is-queued' ? 2 : 3));
        };
        items.slice().sort(function (a, b) { return rank(a) - rank(b); }).forEach(function (item) {
            var row = document.createElement('li');
            row.className = 'cu-file ' + stateClass(item);

            var mark = document.createElement('span');
            mark.className = 'cu-file-mark';
            mark.innerHTML = item.state === 'reading' ? '<span class="cu-spin"></span>'
                : (stateClass(item) === 'is-done' ? ICONS.done : (item.state === 'queued' ? ICONS.queued : ICONS.failed));

            var text = document.createElement('div');
            var name = document.createElement('div');
            name.className = 'cu-file-name';
            name.textContent = item.name;
            var info = document.createElement('div');
            info.className = 'cu-file-note';
            info.textContent = describe(item);
            text.appendChild(name);
            text.appendChild(info);

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'cu-file-x';
            remove.setAttribute('aria-label', 'Remove ' + item.name);
            remove.innerHTML = ICONS.x;
            remove.hidden = item.state === 'reading' || building || !!(item.result && item.result.locked);
            remove.addEventListener('click', function () { removeItem(item); });

            row.appendChild(mark);
            row.appendChild(text);
            row.appendChild(remove);
            list.appendChild(row);
        });

        var busy = items.filter(function (item) { return item.state === 'queued' || item.state === 'reading'; }).length;
        var usable = items.filter(function (item) { return item.state === 'done' && item.result && item.result.status === 'done'; });
        var lines = usable.reduce(function (sum, item) { return sum + (item.result.lines || 0); }, 0);
        var withLines = usable.some(function (item) { return item.result.kind !== 'receipt'; });

        go.disabled = building || busy > 0 || !withLines;
        if (building) {
            tally.textContent = 'Starting your books...';
        } else if (busy > 0) {
            tally.textContent = 'Reading ' + busy + (busy === 1 ? ' file' : ' files') + '. Most take under a minute each.';
        } else if (usable.length > 0 && !withLines) {
            tally.textContent = 'Receipts alone are not enough. Add a bank statement or a bank export.';
        } else if (usable.length > 0) {
            var receipts = usable.filter(function (item) { return item.result.kind === 'receipt'; }).length;
            tally.textContent = usable.length + (usable.length === 1 ? ' file' : ' files') + ' read: ' + lines.toLocaleString() + (lines === 1 ? ' transaction' : ' transactions')
                + (receipts > 0 ? ' and ' + receipts + (receipts === 1 ? ' receipt' : ' receipts') : '') + '. Add more, or build your books.';
        } else {
            tally.textContent = 'Add at least one bank statement or bank export to start.';
        }
    }

    function removeItem(item) {
        items = items.filter(function (other) { return other !== item; });
        render();
        if (item.result && item.result.id && token) {
            post('remove.php', { job: token, file: item.result.id }).catch(function (error) {
                // A file the server keeps goes back in the list, with the reason it stays.
                if (error.code === 'paid_file') {
                    item.result.locked = true;
                    items.push(item);
                    render();
                    showError(error.message);
                }
            });
        }
    }

    function pump() {
        while (running < AT_ONCE) {
            var next = items.filter(function (item) { return item.state === 'queued'; })[0];
            if (!next) { break; }
            running++;
            next.state = 'reading';
            send(next);
        }
        render();
    }

    function send(item) {
        ensureJob().then(function (job) {
            return post('file.php', { job: job, file: item.file });
        }).then(function (data) {
            item.state = 'done';
            item.result = data.file || { status: 'done', kind: 'statement', lines: 0 };
            // The same file added twice is kept once.
            if (data.duplicate) {
                var twin = items.filter(function (other) { return other !== item && other.result && data.file && other.result.id === data.file.id; })[0];
                if (twin) { items = items.filter(function (other) { return other !== item; }); }
            }
        }).catch(function (error) {
            item.state = 'failed';
            item.error = error.message;
            // A refusal that applies to every file is shown once, above the button, and the rest of the queue is dropped.
            if (error.code === 'too_many' || error.code === 'unavailable' || error.code === 'not_found') {
                items.forEach(function (other) { if (other.state === 'queued') { other.state = 'failed'; other.error = 'Not read.'; } });
                showError(error.message);
            }
        }).then(function () {
            item.file = null;
            running--;
            pump();
        });
    }

    function addFiles(fileList) {
        showError('');
        var added = 0;
        Array.prototype.forEach.call(fileList, function (file) {
            if (items.length >= maxFiles) {
                showError('One set of books takes up to ' + maxFiles + ' files. The rest were left out.');
                return;
            }
            var same = items.some(function (item) { return item.name === file.name && item.size === file.size; });
            if (same) { return; }
            var item = { name: file.name, size: file.size, file: file, state: 'queued', result: null, error: null };
            if (file.size > maxBytes) {
                item.state = 'failed';
                item.error = 'This file is too large. The limit is ' + Math.round(maxBytes / 1048576) + ' MB.';
                item.file = null;
            } else if (file.size === 0) {
                item.state = 'failed';
                item.error = 'This file is empty.';
                item.file = null;
            }
            items.push(item);
            added++;
        });
        if (added > 0) { pump(); }
    }

    pick.addEventListener('change', function () {
        addFiles(pick.files);
        pick.value = '';
    });

    drop.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); pick.click(); }
    });

    ['dragenter', 'dragover'].forEach(function (type) {
        root.addEventListener(type, function (event) {
            event.preventDefault();
            drop.classList.add('is-over');
        });
    });
    ['dragleave', 'drop'].forEach(function (type) {
        root.addEventListener(type, function (event) {
            event.preventDefault();
            if (type === 'drop' || !root.contains(event.relatedTarget)) { drop.classList.remove('is-over'); }
        });
    });
    root.addEventListener('drop', function (event) {
        if (event.dataTransfer && event.dataTransfer.files.length > 0 && !building) { addFiles(event.dataTransfer.files); }
    });
    // A file dropped beside the box would otherwise open in the tab and lose everything added so far.
    window.addEventListener('dragover', function (event) { event.preventDefault(); });
    window.addEventListener('drop', function (event) { event.preventDefault(); });

    go.addEventListener('click', function () {
        if (go.disabled || !token) { return; }
        building = true;
        showError('');
        goText.textContent = 'Building...';
        render();
        post('build.php', { job: token, business: note.value.trim() }).then(function () {
            location.href = root.dataset.books + '?job=' + token;
        }).catch(function (error) {
            building = false;
            goText.textContent = goLabel;
            showError(error.message);
            render();
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (running > 0) { event.preventDefault(); event.returnValue = ''; }
    });

    if (token) {
        fetch(api + 'files.php?job=' + token).then(function (response) { return response.json(); }).then(function (data) {
            if (!data.ok) { token = null; return; }
            note.value = data.business || '';
            goLabel = goLabel.replace(/^Build/, 'Rebuild');
            goText.textContent = goLabel;
            data.files.forEach(function (file) {
                items.push({ name: file.name, size: -1, file: null, state: 'done', result: file, error: null });
            });
            render();
        }).catch(function () { token = null; });
    }

    render();
})();
