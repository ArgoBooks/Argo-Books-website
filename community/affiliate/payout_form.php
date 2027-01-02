<?php
// The payout choice inside the affiliate application, the affiliate dashboard and the accountant dashboard; the including page sets $payout_state from payout_form_state().
require_once __DIR__ . '/payout_methods.php';

$pay_h = fn($value): string => htmlspecialchars((string) $value);
$pay_currencies = wise_payout_currencies();
$pay_fields = wise_payout_fields();
$pay_method = $payout_state['method'];
$pay_currency = isset($pay_currencies[$payout_state['currency']]) ? $payout_state['currency'] : '';
$pay_needs = $pay_currency !== '' ? wise_payout_detail_fields($pay_currency) : [];
$pay_note = $pay_currencies[$pay_currency]['note'] ?? '';
?>
<div class="aff-pay" data-pay-form>
    <p class="aff-pay-title">How you want to be paid</p>
    <div class="aff-pay-methods">
        <label class="aff-pay-option">
            <input type="radio" name="payout_method" value="paypal" <?= $pay_method === 'paypal' ? 'checked' : '' ?>>
            <span><strong>PayPal</strong>In Canadian dollars, to your PayPal account.</span>
        </label>
        <label class="aff-pay-option">
            <input type="radio" name="payout_method" value="wise" <?= $pay_method === 'wise' ? 'checked' : '' ?>>
            <span><strong>Wise</strong>In your own currency, to your Wise account or your bank.</span>
        </label>
    </div>

    <div data-pay-method="paypal" <?= $pay_method === 'paypal' ? '' : 'hidden' ?>>
        <div class="aff-field">
            <label for="paypal_email">PayPal email</label>
            <input type="email" id="paypal_email" name="paypal_email" maxlength="255" value="<?= $pay_h($payout_state['paypal_email']) ?>">
        </div>
    </div>

    <div data-pay-method="wise" <?= $pay_method === 'wise' ? '' : 'hidden' ?>>
        <div class="aff-field">
            <label for="wise_currency">Currency you want to receive</label>
            <select id="wise_currency" name="wise_currency">
                <option value="">Choose a currency</option>
                <?php foreach ($pay_currencies as $code => $currency): ?>
                <option value="<?= $pay_h($code) ?>" data-fields="<?= $pay_h(implode(' ', $currency['fields'] ?? [])) ?>" data-name="<?= $pay_h($currency['name']) ?>" data-note="<?= $pay_h($currency['note'] ?? '') ?>" <?= $code === $pay_currency ? 'selected' : '' ?>><?= $pay_h($code . ', ' . $currency['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <small>Your payout is worked out in CAD, and Wise converts it when it is sent.</small>
        </div>

        <div class="aff-field" data-wise-email <?= $pay_needs === [] ? '' : 'hidden' ?>>
            <label for="wise_email">Email for Wise</label>
            <input type="email" id="wise_email" name="wise_email" maxlength="255" value="<?= $pay_h($payout_state['wise_email']) ?>">
            <small>Wise emails you here when a payout is sent. If this address has no Wise account yet, open one with it within 10 days to collect the money.</small>
            <small class="aff-pay-currency-note" data-wise-note <?= $pay_note === '' ? 'hidden' : '' ?>><?= $pay_h($pay_note) ?></small>
        </div>

        <div class="aff-pay-details" data-wise-details <?= $pay_needs === [] ? 'hidden' : '' ?>>
            <p class="aff-pay-note">Wise cannot pay <span data-wise-name><?= $pay_h($pay_currencies[$pay_currency]['name'] ?? '') ?></span> by email, so it needs these details. They are stored encrypted, and after you save only the last four characters are shown.</p>
            <?php if ($payout_state['saved_destination'] !== null): ?>
            <p class="aff-pay-saved" data-saved-for="<?= $pay_h($payout_state['saved_currency']) ?>" <?= $payout_state['saved_currency'] === $pay_currency ? '' : 'hidden' ?>>Saved: <?= $pay_h($payout_state['saved_destination']) ?>. Leave these empty to keep it.</p>
            <?php endif; ?>
            <?php foreach ($pay_fields as $field => $spec): ?>
            <div class="aff-field" data-wise-field="<?= $pay_h($field) ?>" <?= in_array($field, $pay_needs, true) ? '' : 'hidden' ?>>
                <label for="wise_<?= $pay_h($field) ?>"><?= $pay_h($spec['label']) ?></label>
                <?php if ($field === 'mobile_network'): ?>
                <select id="wise_mobile_network" name="wise_mobile_network">
                    <option value="">Choose your wallet</option>
                    <?php foreach (WISE_GHS_NETWORKS as $network): ?>
                    <option value="<?= $pay_h($network) ?>" <?= $payout_state['details'][$field] === $network ? 'selected' : '' ?>><?= $pay_h($network) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <input type="text" id="wise_<?= $pay_h($field) ?>" name="wise_<?= $pay_h($field) ?>" maxlength="300" autocomplete="off" value="<?= $pay_h($payout_state['details'][$field]) ?>">
                <?php endif; ?>
                <?php if ($field === 'account_name'): ?>
                <small data-name-hint="UAH" <?= $pay_currency === 'UAH' ? '' : 'hidden' ?>>Last name first, then first name, as your bank has it.</small>
                <?php elseif ($spec['hint'] !== ''): ?>
                <small><?= $pay_h($spec['hint']) ?></small>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script>
(function () {
    document.querySelectorAll('[data-pay-form]').forEach(function (box) {
        const select = box.querySelector('#wise_currency');
        function sync() {
            const picked = box.querySelector('input[name="payout_method"]:checked');
            const method = picked ? picked.value : 'paypal';
            box.querySelectorAll('[data-pay-method]').forEach(function (panel) { panel.hidden = panel.dataset.payMethod !== method; });
            const option = select.options[select.selectedIndex];
            const fields = option && option.dataset.fields ? option.dataset.fields.split(' ') : [];
            const currency = option ? option.value : '';
            box.querySelector('[data-wise-email]').hidden = fields.length > 0;
            box.querySelector('[data-wise-details]').hidden = fields.length === 0;
            box.querySelector('[data-wise-name]').textContent = (option && option.dataset.name) || '';
            const note = box.querySelector('[data-wise-note]');
            note.textContent = (option && option.dataset.note) || '';
            note.hidden = note.textContent === '';
            box.querySelectorAll('[data-wise-field]').forEach(function (field) { field.hidden = fields.indexOf(field.dataset.wiseField) === -1; });
            box.querySelectorAll('[data-saved-for]').forEach(function (line) { line.hidden = line.dataset.savedFor !== currency; });
            box.querySelectorAll('[data-name-hint]').forEach(function (hint) { hint.hidden = hint.dataset.nameHint !== currency; });
        }
        box.addEventListener('change', sync);
    });
})();
</script>
