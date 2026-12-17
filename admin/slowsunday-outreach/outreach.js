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

    // A button that sends an email turns into an inline question with Yes and Cancel, so nothing goes out on one click.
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
        var row = document.getElementById('panel-' + id);
        var button = document.querySelector('[data-open="' + id + '"]');
        if (!row || !button) {
            openPanels.delete(id);
            return;
        }
        row.hidden = !open;
        button.textContent = open ? 'Close' : 'Open';
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            openPanels.add(id);
            loadLog(row.querySelector('.sso-panel'));
        } else {
            openPanels.delete(id);
        }
    }

    // Panels that were open before the lists were redrawn open again, showing the creator's new state.
    document.addEventListener('admin:live-update', function () {
        Array.from(openPanels).forEach(function (id) { setPanel(id, true); });
    });

    function panelAction(panel, button) {
        var id = panel.dataset.creator;
        var what = button.dataset.do;
        var isFollowup = what === 'draft_followup' || what === 'save_followup' || what === 'send_followup';
        var fields = isFollowup
            ? { subject: panel.querySelector('.sso-fsubject'), body: panel.querySelector('.sso-fbody') }
            : { subject: panel.querySelector('.sso-subject'), body: panel.querySelector('.sso-body') };
        var done = function () { button.disabled = false; };
        button.disabled = true;

        if (what === 'draft' || what === 'draft_followup') {
            call(what, { id: id }).then(function (r) {
                if (r.success) {
                    fields.subject.value = r.subject;
                    fields.body.value = r.body;
                }
                notify(r);
            }).then(done);
        } else if (what === 'save' || what === 'save_followup') {
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value, followup: isFollowup }).then(notify).then(done);
        } else if (what === 'send' || what === 'send_followup') {
            // The edited text is saved first so the email that goes out is exactly what is on screen.
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value, followup: isFollowup }).then(function (saved) {
                return saved.success ? call(what, { id: id }) : saved;
            }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        } else if (what === 'giveaway') {
            call('giveaway', { id: id, emails: panel.querySelector('.sso-winners').value }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        } else {
            call('set_status', { id: id, status: what }).then(function (r) {
                notify(r);
                if (r.success) refresh();
            }).then(done);
        }
    }

    function find(button) {
        button.disabled = true;
        call('find', { game: button.dataset.game }).then(function (r) {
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

    // One listener serves every button, including the ones in lists that are redrawn after each change.
    document.addEventListener('click', function (e) {
        var button = e.target.closest('button');
        if (!button || button.disabled) return;

        if (button.dataset.open) {
            setPanel(button.dataset.open, button.getAttribute('aria-expanded') !== 'true');
        } else if (button.dataset.do) {
            var panel = button.closest('.sso-panel');
            if (button.dataset.ask) askFirst(button, function () { panelAction(panel, button); });
            else panelAction(panel, button);
        } else if (button.dataset.cand) {
            candidateAction(button.closest('[data-candidate]'), button);
        } else if (button.id === 'findButton') {
            find(button);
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
        submitForm(f, 'add', { name: f.name.value, email: f.email.value, channel_url: f.channel_url.value, game: f.game.value, note: f.note.value });
    });

    document.getElementById('importForm').addEventListener('submit', function (e) {
        e.preventDefault();
        submitForm(e.target, 'import', { csv: document.getElementById('importCsv').value });
    });
})();
