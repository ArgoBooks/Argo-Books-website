// Fills in the books page: drives the build when the books are not finished, then draws the totals, the chart, the categories and the transactions.
(function () {
    'use strict';

    const app = document.getElementById('cuApp');
    if (!app) { return; }

    const api = app.dataset.api;
    const home = app.dataset.home;
    const previewRows = parseInt(app.dataset.previewRows, 10);
    const params = new URLSearchParams(location.search);
    const sample = params.get('sample') === '1';
    const token = /^[a-f0-9]{48}$/.test(params.get('job') || '') ? params.get('job') : null;
    const FIRST = 25;
    const PAGE = 100;

    const $ = (id) => document.getElementById(id);
    const ICON = {
        check: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>',
        warn: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16.5v.5"/></svg>',
        lock: '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
        flag: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16.5v.5"/></svg>',
        clip: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.5 12.5 21a5.5 5.5 0 0 1-7.8-7.8L13.5 4.5a3.7 3.7 0 0 1 5.2 5.2l-8.6 8.6a1.8 1.8 0 0 1-2.6-2.6l8-8"/></svg>'
    };

    let data = null;
    let filter = 'all';
    let query = '';
    let shown = FIRST;

    const esc = (text) => String(text == null ? '' : text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function money(amount, digits, currency) {
        try {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency: currency || data.summary.currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(amount);
        } catch (error) {
            return amount.toFixed(digits);
        }
    }

    function day(iso, withYear) {
        const date = new Date(iso + 'T00:00:00');
        return date.toLocaleDateString(undefined, withYear ? { year: 'numeric', month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric' });
    }

    function toast(message) {
        const box = $('cuToast');
        box.textContent = message;
        box.hidden = false;
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => { box.hidden = true; }, 3200);
    }

    function post(path, fields) {
        const body = new FormData();
        Object.keys(fields).forEach((key) => body.append(key, fields[key]));
        return fetch(api + path, { method: 'POST', body: body }).then((response) => response.json().catch(() => null)).then((answer) => {
            if (!answer) { throw new Error('The server did not answer properly. Please try again.'); }
            if (!answer.ok) { const error = new Error(answer.message || 'Something went wrong.'); error.code = answer.error; throw error; }
            return answer;
        });
    }

    function missing(title, text, link, label) {
        $('cuWait').hidden = true;
        $('cuBooks').hidden = true;
        $('cuMissing').hidden = false;
        $('cuSub').textContent = '';
        if (title) { $('cuMissingTitle').textContent = title; }
        if (text) { $('cuMissingText').textContent = text; }
        if (link) { $('cuMissingLink').href = link; $('cuMissingLink').textContent = label; }
    }

    // ---------- Building ----------

    function progress(share) {
        const percent = Math.max(4, Math.round(share * 100));
        $('cuBar').style.width = percent + '%';
        $('cuBar').parentNode.setAttribute('aria-valuenow', percent);
        $('cuStep1').classList.add('is-done');
        $('cuStep2').classList.toggle('is-done', share >= 0.1);
        $('cuStep3').classList.toggle('is-done', share >= 1);
    }

    function build(tries) {
        $('cuWait').hidden = false;
        $('cuSub').textContent = 'Building your books...';
        post('build.php', { job: token }).then((answer) => {
            progress(answer.progress || 0);
            if (answer.lines) {
                $('cuWaitText').textContent = 'Sorting ' + answer.lines.toLocaleString() + ' transactions into categories. This usually takes under a minute.';
            }
            if (answer.done) {
                load();
            } else if (answer.wait > 0) {
                $('cuWaitText').textContent = 'The sorting service is busy, so this takes a little longer. Trying again in a moment.';
                setTimeout(() => build(0), answer.wait * 1000);
            } else {
                build(0);
            }
        }).catch((error) => {
            if (error.code === 'too_many_lines') {
                missing('Too many transactions for one set of books', error.message, home + '?job=' + token, 'Change the files');
            } else if (error.code === 'nothing_to_build' || error.code === 'not_found') {
                missing('There is nothing to build yet', error.message, home + '?job=' + token, 'Add files');
            } else if (tries < 3) {
                setTimeout(() => build(tries + 1), 2500);
            } else {
                missing('Building stopped', 'Something went wrong while building your books. Your files are safe. Please try again.', location.href, 'Try again');
            }
        });
    }

    // ---------- Loading ----------

    function load() {
        const address = sample ? 'books.php?sample=1' : 'books.php?job=' + token + (params.get('paid') ? '&paid=' + encodeURIComponent(params.get('paid')) : '');
        fetch(api + address).then((response) => response.json().catch(() => null)).then((answer) => {
            if (!answer || !answer.ok) {
                missing(null, answer && answer.message);
                return;
            }
            const justPaid = !!params.get('paid') && answer.paid;
            if (params.get('paid')) {
                // The payment id has done its job, and the plain link is the one worth bookmarking.
                history.replaceState(null, '', location.pathname + '?job=' + token);
            }
            if (answer.status === 'building') { build(0); return; }
            if (answer.status === 'uploading') {
                const usable = (answer.files || []).some((file) => file.status === 'done' && file.kind !== 'receipt');
                if (usable) { build(0); } else { missing('There is nothing to build yet', 'Add a bank statement or a bank export, and your books are built from it.', home + '?job=' + token, 'Add files'); }
                return;
            }
            data = answer;
            draw(justPaid);
        }).catch(() => missing('Your books could not be opened', 'Check your connection and try again.', location.href, 'Try again'));
    }

    // ---------- Drawing ----------

    function draw(justPaid) {
        const summary = data.summary;
        const counts = summary.counts;
        $('cuWait').hidden = true;
        $('cuMissing').hidden = true;
        $('cuBooks').hidden = false;

        const period = summary.period ? day(summary.period.start, true) + ' to ' + day(summary.period.end, true) : '';
        $('cuTitle').textContent = data.sample ? 'Sample books' : 'Your books';
        $('cuSub').textContent = period + ' · ' + counts.lines.toLocaleString() + ' transactions from ' + (counts.files - counts.failed_files) + (counts.files - counts.failed_files === 1 ? ' file' : ' files');
        document.title = (data.sample ? 'Sample books' : 'Your books') + ' | Argo Books';

        const pill = $('cuPill');
        pill.hidden = false;
        pill.className = 'cu-pill' + (data.paid && !data.sample ? ' is-paid' : '');
        pill.innerHTML = data.sample ? 'Sample' : (data.paid ? ICON.check + ' Unlocked' : ICON.lock + ' Free preview');

        const add = $('cuAdd');
        add.hidden = data.sample;
        add.href = home + '?job=' + token + '#start';

        banner(justPaid);
        currencyPicker();

        $('cuIn').textContent = money(summary.income, 0);
        $('cuOut').textContent = money(summary.expenses, 0);
        $('cuProfit').textContent = money(summary.profit, 0);
        $('cuProfitLabel').textContent = summary.profit < 0 ? 'Loss' : 'Profit';

        checks();
        chart();
        categories();
        aside();
        tabs();
        rows();
        files();

        $('cuUnlock').hidden = data.paid || data.refunded;
        $('cuLocked').querySelector('[data-unlock]').hidden = !!data.refunded;
        $('cuDownloads').hidden = !data.paid;
        $('cuSearch').hidden = !data.paid;
        $('cuAllWrap').hidden = !data.paid || data.sample;
        document.querySelectorAll('.cu-download').forEach((link) => {
            link.href = api + 'download.php?' + (data.sample ? 'sample=1' : 'job=' + token) + '&kind=' + link.dataset.kind;
        });

        const keep = $('cuKeep');
        keep.hidden = data.sample;
        if (!data.sample && data.expires) {
            const until = day(data.expires.slice(0, 10), true);
            $('cuKeepText').textContent = data.paid
                ? 'It is the only way back to your books, which are kept until ' + until + '. Download them before then.'
                : 'It is the only way back to this preview, which is kept until ' + until + ' and then deleted.';
        }
    }

    function banner(justPaid) {
        const box = $('cuBanner');
        box.hidden = false;
        box.className = 'cu-banner';
        if (data.sample) {
            box.innerHTML = '<p><b>This is a sample.</b> One made-up year of a small coffee roaster, built from 24 statements and 16 receipts.</p>'
                + '<a class="cu-btn cu-btn-primary cu-btn-sm" href="' + esc(home) + '#start">Build my own books</a>';
        } else if (data.refunded) {
            box.classList.add('is-warn');
            box.innerHTML = '<p><b>This purchase was refunded</b>, so the books are locked again. The preview stays here until it expires. To buy these books again, email <a href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</p>';
        } else if (justPaid) {
            box.classList.add('is-good');
            box.innerHTML = '<p><b>Thank you. Your books are unlocked.</b> We have emailed you this link. Your receipt comes separately from Stripe.</p>';
        } else if (!data.paid) {
            box.innerHTML = '<p><b>This is your free preview.</b> The totals are real and come from all of your files. The full list of transactions unlocks below.</p>';
        } else {
            box.hidden = true;
        }
    }

    function currencyPicker() {
        const source = data.summary.currency_source;
        const box = $('cuCurrency');
        box.hidden = data.sample || (source !== 'guess' && source !== 'chosen');
        if (box.hidden) { return; }
        $('cuCurrencyText').textContent = source === 'guess'
            ? 'No currency is printed on your files, so these books are shown in'
            : 'These books are in';
        $('cuCurrencyPick').value = data.summary.currency;
    }

    function checks() {
        const counts = data.summary.counts;
        const other = data.summary.other_count;
        const items = [];
        if (counts.statements > 0) {
            const good = counts.off === 0;
            items.push([good, counts.balanced + ' of ' + counts.statements + (counts.statements === 1 ? ' statement adds up' : ' statements add up'),
                counts.off > 0 ? counts.off + (counts.off === 1 ? ' does' : ' do') + ' not match the printed balance. See the files below.' : 'Checked against the balances they print']);
        }
        if (counts.foreign > 0) {
            items.push([false, counts.foreign + (counts.foreign === 1 ? ' line is in ' : ' lines are in ') + data.summary.foreign_currencies.join(' and '),
                'They are listed, but not added to the totals, which are in ' + data.summary.currency + '.']);
        }
        if (counts.receipt_files > 0) {
            const notes = [];
            if (counts.receipts_unmatched > 0) { notes.push(counts.receipts_unmatched + (counts.receipts_unmatched === 1 ? ' is kept as a cash purchase' : ' are kept as cash purchases')); }
            if (counts.receipts_review > 0) { notes.push(counts.receipts_review + (counts.receipts_review === 1 ? ' has no bank line and needs a look' : ' have no bank line and need a look')); }
            if (counts.receipts_repeated > 0) { notes.push(counts.receipts_repeated + (counts.receipts_repeated === 1 ? ' was a second copy, counted once' : ' were second copies, counted once')); }
            items.push([!counts.receipts_review, counts.receipts_matched + ' of ' + counts.receipt_files + (counts.receipt_files === 1 ? ' receipt matched' : ' receipts matched'),
                notes.length > 0 ? notes.join('. ') + '.' : 'Attached to the payment they belong to']);
        }
        items.push([true, other.transfer + (other.transfer === 1 ? ' transfer set aside' : ' transfers set aside'), 'Not counted as income or spending']);
        if (counts.duplicates > 0) {
            items.push([true, counts.duplicates + ' repeated lines removed', 'Two files covered the same days']);
        }
        if (counts.guessed > 0) {
            items.push([false, counts.guessed + (counts.guessed === 1 ? ' line was sorted by its wording alone' : ' lines were sorted by their wording alone'),
                'The sorting service was busy, so they are best guesses. Find them under Needs a look.']);
        }
        const look = counts.review + counts.unsure;
        items.push([look === 0, look === 0 ? 'Nothing needs a look' : look + (look === 1 ? ' line needs a look' : ' lines need a look'), look === 0 ? 'Every line could be sorted' : 'Flagged for you, never hidden']);
        if (counts.failed_files > 0) {
            items.push([false, counts.failed_files + (counts.failed_files === 1 ? ' file was left out' : ' files were left out'), 'They could not be read. See the files below.']);
        }
        // A warning is never pushed out of the four boxes by a check that passed.
        items.sort((a, b) => a[0] - b[0]);
        $('cuChecks').innerHTML = items.slice(0, 4).map((item) =>
            '<li class="cu-check' + (item[0] ? '' : ' is-warn') + '">' + (item[0] ? ICON.check : ICON.warn) + '<div><b>' + esc(item[1]) + '</b><span>' + esc(item[2]) + '</span></div></li>').join('');
    }

    function chart() {
        const months = data.summary.months;
        // The drawing is as wide as the space it sits in, so its labels stay the same readable size on a phone.
        const W = Math.max(280, Math.round($('cuChart').clientWidth || 640));
        const H = W < 480 ? 230 : 320, left = 44, bottom = 28, top = 10;
        const peak = Math.max(1, ...months.map((m) => Math.max(m.income, m.expenses)));
        // The top of the scale is rounded up to a tidy number, so the three guide lines read as round amounts.
        const step = Math.pow(10, Math.floor(Math.log10(peak)));
        const ceiling = Math.ceil(peak / step) * step;
        const plotH = H - top - bottom;
        const band = (W - left) / months.length;
        const bar = Math.max(3, Math.min(18, band * 0.32));
        const y = (value) => top + plotH - (Math.max(0, value) / ceiling) * plotH;
        const short = (value) => value >= 1000 ? (value / 1000).toFixed(value % 1000 === 0 ? 0 : 1) + 'k' : String(value);

        let svg = '<svg class="cu-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Money in and money out for each month">';
        [0, 0.5, 1].forEach((share) => {
            const lineY = top + plotH - share * plotH;
            svg += '<line class="cu-chart-axis" x1="' + left + '" x2="' + W + '" y1="' + lineY + '" y2="' + lineY + '"/>'
                + '<text x="' + (left - 8) + '" y="' + (lineY + 4) + '" text-anchor="end">' + short(ceiling * share) + '</text>';
        });
        const every = Math.max(1, Math.ceil(months.length / ((W - left) / 40)));
        months.forEach((month, i) => {
            const centre = left + band * i + band / 2;
            svg += '<rect class="cu-chart-in" x="' + (centre - bar - 1) + '" y="' + y(month.income) + '" width="' + bar + '" height="' + (top + plotH - y(month.income)) + '" rx="2"><title>' + esc(month.month + ' money in ' + money(month.income, 0)) + '</title></rect>'
                + '<rect class="cu-chart-out" x="' + (centre + 1) + '" y="' + y(month.expenses) + '" width="' + bar + '" height="' + (top + plotH - y(month.expenses)) + '" rx="2"><title>' + esc(month.month + ' money out ' + money(month.expenses, 0)) + '</title></rect>';
            if (i % every === 0) {
                const label = new Date(month.month + '-01T00:00:00').toLocaleDateString(undefined, { month: 'short' });
                svg += '<text x="' + centre + '" y="' + (H - 8) + '" text-anchor="middle">' + esc(label) + '</text>';
            }
        });
        $('cuChart').innerHTML = svg + '</svg>';
    }

    function categories() {
        const list = data.summary.categories;
        const top = Math.max(1, ...list.map((c) => c.total || 0));
        const locked = list.filter((c) => c.total === null).length;
        $('cuCatsMeta').textContent = list.length + (list.length === 1 ? ' category' : ' categories');
        if (list.length === 0) {
            $('cuCats').innerHTML = '<p class="cu-empty">No business expenses were found in these files.</p>';
            return;
        }
        $('cuCats').innerHTML = list.map((category, i) => {
            if (category.total === null) {
                // A locked bar gets a made-up length, since its real amount is not sent until the books are unlocked.
                const width = Math.max(6, 46 - i * 4);
                return '<div class="cu-bar-row is-locked"><span class="cu-bar-name">' + esc(category.name) + '</span><span class="cu-bar-track"><i class="cu-bar" style="width:' + width + '%"></i></span><span class="cu-bar-val">' + ICON.lock + '</span></div>';
            }
            return '<div class="cu-bar-row"><span class="cu-bar-name" title="' + esc(category.name) + '">' + esc(category.name) + '</span><span class="cu-bar-track"><i class="cu-bar" style="width:' + Math.max(2, Math.round(category.total / top * 100)) + '%"></i></span><span class="cu-bar-val">' + money(category.total, 0) + '</span></div>';
        }).join('') + (locked > 0 ? '<p class="cu-panel-meta">' + locked + ' more ' + (locked === 1 ? 'category is' : 'categories are') + ' in the full books.</p>' : '');
    }

    function aside() {
        const other = data.summary.other;
        const count = data.summary.other_count;
        const items = [
            ['transfer', 'Between your accounts', 'Transfers and credit card payments. Counting them would count the same money twice.'],
            ['owner', 'Owner money', 'Money you put in or took out, and personal spending.'],
            ['tax', 'Tax payments', 'Paid to or refunded by a tax office.'],
            ['loan', 'Loans', 'Loan money received and repayments made.']
        ];
        $('cuAside').innerHTML = items.map((item) =>
            '<div class="cu-aside-item"><b>' + money(other[item[0]], 0) + '</b><span>' + item[1] + ' <small style="display:inline">(' + count[item[0]] + ')</small></span><small>' + item[2] + '</small></div>').join('');
    }

    function matches(line) {
        if (filter === 'income' && line.type !== 'income') { return false; }
        if (filter === 'expense' && line.type !== 'expense') { return false; }
        if (filter === 'look' && !(line.type === 'review' || !line.sure || line.currency)) { return false; }
        if (filter === 'other' && ['transfer', 'owner', 'tax', 'loan'].indexOf(line.type) === -1) { return false; }
        if (query !== '') {
            const text = (line.desc + ' ' + line.payee + ' ' + line.category + ' ' + line.account + ' ' + line.date + ' ' + Math.abs(line.amount).toFixed(2)).toLowerCase();
            if (text.indexOf(query) === -1) { return false; }
        }
        return true;
    }

    function tabs() {
        const lines = data.lines;
        const defs = [['all', 'All'], ['income', 'Income'], ['expense', 'Expenses'], ['look', 'Needs a look'], ['other', 'Left out of profit']];
        const box = $('cuTabs');
        box.hidden = !data.paid;
        box.innerHTML = defs.map((def) => {
            const was = filter;
            filter = def[0];
            const savedQuery = query;
            query = '';
            const count = lines.filter(matches).length;
            filter = was;
            query = savedQuery;
            return '<button type="button" role="tab" class="cu-tab' + (filter === def[0] ? ' is-on' : '') + '" data-filter="' + def[0] + '" aria-selected="' + (filter === def[0]) + '">' + def[1] + '<small>' + count + '</small></button>';
        }).join('');
    }

    function chipFor(line) {
        const named = line.type === 'income' || line.type === 'expense';
        const kind = line.type === 'income' ? ' is-income' : (line.type === 'expense' ? '' : (line.type === 'review' ? ' is-review' : ' is-neutral'));
        return '<span class="cu-chip' + kind + '">' + esc(named ? line.category : data.types[line.type]) + '</span>';
    }

    function pickFor(line) {
        const current = line.type + '|' + (line.type === 'income' || line.type === 'expense' ? line.category : '');
        const option = (value, label) => '<option value="' + esc(value) + '"' + (value === current ? ' selected' : '') + '>' + esc(label) + '</option>';
        // A category that is not on the list is shown as it is, so the picker never claims the line is in the first category.
        const own = (type, list) => line.type === type && !list.includes(line.category) ? option(current, line.category) : '';
        return '<select class="cu-pick' + (line.type === 'review' ? ' is-review' : '') + '" data-id="' + line.id + '" aria-label="Category for ' + esc(line.desc) + '">'
            + '<optgroup label="Expense">' + own('expense', data.expense_categories) + data.expense_categories.map((name) => option('expense|' + name, name)).join('') + '</optgroup>'
            + '<optgroup label="Income">' + own('income', data.income_categories) + data.income_categories.map((name) => option('income|' + name, name)).join('') + '</optgroup>'
            + '<optgroup label="Left out of profit">' + ['transfer', 'owner', 'tax', 'loan'].map((type) => option(type + '|', data.types[type])).join('') + '</optgroup>'
            + '<optgroup label="Not sorted">' + option('review|', data.types.review) + '</optgroup></select>';
    }

    function rows() {
        const list = data.lines.filter(matches);
        const editable = data.paid && !data.sample;
        const visible = list.slice(0, shown);
        $('cuRows').innerHTML = visible.length === 0
            ? '<tr><td colspan="5" class="cu-empty">No transactions match.</td></tr>'
            : visible.map((line) => {
                const title = line.payee !== '' ? line.payee : line.desc;
                const marks = (line.receipt ? '<span class="cu-clip" title="Receipt attached">' + ICON.clip + '</span>' : '')
                    + (line.type !== 'review' && !line.sure ? '<span class="cu-flag" title="Best guess, worth a check">' + ICON.flag + '</span>' : '')
                    + (line.currency ? '<span class="cu-flag" title="' + esc('In ' + line.currency + ', not added to the totals') + '">' + ICON.flag + '</span>' : '');
                return '<tr><td class="cu-date">' + esc(day(line.date, true)) + '</td>'
                    + '<td class="cu-desc"><b>' + esc(title) + marks + '</b>' + (line.payee !== '' ? '<span>' + esc(line.desc) + '</span>' : '') + '</td>'
                    + '<td class="cu-acct">' + esc(line.account) + '</td>'
                    + '<td class="cu-cat">' + (editable ? pickFor(line) : chipFor(line)) + '</td>'
                    + '<td class="cu-num' + (line.amount > 0 ? ' is-in' : '') + '">' + (line.amount > 0 ? '+' : '-') + money(Math.abs(line.amount), 2, line.currency) + '</td></tr>';
            }).join('');

        $('cuMore').hidden = list.length <= shown;
        $('cuMoreBtn').textContent = 'Show ' + Math.min(PAGE, list.length - shown) + ' more of ' + (list.length - shown).toLocaleString();

        const hiddenCount = data.summary.counts.lines - data.lines.length;
        $('cuLocked').hidden = data.paid || hiddenCount <= 0;
        $('cuLockedText').textContent = hiddenCount.toLocaleString() + ' more ' + (hiddenCount === 1 ? 'transaction is' : 'transactions are') + ' sorted and waiting in the full books.';
        document.querySelector('.cu-table-wrap').style.borderRadius = (!data.paid && hiddenCount > 0) ? 'var(--radius-md) var(--radius-md) 0 0' : '';
    }

    function files() {
        const trouble = (file) => file.status !== 'done' || file.check === 'off';
        const sorted = data.files.slice().sort((a, b) => (trouble(b) - trouble(a)) || a.name.localeCompare(b.name, undefined, { numeric: true }));
        $('cuFilesList').innerHTML = sorted.map((file) => {
            let state = '';
            let tone = '';
            if (file.status !== 'done') { state = 'Left out'; tone = 'is-warn'; }
            else if (file.kind === 'receipt') { state = 'Receipt'; }
            else if (file.check === 'balanced') { state = file.lines + ' lines, adds up'; tone = 'is-ok'; }
            else if (file.check === 'off') { state = file.lines + ' lines, off by ' + money(Math.abs(file.gap || 0), 2); tone = 'is-warn'; }
            else { state = file.lines + ' lines'; }
            const notes = [];
            if (file.duplicates > 0) { notes.push(file.duplicates + ' lines were already in another file and were not counted twice.'); }
            if (file.message) { notes.push(file.message); }
            if (file.check === 'off') { notes.push('The lines read from this statement do not add up to the closing balance printed on it, so a line may be missing or misread. Check it against the original.'); }
            return '<li><b>' + esc(file.name) + '</b><em class="' + tone + '">' + esc(state) + '</em>' + (notes.length ? '<small>' + esc(notes.join(' ')) + '</small>' : '') + '</li>';
        }).join('');
        $('cuFilesWrap').open = data.files.some(trouble);
    }

    // ---------- Actions ----------

    $('cuTabs').addEventListener('click', (event) => {
        const tab = event.target.closest('[data-filter]');
        if (!tab) { return; }
        filter = tab.dataset.filter;
        shown = FIRST;
        tabs();
        rows();
    });

    $('cuSearch').addEventListener('input', (event) => {
        query = event.target.value.trim().toLowerCase();
        shown = FIRST;
        rows();
    });

    $('cuMoreBtn').addEventListener('click', () => {
        shown += PAGE;
        rows();
    });

    $('cuRows').addEventListener('change', (event) => {
        const pick = event.target.closest('.cu-pick');
        if (!pick) { return; }
        const parts = pick.value.split('|');
        pick.disabled = true;
        post('edit.php', { job: token, id: pick.dataset.id, type: parts[0], category: parts[1], all: $('cuAll').checked ? '1' : '0' }).then((answer) => {
            const changed = {};
            answer.changed.forEach((id) => { changed[id] = true; });
            data.lines.forEach((line) => {
                if (changed[line.id]) {
                    line.type = answer.line.type;
                    line.category = answer.line.category;
                    line.sure = answer.line.sure;
                }
            });
            data.summary = answer.summary;
            const keepShown = shown;
            draw(false);
            shown = keepShown;
            rows();
            toast(answer.changed.length === 1 ? 'Changed 1 line.' : 'Changed ' + answer.changed.length + ' lines worded the same.');
        }).catch((error) => {
            toast(error.message);
            rows();
        });
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-unlock]');
        if (!button || button.disabled) { return; }
        const label = button.querySelector('span');
        const was = label.textContent;
        button.disabled = true;
        label.textContent = 'Opening the payment page...';
        post('checkout.php', { job: token }).then((answer) => {
            location.href = answer.url;
        }).catch((error) => {
            button.disabled = false;
            label.textContent = was;
            toast(error.message);
        });
    });

    $('cuCurrencyPick').addEventListener('change', (event) => {
        const pick = event.target;
        pick.disabled = true;
        post('currency.php', { job: token, currency: pick.value }).then(() => {
            pick.disabled = false;
            load();
        }).catch((error) => {
            pick.disabled = false;
            pick.value = data.summary.currency;
            toast(error.message);
        });
    });

    $('cuKeepForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const form = event.target;
        const email = $('cuEmail').value.trim();
        const trap = form.querySelector('[data-bot-trap]');
        if (email === '') { $('cuEmail').focus(); return; }
        const button = form.querySelector('button');
        button.disabled = true;
        post('email.php', { job: token, email: email, website: trap ? trap.value : '' }).then(() => {
            form.outerHTML = '<span class="cu-keep-done">Sent. Check your inbox for the link.</span>';
        }).catch((error) => {
            button.disabled = false;
            toast(error.message);
        });
    });

    let resizing = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizing);
        resizing = setTimeout(() => { if (data) { chart(); } }, 150);
    });

    if (!sample && !token) {
        missing();
    } else {
        load();
    }
})();
