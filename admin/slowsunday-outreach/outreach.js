(function () {
    'use strict';

    var csrf = document.querySelector('meta[name="csrf-token"]').content;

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

    function notify(box, result) {
        box.textContent = result.message || (result.success ? 'Done.' : 'Something went wrong.');
        box.classList.toggle('sso-bad', !result.success);
        box.hidden = false;
        box.scrollIntoView({ block: 'nearest' });
    }

    // The notice is kept across the reload so partial-failure messages stay readable.
    function reload(tab, result, game) {
        if (result) sessionStorage.setItem('ssoNotice', JSON.stringify({ tab: tab, result: result }));
        var url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        if (game) url.searchParams.set('game', game);
        window.location.href = url.toString();
    }

    var notice = document.getElementById('ssoNotice');
    var freeNotice = document.getElementById('ssoFreeNotice');
    var findNotice = document.getElementById('ssoFindNotice');

    var kept = sessionStorage.getItem('ssoNotice');
    if (kept) {
        sessionStorage.removeItem('ssoNotice');
        var saved = JSON.parse(kept);
        notify(saved.tab === 'free-copies' ? freeNotice : saved.tab === 'find' ? findNotice : notice, saved.result);
    }

    // A destructive button turns into an inline question with Yes and Cancel, so nothing is ever sent by one click.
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

    // The submit button stays disabled until the answer comes, and after a success too, since the page then reloads.
    function submitOnce(form, send) {
        var button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        send().then(function (r) {
            if (!r.success) button.disabled = false;
        });
    }

    document.getElementById('addForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var f = e.target;
        submitOnce(f, function () {
            return call('add', {
                name: f.name.value, email: f.email.value, channel_url: f.channel_url.value, game: f.game.value, note: f.note.value,
            }).then(function (r) {
                notify(notice, r);
                if (r.success) reload('creators', r);
                return r;
            });
        });
    });

    document.getElementById('importForm').addEventListener('submit', function (e) {
        e.preventDefault();
        submitOnce(e.target, function () {
            return call('import', { csv: document.getElementById('importCsv').value }).then(function (r) {
                notify(notice, r);
                if (r.success) reload('creators', r);
                return r;
            });
        });
    });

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

    document.querySelectorAll('[data-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            var row = document.getElementById('panel-' + button.dataset.open);
            row.hidden = !row.hidden;
            button.textContent = row.hidden ? 'Open' : 'Close';
            button.setAttribute('aria-expanded', row.hidden ? 'false' : 'true');
            if (!row.hidden) loadLog(row.querySelector('.sso-panel'));
        });
    });

    function handlePanelAction(panel, button) {
        var id = panel.dataset.creator;
        var what = button.dataset.do;
        var first = { subject: panel.querySelector('.sso-subject'), body: panel.querySelector('.sso-body') };
        var follow = { subject: panel.querySelector('.sso-fsubject'), body: panel.querySelector('.sso-fbody') };
        var isFollowup = what === 'draft_followup' || what === 'save_followup' || what === 'send_followup';
        var fields = isFollowup ? follow : first;

        var finish = function (r, reloadAfter) {
            notify(notice, r);
            if (r.success && reloadAfter) reload('creators', r);
        };

        button.disabled = true;
        var done = function () { button.disabled = false; };

        if (what === 'draft' || what === 'draft_followup') {
            call(what, { id: id }).then(function (r) {
                if (r.success) {
                    fields.subject.value = r.subject;
                    fields.body.value = r.body;
                }
                finish(r, false);
            }).then(done);
        } else if (what === 'save' || what === 'save_followup') {
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value, followup: isFollowup }).then(function (r) { finish(r, false); }).then(done);
        } else if (what === 'send' || what === 'send_followup') {
            // The edited text is saved first so the email that goes out is exactly what is on screen.
            call('save_draft', { id: id, subject: fields.subject.value, body: fields.body.value, followup: isFollowup }).then(function (saved) {
                if (!saved.success) return saved;
                return call(what, { id: id });
            }).then(function (r) { finish(r, true); }).then(done);
        } else {
            call('set_status', { id: id, status: what }).then(function (r) { finish(r, true); }).then(done);
        }
    }

    document.querySelectorAll('.sso-panel [data-do]').forEach(function (button) {
        var panel = button.closest('.sso-panel');
        button.addEventListener('click', function () {
            if (button.dataset.ask) {
                askFirst(button, function () { handlePanelAction(panel, button); });
            } else {
                handlePanelAction(panel, button);
            }
        });
    });

    document.getElementById('giveForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var games = Array.prototype.map.call(e.target.querySelectorAll('input[name="games"]:checked'), function (box) { return box.value; });
        submitOnce(e.target, function () {
            return call('give', { email: document.getElementById('giveEmail').value, games: games, note: document.getElementById('giveNote').value }).then(function (r) {
                notify(freeNotice, r);
                if (r.success) reload('free-copies', r);
                return r;
            });
        });
    });

    document.querySelectorAll('[data-revoke]').forEach(function (button) {
        button.addEventListener('click', function () {
            askFirst(button, function () {
                call('revoke', { id: button.dataset.revoke }).then(function (r) {
                    notify(freeNotice, r);
                    if (r.success) reload('free-copies', r);
                });
            });
        });
    });

    var findGame = document.getElementById('findGame');
    findGame.addEventListener('change', function () { reload('find', null, findGame.value); });

    document.getElementById('findForm').addEventListener('submit', function (e) {
        e.preventDefault();
        submitOnce(e.target, function () {
            return call('find', { game: findGame.value }).then(function (r) {
                notify(findNotice, r);
                if (r.success) reload('find', r, findGame.value);
                return r;
            });
        });
    });

    document.querySelectorAll('[data-candidate]').forEach(function (row) {
        var buttons = row.querySelectorAll('[data-cand]');
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                var emailBox = row.querySelector('.sso-cand-email');
                var payload = { id: row.dataset.candidate };
                if (button.dataset.cand === 'add' && emailBox) payload.email = emailBox.value;
                buttons.forEach(function (b) { b.disabled = true; });
                call(button.dataset.cand === 'add' ? 'add_candidate' : 'hide_candidate', payload).then(function (r) {
                    notify(findNotice, r);
                    if (r.success) {
                        reload('find', r, findGame.value);
                    } else {
                        buttons.forEach(function (b) { b.disabled = false; });
                    }
                });
            });
        });
    });
})();
