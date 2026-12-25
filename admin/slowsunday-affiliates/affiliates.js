(function () {
    'use strict';

    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var notice = document.getElementById('ssaNotice');

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function notify(result) {
        notice.textContent = result.message || (result.success ? 'Done.' : 'Something went wrong.');
        notice.classList.toggle('ssa-bad', !result.success);
        notice.hidden = false;
    }
    notice.addEventListener('click', function () { notice.hidden = true; });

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

    function run(button, note) {
        var row = button.closest('[data-affiliate]');
        var buttons = row.querySelectorAll('[data-do]');
        var payload = { id: row.dataset.affiliate };
        if (button.dataset.do === 'mark_paid') {
            payload.amount_cents = row.dataset.cents;
            payload.note = note;
        }
        buttons.forEach(function (b) { b.disabled = true; });
        call(button.dataset.do, payload).then(function (r) {
            notify(r);
            buttons.forEach(function (b) { b.disabled = false; });
            // The tables are drawn by the server, so they are fetched again even after a refusal, which means they are out of date.
            if (window.adminLiveFilters) window.adminLiveFilters.refresh();
            else window.location.reload();
        });
    }

    // Every button asks first, so no email leaves and no payout is recorded on one click.
    document.addEventListener('click', function (e) {
        var button = e.target.closest('button[data-do]');
        if (!button || button.disabled) return;

        var holder = el('span', 'ssa-ask');
        var yes = el('button', 'btn ssa-btn', 'Yes');
        var no = el('button', 'btn ssa-btn ssa-btn-ghost', 'Cancel');
        yes.type = no.type = 'button';
        var note = null;
        holder.append(button.dataset.ask + ' ');
        if (button.dataset.do === 'mark_paid') {
            note = el('input', 'ssa-input');
            note.type = 'text';
            note.maxLength = 255;
            note.placeholder = 'Note, such as the PayPal reference';
            holder.append(note, ' ');
        }
        holder.append(yes, ' ', no);

        var siblings = Array.from(button.parentNode.querySelectorAll('[data-do]'));
        siblings.forEach(function (b) { b.hidden = true; });
        button.parentNode.append(holder);
        var close = function () {
            holder.remove();
            siblings.forEach(function (b) { b.hidden = false; });
        };
        no.addEventListener('click', close);
        yes.addEventListener('click', function () { close(); run(button, note ? note.value : ''); });
    });
})();
