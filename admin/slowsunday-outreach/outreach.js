(function () {
    'use strict';

    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var notice = document.getElementById('ssoNotice');
    var noticeTimer = null;
    var openPanels = new Set();

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function call(action, payload) {
        return fetch('api.php?action=' + encodeURIComponent(action), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({}, payload, { csrf_token: csrf })),
        }).then(function (res) {
            if (res.status === 401) {
                window.location.href = '../login.php';
                throw new Error('signed out');
            }
            return res.json();
        }).catch(function (err) {
            return { success: false, message: 'The request failed: ' + err.message };
        });
    }

    // The notice floats at the bottom of the window so it is seen wherever the button was; a failure stays until clicked.
    function notify(result) {
        clearTimeout(noticeTimer);
        notice.textContent = result.message || (result.success ? 'Done.' : 'Something went wrong.');
        notice.classList.toggle('sso-bad', !result.success);
        notice.hidden = false;
        if (result.success) noticeTimer = setTimeout(function () { notice.hidden = true; }, Math.max(6000, notice.textContent.length * 60));
    }
    notice.addEventListener('click', function () { notice.hidden = true; });

    // The lists are drawn by the server, so after a change they are fetched again in place and the scroll position stays.
    function refresh() {
        if (window.adminLiveFilters) window.adminLiveFilters.refresh();
        else window.location.reload();
    }

    // A button that sends an email or deletes a creator turns into an inline question with Yes and Cancel, so neither happens on one click.
    function askFirst(button, onYes) {
        var holder = el('span', 'sso-ask');
        var yes = el('button', 'btn sso-btn sso-btn-danger sso-small', 'Yes');
        var no = el('button', 'btn sso-btn sso-btn-ghost sso-small', 'Cancel');
        yes.type = no.type = 'button';
        holder.append(button.dataset.ask + ' ', yes, ' ', no);
        button.hidden = true;
        button.after(holder);
        no.addEventListener('click', function () { holder.remove(); button.hidden = false; });
        yes.addEventListener('click', function () { holder.remove(); button.hidden = false; onYes(); });
    }

    function busy(buttons, on) {
        buttons.forEach(function (b) { b.disabled = on; });
    }

    function loadLog(panel) {
        var list = panel.querySelector('[data-log]');
        call('log', { id: panel.dataset.creator }).then(function (r) {
            list.replaceChildren();
            var entries = r.entries || [];
            if (!entries.length) {
                list.append(el('li', 'sso-sub', 'Nothing logged yet.'));
            }
            entries.forEach(function (entry) {
                list.append(el('li', '', entry.created_at + '  ' + entry.action + (entry.details ? ': ' + entry.details : '')));
            });
        });
    }

    function setPanel(id, open) {
        var panelRow = document.getElementById('panel-' + id);
        var row = document.querySelector('.sso-row[data-id="' + id + '"]');
        if (!panelRow || !row) {
            openPanels.delete(id);
            return;
        }
        panelRow.hidden = !open;
        row.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            openPanels.add(id);
            loadLog(panelRow.querySelector('.sso-panel'));
        } else {
            openPanels.delete(id);
        }
    }

    function toggleRow(row) {
        setPanel(row.dataset.id, row.getAttribute('aria-expanded') !== 'true');
    }

    // Panels that were open before the lists were redrawn open again, showing the creator's new state.
    document.addEventListener('admin:live-update', function () {
        Array.from(openPanels).forEach(function (id) { setPanel(id, true); });
    });

    function followUp(panel) {
        return call('follow_up', {
            id: panel.dataset.creator,
            subject: panel.querySelector('.sso-fu-subject').value,
            body: panel.querySelector('.sso-fu-body').value,
        });
    }

    function panelAction(panel, button) {
        var id = panel.dataset.creator;
        var what = button.dataset.do;
        var fields = { subject: panel.querySelector('.sso-subject'), body: panel.querySelector('.sso-body') };
        var done = function () { button.disabled = false; };
        button.disabled = true;

        if (what === 'draft') {
            call('draft', { id: id }).then(function (r) {
                if (r.success) {
                    fields.subject.value = r.subject;
                    fields.body.value = r.body;
                }
                notify(r);
            }).then(done);
        } else if (what === 'save') {
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value }).then(notify).then(done);
        } else if (what === 'send') {
            // The edited text is saved first so the email that goes out is exactly what is on screen.
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value }).then(function (saved) {
                return saved.success ? call('send', { id: id }) : saved;
            }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        } else if (what === 'write_followup') {
            call('write_followup', { id: id }).then(function (r) {
                if (r.success) {
                    panel.querySelector('.sso-fu-subject').value = r.subject;
                    panel.querySelector('.sso-fu-body').value = r.body;
                }
                notify(r);
            }).then(done);
        } else if (what === 'follow_up') {
            followUp(panel).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        } else if (what === 'delete') {
            call('delete', { id: id }).then(function (r) {
                notify(r);
                if (r.success) {
                    openPanels.delete(id);
                    refresh();
                }
            }).then(done);
        } else if (what === 'codes') {
            call('make_codes', { id: id }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        } else if (what === 'copy') {
            var codes = Array.from(panel.querySelectorAll('.sso-code')).map(function (code) { return code.textContent; });
            var copied = navigator.clipboard ? navigator.clipboard.writeText(codes.join('\n')) : Promise.reject(new Error('no clipboard'));
            copied.then(function () {
                notify({ success: true, message: 'Copied ' + codes.length + (codes.length === 1 ? ' code.' : ' codes.') });
            }, function () {
                notify({ success: false, message: 'The codes could not be copied. Select them and copy them by hand.' });
            }).then(done);
        } else if (what === 'copy_link') {
            var link = panel.querySelector('.sso-link').textContent;
            var written = navigator.clipboard ? navigator.clipboard.writeText(link) : Promise.reject(new Error('no clipboard'));
            written.then(function () {
                notify({ success: true, message: 'Copied the link.' });
            }, function () {
                notify({ success: false, message: 'The link could not be copied. Select it and copy it by hand.' });
            }).then(done);
        } else {
            call('set_status', { id: id, status: what }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        }
    }

    // Cold emails that leave in a quick burst look like spam to mail providers, so Send all waits this long between them.
    var SEND_GAP_MS = 15000;

    // Each follow-up is its own request, so none runs long, with a short gap for the YouTube and Gemini limits.
    var WRITE_GAP_MS = 2000;

    function wait(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    // Draft all, Send all and Write all follow-ups go through the creators one at a time with the same calls as each creator's own buttons, so every check still applies.
    function bulk(button) {
        var following = button.dataset.bulk === 'follow_up';
        var sending = button.dataset.bulk === 'send' || following;
        var writing = button.dataset.bulk === 'write';
        var gap = writing ? WRITE_GAP_MS : sending ? SEND_GAP_MS : 0;
        var verbs = writing ? ['Writing ', 'Wrote '] : sending ? ['Sending ', 'Sent '] : ['Drafting ', 'Drafted '];
        var rows = following || writing ? Array.from(document.querySelectorAll('#creators-sent .sso-row[' + (writing ? 'data-write' : 'data-due') + '="1"]')) : Array.from(document.querySelectorAll('#creators-new .sso-row')).filter(function (row) {
            return sending ? row.dataset.status === 'drafted' && row.dataset.drafted === '1' : row.dataset.status === 'new' || row.dataset.status === 'drafted';
        });
        // Send all stops at what is left of today's limit; the server refuses any send past it as well.
        if (sending && !following) rows = rows.slice(0, parseInt(button.dataset.limit, 10) || 0);
        var stopped = false;
        var bulkButtons = Array.from(document.querySelectorAll('[data-bulk]'));
        var failed = [];
        var doneCount = 0;
        busy(bulkButtons, true);
        rows.reduce(function (chain, row, i) {
            return chain.then(function () {
                return gap && i > 0 && !stopped ? wait(gap) : null;
            }).then(function () {
                if (stopped) return null;
                clearTimeout(noticeTimer);
                notice.textContent = verbs[0] + (i + 1) + ' of ' + rows.length + '...' + (gap ? ' Keep this page open.' : '');
                notice.classList.remove('sso-bad');
                notice.hidden = false;
                var request = following ? followUp(document.querySelector('#panel-' + row.dataset.id + ' .sso-panel')) : call(writing ? 'write_followup' : sending ? 'send' : 'draft', { id: row.dataset.id });
                return request.then(function (r) {
                    if (r.success) doneCount++;
                    else if (r.error === 'daily_limit') stopped = true;
                    if (!r.success) failed.push(row.querySelector('.sso-name strong').textContent + ': ' + (r.message || 'failed'));
                });
            });
        }, Promise.resolve()).then(function () {
            var message = verbs[1] + doneCount + ' of ' + rows.length + '.';
            if (failed.length) message += ' Not done: ' + failed.join('; ');
            notify({ success: failed.length === 0, message: message });
            busy(bulkButtons, false);
            refresh();
        });
    }

    function find(button) {
        button.disabled = true;
        call('find', { game: button.dataset.game, audience: button.dataset.find }).then(function (r) {
            notify(r);
            if (r.success) refresh();
            button.disabled = false;
        });
    }

    function candidateAction(row, button) {
        var buttons = row.querySelectorAll('[data-cand]');
        var payload = { id: row.dataset.candidate };
        if (button.dataset.cand === 'add') payload.email = row.querySelector('.sso-cand-email').value;
        busy(buttons, true);
        call(button.dataset.cand === 'add' ? 'add_candidate' : 'hide_candidate', payload).then(function (r) {
            notify(r);
            if (r.success) refresh();
            else busy(buttons, false);
        });
    }

    // One listener serves every row and button, including the ones in lists that are redrawn after each change.
    document.addEventListener('click', function (e) {
        var row = e.target.closest('.sso-row');
        // Controls in the row keep their own click, and dragging across the row to copy its text does not toggle it.
        if (row && !e.target.closest('a, button, input, select, textarea, label') && String(window.getSelection()) === '') {
            toggleRow(row);
            return;
        }

        var button = e.target.closest('button');
        if (!button || button.disabled) return;

        if (button.dataset.do) {
            var panel = button.closest('.sso-panel');
            if (button.dataset.ask) askFirst(button, function () { panelAction(panel, button); });
            else panelAction(panel, button);
        } else if (button.dataset.bulk) {
            askFirst(button, function () { bulk(button); });
        } else if (button.dataset.cand) {
            candidateAction(button.closest('[data-candidate]'), button);
        } else if (button.dataset.find) {
            find(button);
        }
    });

    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('sso-row')) {
            e.preventDefault();
            toggleRow(e.target);
        }
    });

    function submitForm(form, action, payload) {
        var button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        call(action, payload).then(function (r) {
            notify(r);
            button.disabled = false;
            if (r.success) {
                form.reset();
                refresh();
            }
        });
    }

    document.getElementById('addForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var f = e.target;
        submitForm(f, 'add', { name: f.name.value, email: f.email.value, channel_url: f.channel_url.value, game: f.game.value, audience: f.audience.value, note: f.note.value });
    });

    document.getElementById('importForm').addEventListener('submit', function (e) {
        e.preventDefault();
        submitForm(e.target, 'import', { csv: document.getElementById('importCsv').value });
    });
})();
