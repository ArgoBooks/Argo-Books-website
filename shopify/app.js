// The Argo Books app inside the Shopify admin: Connect, Overview, Plan and Settings, drawn from the JSON endpoints in api/.
(function () {
    'use strict';

    const root = document.getElementById('app');
    const base = root.getAttribute('data-base') || '';
    const PAGES = ['connect', 'overview', 'plan', 'settings'];
    const state = { session: null, page: 'overview', pollTimer: null, render: 0 };

    class ApiError extends Error {
        constructor(status, data) {
            super((data && (data.message || data.error)) || 'HTTP ' + status);
            this.status = status;
            this.data = data || {};
        }
    }

    // Each call gets a fresh session token, and a 401 is repeated once with a newer one, as Shopify asks.
    async function api(method, path, body, retried) {
        const token = await shopify.idToken();
        const response = await fetch('api/' + path, {
            method: method,
            headers: { Authorization: 'Bearer ' + token, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: body === undefined ? undefined : JSON.stringify(body),
            credentials: 'omit',
            cache: 'no-store'
        });
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        if (response.status === 401 && !retried) {
            return api(method, path, body, true);
        }
        if (!response.ok) {
            throw new ApiError(response.status, data);
        }
        return data;
    }

    function h(tag, attrs, children) {
        const node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (name) {
            const value = attrs[name];
            if (value === null || value === undefined || value === false) {
                return;
            }
            if (name === 'on') {
                Object.keys(value).forEach(function (event) {
                    node.addEventListener(event, value[event]);
                });
            } else if (name === 'className') {
                node.className = value;
            } else {
                node.setAttribute(name, value === true ? '' : String(value));
            }
        });
        [].concat(children === undefined ? [] : children).forEach(function (child) {
            if (child === null || child === undefined || child === false) {
                return;
            }
            node.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
        });
        return node;
    }

    function text(content, attrs) {
        return h('s-text', attrs || {}, content);
    }

    function subdued(content) {
        return h('s-text', { color: 'subdued' }, content);
    }

    function paragraph(content, attrs) {
        return h('s-paragraph', attrs || {}, content);
    }

    function stack(direction, children, attrs) {
        return h('s-stack', Object.assign({ direction: direction, gap: 'base' }, attrs || {}), children);
    }

    function zeroDecimal(currency) {
        const list = (state.session && state.session.zero_decimal) || [];
        return list.indexOf(currency) !== -1;
    }

    function money(minor, currency) {
        const digits = zeroDecimal(currency) ? 0 : 2;
        const amount = minor / Math.pow(10, digits);
        try {
            return new Intl.NumberFormat('en-US', {
                style: 'currency', currency: currency, minimumFractionDigits: digits, maximumFractionDigits: digits
            }).format(amount).replace('-', '\u2212');
        } catch (e) {
            return currency + ' ' + amount.toFixed(digits);
        }
    }

    function plural(count, one, many) {
        return count + ' ' + (count === 1 ? one : many);
    }

    function dayLabel(isoDate, options) {
        const parts = String(isoDate).split('-').map(Number);
        return new Intl.DateTimeFormat('en-US', Object.assign({ timeZone: 'UTC' }, options))
            .format(new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])));
    }

    function shortDay(isoDate) {
        return dayLabel(isoDate, { month: 'short', day: 'numeric' });
    }

    function longDay(isoDate) {
        return dayLabel(isoDate, { month: 'long', day: 'numeric', year: 'numeric' });
    }

    function ago(isoTime) {
        const seconds = Math.round((new Date(isoTime).getTime() - Date.now()) / 1000);
        const units = [['day', 86400], ['hour', 3600], ['minute', 60]];
        const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
        for (let i = 0; i < units.length; i++) {
            if (Math.abs(seconds) >= units[i][1]) {
                return format.format(Math.round(seconds / units[i][1]), units[i][0]);
            }
        }
        return 'just now';
    }

    function lastSyncText(lastSync) {
        return lastSync ? 'Last sync ' + ago(lastSync) : 'Not synced yet';
    }

    // The argobooks:// link opens only where Argo Books registers it, which is Windows and Mac.
    function desktopCanOpen() {
        const platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || '';
        const touchMac = /Mac/i.test(platform) && navigator.maxTouchPoints > 1;
        return /Win|Mac/i.test(platform) && !touchMac;
    }

    function openInArgoBooks() {
        let frame = document.getElementById('argobooks-link');
        if (!frame) {
            frame = h('iframe', { id: 'argobooks-link', hidden: true, title: 'Open Argo Books', className: 'hidden-frame' });
            document.body.appendChild(frame);
        }
        frame.setAttribute('src', 'argobooks://shopify');
    }

    function openPlans(url) {
        open(url, '_top');
    }

    function pageUrl(page) {
        const url = new URL(window.location.href);
        if (page === 'overview') {
            url.searchParams.delete('page');
        } else {
            url.searchParams.set('page', page);
        }
        return url.pathname + url.search;
    }

    function pageFromHref(href) {
        try {
            const page = new URL(href, window.location.href).searchParams.get('page');
            return PAGES.indexOf(page) !== -1 ? page : 'overview';
        } catch (e) {
            return 'overview';
        }
    }

    function go(page, replace) {
        if (PAGES.indexOf(page) === -1) {
            page = 'overview';
        }
        if (page !== state.page || replace) {
            history[replace ? 'replaceState' : 'pushState'](null, '', pageUrl(page));
        }
        state.page = page;
        render();
    }

    function backLink() {
        return h('s-link', {
            slot: 'breadcrumb-actions',
            href: base + '/',
            on: { click: function (event) { event.preventDefault(); go('overview'); } }
        }, 'Overview');
    }

    function show(page) {
        stopPolling();
        root.replaceChildren(page);
    }

    function loading(heading) {
        return h('s-page', { heading: heading }, h('s-section', {}, stack('inline', [h('s-spinner', { accessibilityLabel: 'Loading' }), subdued('Loading…')])));
    }

    const SHOPIFY_BUSY = 'Shopify didn\'t answer just now. Try again in a moment.';

    function errorMessage(error, fallback) {
        if (error && error.status === 503) {
            return SHOPIFY_BUSY;
        }
        return (error && error.data && error.data.message) || fallback;
    }

    function failure(heading, error, retry) {
        let message = 'This page did not load. Check your connection and try again.';
        if (error && error.status === 429) {
            message = 'Too many requests at once. Wait a moment and try again.';
        } else if (error && error.status === 503) {
            message = SHOPIFY_BUSY;
        }
        return h('s-page', { heading: heading }, h('s-banner', { tone: 'critical', heading: 'Something went wrong' }, [
            paragraph(message),
            h('s-button', { slot: 'secondary-actions', on: { click: retry } }, 'Try again')
        ]));
    }

    // A page drawn after a slower, earlier request must not replace the page the merchant has moved to.
    async function load(heading, fetcher, draw) {
        const ticket = ++state.render;
        show(loading(heading));
        try {
            const data = await fetcher();
            if (ticket === state.render) {
                show(draw(data));
            }
        } catch (error) {
            if (ticket === state.render) {
                show(failure(heading, error, render));
            }
        }
    }

    function render() {
        if (state.page === 'connect') {
            renderConnect();
        } else if (state.page === 'plan') {
            load('Choose a plan', function () { return api('GET', 'plan.php'); }, drawPlan);
        } else if (state.page === 'settings') {
            load('Settings', function () { return api('GET', 'settings.php'); }, drawSettings);
        } else {
            load('Overview', function () { return api('GET', 'overview.php'); }, drawOverview);
        }
    }

    function stopPolling() {
        if (state.pollTimer !== null) {
            clearInterval(state.pollTimer);
            state.pollTimer = null;
        }
    }

    // Overview

    function card(label, value, detail) {
        return h('s-box', { padding: 'base', background: 'base', border: 'base', borderRadius: 'base' },
            stack('block', [subdued(label), h('s-heading', {}, value), subdued(detail)], { gap: 'small-200' }));
    }

    function row(left, right, attrs) {
        return h('div', Object.assign({ className: 'row' }, attrs || {}), [text(left), text(right, { type: 'strong' })]);
    }

    function setupCard() {
        const problem = text('', { tone: 'critical' });
        problem.hidden = true;
        return h('s-section', { heading: 'Connect Argo Books on your computer' }, stack('block', [
            paragraph('Bring every order, refund, fee and payout into your books, with sales tax split by agency. Your numbers below work either way.'),
            stack('inline', [
                h('s-button', { variant: 'primary', on: { click: function () { go('connect'); } } }, 'Connect'),
                h('s-button', {
                    variant: 'tertiary',
                    on: {
                        click: function (event) {
                            const button = event.currentTarget;
                            button.setAttribute('loading', '');
                            api('POST', 'settings.php', { action: 'dismiss_setup' }).then(function () {
                                state.session.setup_dismissed = true;
                                const section = button.closest('s-section');
                                if (section) {
                                    section.remove();
                                }
                            }).catch(function (error) {
                                button.removeAttribute('loading');
                                problem.replaceChildren(errorMessage(error, 'Could not hide this. Try again.'));
                                problem.hidden = false;
                            });
                        }
                    }
                }, 'Dismiss')
            ], { gap: 'small' }),
            problem
        ]));
    }

    function taxSection(tax) {
        const lines = tax.rows.map(function (taxRow) {
            // A row names its own return and due date when they differ from the other agencies'.
            const own = [];
            if (!tax.period_label && taxRow.period_label) {
                own.push(taxRow.period_label);
            }
            if (!tax.due_date && taxRow.due_date) {
                own.push('due ' + dayLabel(taxRow.due_date, { month: 'long', day: 'numeric' }));
            }
            return row(taxRow.name + (own.length ? ' \u00b7 ' + own.join(', ') : ''), money(taxRow.amount, taxRow.currency));
        });
        if (tax.source === 'books') {
            if (tax.claim_back !== null && tax.claim_back !== 0) {
                lines.push(row('Tax paid on purchases you can claim back', money(-tax.claim_back, tax.claim_back_currency)));
            } else if (tax.claim_back === null) {
                tax.rows.forEach(function (taxRow) {
                    if (taxRow.claim_back) {
                        lines.push(row('Tax paid on purchases you can claim back (' + taxRow.name + ')', money(-taxRow.claim_back, taxRow.currency)));
                    }
                });
            }
        }
        if (lines.length === 0) {
            lines.push(subdued('No sales tax collected this month.'));
        }

        const notes = [];
        if (tax.source === 'books') {
            notes.push(subdued('The full return, ready to file, is in Argo Books under Sales tax.'));
        } else {
            notes.push(subdued('The tax Shopify charged on this month\'s orders, less tax refunded.'));
        }
        if (tax.refunds_reading > 0) {
            notes.push(subdued('Tax on ' + plural(tax.refunds_reading, 'refund', 'refunds') + ' is still being read from Shopify and is not included yet.'));
        }

        let period = null;
        if (tax.period_label) {
            period = subdued(tax.period_label + (tax.due_date ? ' \u00b7 due ' + dayLabel(tax.due_date, { month: 'long', day: 'numeric' }) : ''));
        }
        return h('s-section', { heading: 'Sales tax you\'ve collected' }, stack('block', [period, h('div', { className: 'rows' }, lines)].concat(notes)));
    }

    function unregisteredBanner(places) {
        return h('s-banner', { tone: 'warning', heading: 'You\'re selling where you aren\'t registered' }, places.map(function (place) {
            return paragraph('Sales to ' + place.name + ' this year: ' + money(place.total, place.currency) + '.' + (place.threshold_text ? ' ' + place.threshold_text : ''));
        }));
    }

    function payoutsSection(payouts) {
        const lines = payouts.map(function (payout) {
            return h('div', { className: 'row' }, [
                text(shortDay(payout.date) + ' \u00b7 ' + plural(payout.orders, 'order', 'orders')),
                text(money(payout.amount, payout.currency) + ' \u00b7 ' + payout.label)
            ]);
        });
        return h('s-section', { heading: 'Recent payouts' }, lines.length ? h('div', { className: 'rows' }, lines) : subdued('No payouts yet.'));
    }

    function drawOverview(data) {
        const session = state.session;
        const currency = data.currency;
        const canOpen = Boolean(data.connection) && desktopCanOpen();

        let connection;
        if (data.connection) {
            connection = subdued('Connected to the company "' + data.connection.company_label + '" in Argo Books \u00b7 ' + lastSyncText(data.connection.last_sync));
        } else {
            connection = subdued('Not connected to Argo Books yet');
        }

        let feeDetail = data.connection ? 'Recorded as expenses' : 'Shopify Payments fees';
        if (data.fees_unknown > 0) {
            feeDetail = 'Leaves out ' + plural(data.fees_unknown, 'fee', 'fees') + ' in another currency';
        }
        const notInBank = data.paid_out.not_in_bank;

        const children = [
            canOpen ? h('s-button', { slot: 'primary-action', variant: 'primary', on: { click: openInArgoBooks } }, 'Open in Argo Books') : null,
            stack('block', [connection, canOpen ? subdued('Or open Argo Books: new orders wait on the Revenue page.') : null], { gap: 'small-200' }),
            !data.connection && session && !session.setup_dismissed ? setupCard() : null,
            h('s-grid', { gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 'base' }, [
                card('Sales', money(data.sales.amount, currency), plural(data.sales.orders, 'order', 'orders')),
                card('Refunds', money(data.refunds.amount, currency), plural(data.refunds.orders, 'order', 'orders')),
                card('Shopify fees', money(data.fees, currency), feeDetail),
                card('Paid out', money(data.paid_out.amount, currency),
                    notInBank > 0 ? plural(notInBank, 'payout', 'payouts') + ' not in the bank yet' : 'Sent to your bank')
            ]),
            taxSection(data.tax),
            data.unregistered.length ? unregisteredBanner(data.unregistered) : null,
            payoutsSection(data.payouts)
        ];
        return h('s-page', { heading: data.month_label + ' so far' }, stack('block', children, { gap: 'large' }));
    }

    // Connect

    function downloadUrl(path) {
        return new URL(path, new URL(base + '/', window.location.origin)).href;
    }

    function renderConnect() {
        const ticket = ++state.render;
        const session = state.session || {};
        const codeText = h('span', { className: 'pairing-code' }, '\u2026');
        const status = subdued('Getting a code\u2026');
        const newCode = h('s-button', { variant: 'secondary', hidden: true, on: { click: function () { getCode(); } } }, 'Get a new code');
        const codeArea = stack('inline', [codeText, status, newCode], { alignItems: 'center' });

        function connected(company) {
            stopPolling();
            codeText.hidden = true;
            newCode.setAttribute('hidden', '');
            status.replaceChildren('Connected to ' + company);
            status.setAttribute('tone', 'success');
            if (state.session) {
                state.session.paired = true;
                state.session.company_label = company;
            }
        }

        function expired() {
            stopPolling();
            status.replaceChildren('This code has run out.');
            newCode.removeAttribute('hidden');
        }

        function poll(expiresAt) {
            stopPolling();
            state.pollTimer = setInterval(function () {
                if (state.page !== 'connect' || ticket !== state.render) {
                    stopPolling();
                    return;
                }
                if (Date.now() >= expiresAt) {
                    expired();
                    return;
                }
                api('GET', 'pairing.php').then(function (result) {
                    if (ticket !== state.render) {
                        return;
                    }
                    if (result.paired) {
                        connected(result.company_label);
                    } else if (result.code_expired) {
                        expired();
                    }
                }).catch(function () {
                    // The next tick asks again, so a dropped request only delays the answer by three seconds.
                });
            }, 3000);
        }

        function getCode() {
            newCode.setAttribute('loading', '');
            api('POST', 'pairing.php').then(function (result) {
                // A code that arrives after the merchant has left this page must not start polling behind another page.
                if (state.page !== 'connect' || ticket !== state.render) {
                    return;
                }
                newCode.removeAttribute('loading');
                newCode.setAttribute('hidden', '');
                codeText.hidden = false;
                codeText.textContent = result.code;
                status.removeAttribute('tone');
                status.replaceChildren('Waiting for Argo Books\u2026 the code works for 15 minutes.');
                poll(new Date(result.expires_at).getTime());
            }).catch(function (error) {
                newCode.removeAttribute('loading');
                newCode.removeAttribute('hidden');
                status.setAttribute('tone', 'critical');
                status.replaceChildren(errorMessage(error, 'A code could not be made. Try again.'));
            });
        }

        if (session.paired) {
            codeText.hidden = true;
            status.setAttribute('tone', 'success');
            status.replaceChildren('Connected to ' + session.company_label);
            newCode.replaceChildren('Connect a different computer');
            newCode.removeAttribute('hidden');
        }

        const select = h('s-select', { label: 'Bring in orders from', value: 'year' }, [
            h('s-option', { value: 'year' }, longDay(session.year_start) + ' (start of this year)'),
            h('s-option', { value: 'today' }, 'Today'),
            h('s-option', { value: 'custom' }, 'A date I choose')
        ]);
        const dateField = h('s-date-field', { label: 'Date', hidden: true, allow: '--' + (session.today || '') });
        select.addEventListener('change', function () {
            if (select.value === 'custom') {
                dateField.removeAttribute('hidden');
            } else {
                dateField.setAttribute('hidden', '');
                dateField.removeAttribute('error');
            }
        });
        const start = h('s-button', {
            variant: 'primary',
            on: {
                click: function () {
                    let from = session.year_start;
                    if (select.value === 'today') {
                        from = session.today;
                    } else if (select.value === 'custom') {
                        from = dateField.value;
                        if (!from) {
                            dateField.setAttribute('error', 'Choose a date.');
                            return;
                        }
                    }
                    dateField.removeAttribute('error');
                    select.removeAttribute('error');
                    start.setAttribute('loading', '');
                    api('POST', 'import.php', { from: from }).then(function (answer) {
                        if (answer.backfill === 'failed') {
                            start.removeAttribute('loading');
                            stopped.replaceChildren(stoppedNote(readableStart(from, session)));
                            stopped.hidden = false;
                            return;
                        }
                        shopify.toast.show(answer.backfill === 'waiting'
                            ? 'Saved. Older orders start once the current read finishes.'
                            : 'Orders from ' + longDay(readableStart(from, session)) + ' on will come into Argo Books');
                        go('overview');
                    }).catch(function (error) {
                        start.removeAttribute('loading');
                        const message = errorMessage(error, 'Could not save the date. Try again.');
                        if (select.value !== 'custom') {
                            select.setAttribute('error', message);
                        } else {
                            dateField.setAttribute('error', message);
                        }
                    });
                }
            }
        }, 'Start syncing');
        const stopped = text('', { tone: 'critical' });
        stopped.hidden = true;

        const steps = [
            session.reads_all_orders === false && session.readable_from ? h('s-banner', { tone: 'info' }, paragraph(fullHistoryNote(session.readable_from))) : null,
            step(1, 'Get Argo Books', [
                paragraph('Free for Windows and Mac. Already have it? Skip to step 2.'),
                stack('inline', [
                    h('s-button', { href: downloadUrl('../download/avalonia/win'), target: '_blank' }, 'Download for Windows'),
                    h('s-button', { href: downloadUrl('../downloads/'), target: '_blank' }, 'Download for Mac')
                ], { gap: 'small' })
            ]),
            step(2, 'Enter this code in Argo Books', [
                paragraph('In Argo Books, open Settings, then Integrations, then Shopify, and type the code.'),
                codeArea
            ]),
            step(3, 'Choose how far back to bring in orders', [
                stack('inline', [select, dateField, start], { alignItems: 'end' }),
                stopped,
                subdued('Older orders can be added later from Settings.')
            ]),
            h('s-link', {
                href: base + '/',
                on: { click: function (event) { event.preventDefault(); go('overview'); } }
            }, 'Show my numbers first')
        ];

        show(h('s-page', { heading: 'Connect your store to Argo Books' }, [
            backLink(),
            stack('block', [paragraph('Three steps, about two minutes. Your books stay on your computer.')].concat(steps), { gap: 'large' })
        ]));
        if (!session.paired) {
            getCode();
        }
    }

    function stoppedNote(from) {
        return 'Shopify has not sent orders from ' + longDay(from) + ' on after several tries. Contact support and we will bring them in.';
    }

    function fullHistoryNote(readableFrom) {
        return 'For now Shopify lets Argo Books read your orders from ' + longDay(readableFrom) + ' on. Older ones come in automatically once Shopify approves access to your full order history.';
    }

    // Without full order history the read starts no earlier than the first day Shopify lets the app see.
    function readableStart(from, facts) {
        return !facts.reads_all_orders && facts.readable_from && facts.readable_from > from ? facts.readable_from : from;
    }

    function step(number, heading, body) {
        return h('s-section', { heading: number + '. ' + heading }, stack('block', body, { gap: 'small' }));
    }

    // Plan

    function drawPlan(data) {
        const current = data.current;
        let status = null;
        if (current.handle !== 'free' && current.cancel_at_end && current.ends_on) {
            status = h('s-banner', { tone: 'info' }, paragraph(current.name + ' ends on ' + longDay(current.ends_on) + '.'));
        } else if (current.handle !== 'free' && current.in_trial && current.trial_ends_on) {
            status = h('s-banner', { tone: 'info' }, paragraph('Your free trial ends on ' + longDay(current.trial_ends_on) + '.'));
        }

        const cards = data.plans.map(function (plan) {
            const isCurrent = plan.handle === current.handle;
            let label;
            if (isCurrent) {
                label = current.cancel_at_end ? 'Keep ' + plan.name : 'Current plan';
            } else if (plan.handle === 'free') {
                label = 'Switch to Free';
            } else if (current.handle === 'free') {
                label = 'Start free trial';
            } else {
                label = 'Switch to ' + plan.name;
            }
            const button = h('s-button', {
                variant: isCurrent ? 'secondary' : 'primary',
                disabled: isCurrent && !current.cancel_at_end,
                on: { click: function () { openPlans(data.plans_url); } }
            }, label);

            return h('s-box', { padding: 'large', background: 'base', border: 'base', borderRadius: 'large', className: isCurrent ? 'plan current' : 'plan' },
                stack('block', [
                    stack('inline', [text(plan.name, { type: 'strong' }), isCurrent ? h('s-badge', { tone: 'info' }, 'Current') : null], { gap: 'small', alignItems: 'center' }),
                    h('div', { className: 'price' }, [h('span', { className: 'amount' }, plan.price), plan.monthly ? subdued(' / month') : null]),
                    plan.billed ? subdued(plan.billed) : null,
                    h('s-unordered-list', {}, plan.points.map(function (point) { return h('s-list-item', {}, point); })),
                    button
                ], { gap: 'base' }));
        });

        return h('s-page', { heading: 'Choose a plan' }, [
            backLink(),
            stack('block', [
                paragraph('Your plan also unlocks the same features in the Argo Books app. Billed by Shopify on your store\'s bill.'),
                status,
                h('s-grid', { gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 'base' }, cards),
                subdued('Paid plans start with a 14-day free trial. Change or cancel any time in Shopify.')
            ], { gap: 'large' })
        ]);
    }

    // Settings

    function drawSettings(data) {
        let connection;
        if (data.paired) {
            const problem = text('', { tone: 'critical' });
            problem.hidden = true;
            const confirm = stack('block', [
                paragraph('Disconnect this store from Argo Books? New orders stop coming in until you connect again. Orders already in your books stay there.'),
                stack('inline', [
                    h('s-button', {
                        variant: 'primary',
                        tone: 'critical',
                        on: {
                            click: function (event) {
                                const button = event.currentTarget;
                                button.setAttribute('loading', '');
                                api('POST', 'settings.php', { action: 'disconnect' }).then(function () {
                                    state.session.paired = false;
                                    state.session.company_label = null;
                                    shopify.toast.show('Disconnected from Argo Books');
                                    render();
                                }).catch(function (error) {
                                    button.removeAttribute('loading');
                                    problem.replaceChildren(errorMessage(error, 'Could not disconnect. Try again.'));
                                    problem.hidden = false;
                                });
                            }
                        }
                    }, 'Disconnect'),
                    h('s-button', { variant: 'tertiary', on: { click: function () { confirm.setAttribute('hidden', ''); problem.hidden = true; disconnect.removeAttribute('hidden'); } } }, 'Cancel')
                ], { gap: 'small' }),
                problem
            ], { gap: 'small', hidden: true });
            const disconnect = h('s-button', {
                tone: 'critical',
                on: { click: function () { disconnect.setAttribute('hidden', ''); confirm.removeAttribute('hidden'); } }
            }, 'Disconnect');
            connection = stack('block', [
                paragraph('Connected to the company "' + data.company_label + '" \u00b7 ' + lastSyncText(data.last_sync)),
                h('div', {}, disconnect),
                confirm
            ], { gap: 'small' });
        } else {
            connection = stack('block', [
                paragraph('Not connected yet. Connect Argo Books on your computer to bring your orders into your books.'),
                h('div', {}, h('s-button', { variant: 'primary', on: { click: function () { go('connect'); } } }, 'Connect'))
            ], { gap: 'small' });
        }

        let reach = data.indexed_from;
        if (reach && data.import_from && data.import_from > reach) {
            reach = data.import_from;
        }
        const field = h('s-date-field', { label: 'Bring in orders from', allow: '--' + data.today });
        const result = subdued(data.backfill_running ? 'Reading your past orders from Shopify\u2026' : '');
        const add = h('s-button', {
            on: {
                click: function () {
                    if (!field.value) {
                        field.setAttribute('error', 'Choose a date.');
                        return;
                    }
                    field.removeAttribute('error');
                    add.setAttribute('loading', '');
                    api('POST', 'import.php', { from: field.value }).then(function (answer) {
                        add.removeAttribute('loading');
                        const from = longDay(readableStart(answer.import_from, data));
                        if (answer.backfill === 'failed') {
                            result.replaceChildren(stoppedNote(readableStart(answer.import_from, data)));
                        } else if (answer.backfill === 'waiting') {
                            result.replaceChildren('Saved. Older orders start once the current read finishes.');
                        } else if (answer.backfill === 'covered') {
                            result.replaceChildren('Orders from ' + from + ' on are ready for Argo Books.');
                        } else {
                            result.replaceChildren('Reading orders from ' + from + ' on. They appear in Argo Books once Shopify sends them, usually within a few minutes.');
                        }
                    }).catch(function (error) {
                        add.removeAttribute('loading');
                        field.setAttribute('error', errorMessage(error, 'Could not save the date. Try again.'));
                    });
                }
            }
        }, 'Add orders');

        return h('s-page', { heading: 'Settings' }, [
            backLink(),
            stack('block', [
                h('s-section', { heading: 'Argo Books on your computer' }, connection),
                h('s-section', { heading: 'Add older orders' }, stack('block', [
                    paragraph(reach ? 'Orders from ' + longDay(reach) + ' on are ready for Argo Books. Choose an earlier date to add older ones.' : 'Choose the first day you want in your books.'),
                    data.reads_all_orders || !data.readable_from ? null : subdued(fullHistoryNote(data.readable_from)),
                    data.backfill_capped ? text('Shopify has not sent your older orders after several tries. Contact support and we will bring them in.', { tone: 'critical' }) : null,
                    stack('inline', [field, add], { alignItems: 'end' }),
                    result
                ], { gap: 'small' })),
                h('s-section', { heading: 'Your data' }, stack('block', [
                    paragraph('Argo Books keeps each order\'s totals, tax lines and the region it went to, so this app can show your numbers. It keeps no customer names, emails or phone numbers. Everything is deleted within 30 days after you uninstall the app.'),
                    stack('inline', [
                        h('s-link', { href: downloadUrl('../legal/privacy.php'), target: '_blank' }, 'Privacy policy'),
                        h('s-link', { href: downloadUrl('../contact-us/'), target: '_blank' }, 'Contact support')
                    ])
                ], { gap: 'small' }))
            ], { gap: 'large' })
        ]);
    }

    // Start

    // The admin's own menu tells the app which page to show; handling it here keeps the page from reloading.
    document.addEventListener('shopify:navigate', function (event) {
        const href = event.target && event.target.getAttribute ? event.target.getAttribute('href') : null;
        if (href) {
            event.preventDefault();
            go(pageFromHref(href));
        }
    });
    window.addEventListener('popstate', function () {
        state.page = pageFromHref(window.location.href);
        render();
    });

    async function start() {
        state.page = pageFromHref(window.location.href);
        const ticket = ++state.render;
        show(loading('Argo Books'));
        try {
            state.session = await api('POST', 'session.php');
        } catch (error) {
            if (ticket === state.render) {
                show(failure('Argo Books', error, start));
            }
            return;
        }
        if (state.session.needs_connect && state.page === 'overview') {
            go('connect', true);
            return;
        }
        render();
    }

    start();
})();
