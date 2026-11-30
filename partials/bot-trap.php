<?php
// A caught bot gets the same reply as a real success, so it has no reason to change anything and try again.

if (!function_exists('bot_trap_field')) {

    /** Render the hidden box. Scripts that post the form themselves read it with [data-bot-trap]. */
    function bot_trap_field(): void
    {
        // People can't see this box, but bots can't resist filling in any box they find, so anything typed here is a bot turning itself in.
        ?>
        <div aria-hidden="true" style="position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden;">
            <label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off" data-bot-trap></label>
        </div>
        <?php
    }

    /** Whether the hidden box came back filled in, read from $_POST unless a JSON body is given. */
    function bot_trap_caught(?array $fields = null): bool
    {
        $fields ??= $_POST;
        return trim((string) ($fields['website'] ?? '')) !== '';
    }
}
