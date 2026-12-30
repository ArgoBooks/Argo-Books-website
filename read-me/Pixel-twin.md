# Pixel Twin

The website side of Pixel Twin, the desktop-pet game where a player pays \$2.99 CAD, or \$6.99 CAD for three in the website copy, to turn a photo of their pet into an animated pixel pet. The game talks to the endpoints under `api/pixeltwin/`; the code lives in `pixeltwin/lib/`. All prices to players are in CAD.

## How an order moves

1. The game signs in with a Steam ticket, or the website copy with its key, and gets a session token (`session`).
2. The player chooses a photo. The photo check (`check`) asks Gemini whether it is one real animal of a kind on the list (see Animals), and on a pass opens a `checked` order.
3. The player pays through Steam, or through Stripe Checkout on the website copy (`buy`, then `finalize`). The order becomes `paid` with three tries.
4. Each try draws the character (`draw`). A failed drawing gives the try back. A drawn character is previewed and either redrawn or kept (`keep`).
5. Keeping the character queues nine animation clips, ten for a bird that flies or eleven for a turtle. When all of them are done the order is `ready`, the game downloads it (`result`) and confirms (`done`), and the order is `delivered`.

Statuses: `checked`, `paying`, `paid`, `drawing`, `drawn`, `animating`, `ready`, `delivered`, `failed`, `expired`. A `failed` order with `animate_failed` can be kept again, which re-runs only the clips that failed.

## Website players

The free website copy of Pixel Twin has no Steam account. It signs in to `session` with `{key}`, a random key it keeps on one computer, and the server knows the player only as the SHA-256 of that key: 64 lowercase hex characters, kept in `pixeltwin_orders.steam_id`. A Steam ID is 17 digits, so the two never collide.

### Buying through Stripe

A website player pays \$2.99 CAD through Stripe Checkout, on the Slow Sunday Stripe account (the store's keys, see `read-me/Slow-sunday-store.md`). `buy` opens the Checkout Session and the game opens its page in the browser. While the page is open the game sends `finalize` with `authorized: true` every 3 seconds, for up to 30 minutes, and each one asks Stripe whether the session is paid. When the player gives up or the wait runs out, the game sends `finalize` with `authorized: false`, which expires the page and puts the order back to `checked`, unless Stripe says it was paid. The store webhook (`webhooks/slowsunday-stripe.php`) also marks the photo pet `paid` with three tries, and the Pixel Twin cron asks Stripe about checkouts left open, so a buyer who closes the game still gets the pet. A full refund in Stripe, or a dispute the buyer wins, ends the order's unused tries, through the same webhook; a pet already drawn or kept stays the player's, and a partial refund changes nothing. The order keeps the Checkout Session id in `stripe_session_id` and the buyer's email, trimmed and lowercased, in `email`.

### Packs of three

A website player can also buy three photo pets for \$6.99 CAD: `buy` with `pack: true` opens a Checkout Session for the pack, with `pixeltwin_pack` in its metadata. The order that paid is the first pet, and the payment adds two rows to `pixeltwin_credits`, one per pet left to make, keyed on the order and a slot so recording the payment twice adds none. When the player buys the next photo, `buy` spends one of those credits before it would open a page: the order becomes `paid` with three tries and the pack's email, with no Checkout Session and no amount, so the store stats count the pack once. Each answer about a website purchase carries `credits`, the pets left, and the game shows them on the buy page in place of the prices. A full refund of the pack cancels the credits not yet spent and ends the unused tries of the pets made from it. Steam sells one pet at a time.

### Gifts

Anyone can give one photo pet for \$2.99 CAD, or three for \$6.99 CAD, from the Pixel Twin page of slowsundaygames.com. The page posts to `api/slowsunday/gift.php`, which adds an `open` row to `pixeltwin_gifts` and opens a Stripe Checkout Session with `pixeltwin_gift` in its metadata. Stripe sends the buyer to `/thanks/gift/?session=<id>`, which asks `gift-code.php` every few seconds until the gift is paid and then shows the code.

The payment is recorded by whichever comes first: the thanks page, the store webhook or the Pixel Twin cron, which asks Stripe about gift checkouts still open after five minutes, at most 50 a run, oldest first. A gift checkout still open 25 hours after it opened is expired without asking, since Stripe closes its page after 24 hours; a payment made before then is still recorded by the webhook or the thanks page. Recording is keyed on the Checkout Session, so it happens once. It gives the gift a 12-letter code from an alphabet with no 0, O, 1 or I, shown as `XXXX-XXXX-XXXX`, and emails the code to the buyer once with a note telling the friend where to get the game. A failed email is sent again by the cron for 2 days.

The friend types the code under **Have a gift code?** on the Make a pet page of the website copy (`redeem`). The first player to type it holds the gift: the server adds one row to `pixeltwin_credits` per pet, with `gift_id` and no email, and `buy` spends them like pets left from a pack. Credits from a gift never carry the buyer's email, so restoring by the buyer's email never moves the friend's pets. Typing the code again on another computer moves the gift instead: its unspent credits and its unfinished orders go to the new key, and the pets already made from it come back with their kept pixel art, the way `restore` returns them. A full refund, or a dispute the buyer wins, cancels a code not yet typed, takes back the pets not made yet and ends the unused tries of those made from it. Pets already kept stay.

The store stats count a gift once, as a sale of Pixel Twin, and note how many of the sales were gifts.

### Kept pixel art and recovery

A website player has nothing to sign in with on another computer, so when the game confirms a website pet (`done`) the server keeps its pixel art in `storage/pixeltwin/kept/<orderId>.json`: the species, the character and every clip frame, exactly as `result` sends them, plus any clips `extras` adds later. It never keeps the photo, the pet's name or the words describing it. The cron's folder cleanup only walks the numbered order folders, so `kept` survives it. Steam pets keep nothing.

To get its pets back on another computer, a website player types the email they paid with (`restore-code`), gets a 6-digit code by email, valid 15 minutes with 5 tries, and types it (`restore`). The right code returns every kept pet of that email, oldest first, and moves the email's paid but unfinished orders (`paid`, `drawing`, `drawn`, `animating`, `ready`, and `failed` with `animate_failed`) and its unspent pack credits to the new key. A code is sent when the email has a kept pet, an order that can move or a pack credit left, so a buyer who changes computers before the pet is finished can still bring it over. `restore` answers how many orders it moved in `moved`. A code is used once. Pet codes live in `slowsunday_restore_codes` with `scope` `pixeltwin`, so a store code and a pet code for the same email never replace or satisfy each other. `restore-code` answers `{success: true, sent: true}` for any valid email, whether or not it has pets.

## Animals

Each animal's profile is in `pixeltwin/lib/animals.php`: its body, its PixelLab template, its start view, the words for its drawing and clips, and whether players can make it yet. The photo check accepts only the animals switched on and turns away the rest, free, with "Pixel Twin can't make that animal yet."

| Id | Body | PixelLab template |
|---|---|---|
| `cat` | walker | `cat` |
| `dog` | walker | `dog` |
| `rabbit` | walker | `cat` |
| `guinea_pig` | walker | `cat` |
| `hamster` | walker | `cat` |
| `ferret` | walker | `cat` |
| `chinchilla` | walker | `cat` |
| `rat` | walker | `cat` |
| `hedgehog` | walker | `cat` |
| `gerbil` | walker | `cat` |
| `mouse` | walker | `cat` |
| `horse` | walker | `horse` |
| `donkey` | walker | `horse` |
| `llama` | walker | `horse` |
| `goat` | walker | `horse` |
| `sheep` | walker | `horse` |
| `pig` | walker | `horse` |
| `budgie` | bird | `custom` |
| `cockatiel` | bird | `custom` |
| `parrot` | bird | `custom` |
| `canary` | bird | `custom` |
| `chicken` | bird | `custom` |
| `duck` | bird | `custom` |
| `lizard` | crawler | `custom` |
| `turtle` | crawler | `custom` |
| `snake` | crawler | `custom` |

To switch an animal off, switch it off in both repos, this one and the Pixel Twin project, so the game's list and its ready-made pets stay honest: set `'on' => false` for it in `pixeltwin/lib/animals.php` and deploy, and in the Pixel Twin project run `python tools/art/gallery.py remove <animal>`, which sets `"on": false` in `game/data/animals.json` and takes its ready-made pet out of `game/pets/`. Once the server is deployed, new orders for it stop at the photo check. An order already paid for it can still be drawn.

What each body changes:

- **Template:** the drawing request sends the animal's template as `template_id`. Birds and crawlers use `custom`.
- **Drawing pose:** the drawing prompt ends with the body's pose, from `pixeltwin_draw_suffix()`: "standing on all four legs" for walkers, "perched upright on two feet" for birds and "low to the ground, stretched out" for crawlers.
- **Written clips:** walkers use PixelLab's template actions for idle, walk and run and written actions for the rest, as the cat and dog always have. A walker's own words can replace a template action where its test pet needs it: the guinea pig's run is written, because the cat template's run gives it a tail. Birds and crawlers use written actions for every clip, and each one also names the pet and how it stands.
- **`fly`:** birds get a tenth clip, `fly`, so a bird order is ready only when all ten clips are done.
- **Turtle shell clips:** turtles get `head_in`, the head pulled into the shell, drawn from the character, and `shell`, the legs and tail pulled in too, drawn on from the last frame of `head_in`. The game plays them when the mouse shakes near the turtle. A turtle order is ready only when all eleven clips are done. Turtles delivered before these clips existed get them through `extras`.
- **The snake's start view:** its east view comes out as a coil, so the snake is taken from its north-east view, a clean right-facing profile. That view is the drawing the player sees and the first frame of every clip that starts from the character, and each new try replaces it.

An animal is switched on only after its test pet passes this bar: judged against the cat and dog in `game/pets/`, the test pet reads as that animal, keeps its colours and shape in every frame, and every clip loops or settles cleanly.

### Testing a new animal

`tests/manual/pixeltwin_animal_test.php` makes an animal's test pet through the real pipeline, on local Laragon only, and spends real PixelLab credit. Run it from this folder as `php tests/manual/pixeltwin_animal_test.php <command> <animal> [options]`.

| Command | What it does |
|---|---|
| `start <animal> [--fresh]` | Checks `photos/animals/<animal>.png` in the Pixel Twin project with the photo check, allowing only that animal, marks the order paid with three tries, and draws it. A rejection prints the reason and exits 2. |
| `start <animal> --text="<subject>" [--fresh]` | Draws the character from words with `/create-character-pro-flash` instead, and opens a drawn order for it with no tries left to redraw. |
| `redraw <animal> [--note="..."]` | Draws again with a correction note. |
| `keep <animal>` | Keeps the drawing, makes the clips and writes the frames to `photos/animals/<animal>/frames/`. |
| `retry <animal>` | Runs again only the clips PixelLab failed. |
| `redo <animal> --clips=a,b` | Makes the named clips again on a ready order, with the words as they are now in `animals.php`. Naming `liedown` redoes `sleep_loop` too, and `pounce` redoes `pounce_land`. |
| `finish <animal>` | Closes the test order and deletes its stored text and art. |
| `spent` | Prints the Part 1 spend and each animal's. |

`--fresh` starts a new order for an animal that already has one. Each `start`, `redraw` and `redo` is a try; an animal gets three. A drawn order's picture is saved as `photos/animals/<animal>/try<N>_east.png`.

**The local-only guard.** The script refuses to run unless it is on Windows, in the CLI, with `APP_ENV=sandbox`, `DB_HOST` of `localhost` or `127.0.0.1`, and `DB_NAME=argo_books`, so no test row ever reaches the shared database. It runs at most two PixelLab jobs at once, since the account allows eight and the live server uses up to six.

**Spend.** Every PixelLab job is logged in the Pixel Twin project's `tools/art/ledger.csv`, in the columns `tools/art/pixellab.py` writes, under a name starting `more_pets_1/<animal>/`. Before each step that spends, the script adds the step's estimate to the spend so far and stops if that would pass `--cap` (US\$, at most 15, and 15 when it is left out). The estimates are US\$0.12 for a drawing, US\$0.06 for a drawing from words, US\$0.16 for a set of clips and US\$0.03 for one clip. It reads `PIXELLAB_TOKEN` from this folder's `.env`, or from the Pixel Twin project's `.env` when that one is missing or refused.

**Exit codes.** 2 the photo check turned the photo away, 3 timed out (20 minutes for a drawing, 40 for clips), 4 stopped by the cap, 5 PixelLab failed, 6 a fourth try.

**Building and judging.** In the Pixel Twin project, build the frames into a pet with `game/tools/build_test_pet.gd`, then make a contact sheet beside the cat and dog and print its numbers:

```
"$GODOT" --headless --path game --script res://tools/build_test_pet.gd -- --in="<project>/photos/animals/<animal>/frames" --out="<project>/assets/test_pets/<animal>" --species=<animal>
python tools/art/pet_frames.py contact cat dog assets/test_pets/<animal> --packed --out previews/animals/<animal>_try<N>.png
python tools/art/pet_frames.py check assets/test_pets/<animal>
```

The test pet passes when, judged against the cat and dog on the same sheet, it reads as that animal, keeps its colours and shape in every frame, and every clip loops or settles cleanly. A colour drift over 0.35, a frame facing west, or a loop gap over 0.25 in `check` each needs a second look. `check` also prints each frame's lift, the pixels between its lowest opaque row and the ground row: walk and run may lift 1 to 2 pixels in any frame and 3 in at most one frame, and held poses and happy stay on the ground row in every frame. A passing animal becomes a ready-made pet in the game's `game/pets/<animal>/` with `python tools/art/gallery.py add <animal>` and is switched on here with `'on' => true`.

## Endpoints

Every endpoint is a JSON `POST`. All but `session` and `restore-code` need the session token as `Authorization: Bearer <token>`. Tokens last 12 hours.

| Endpoint | What it does |
|---|---|
| `session` | Checks a Steam auth ticket with Steam's publisher Web API and returns a signed session token and the Steam ID. The website copy sends `{key}` instead: the player id is the key's SHA-256, the key itself is never stored, and only the token comes back. Outside production a key signs in only where the dev bypass is allowed. |
| `check` | Takes a base64 PNG, runs the free photo check and, when it passes, stores the photo encrypted and opens a `checked` order. A rejected photo returns the reason and a message and creates nothing. Returns 503 `CHECK_UNAVAILABLE` when Gemini cannot be reached or gives no answer. |
| `buy` | Starts the Steam purchase for an order (`InitTxn`) in the player's currency. The price table is in `pixeltwin/lib/prices.php`. For a website player it first spends a pet left from a pack, answering `{status: "paid", order, credits}`; otherwise it opens a Stripe Checkout Session for \$2.99 CAD, or \$6.99 CAD with `pack: true`, and answers `{status: "paying", checkoutUrl}`, the same page again while it is still open, or `{status: "paid", order, credits}` once it is paid. |
| `finalize` | Completes the purchase after the player approves it in the Steam overlay, or cancels it when `authorized` is false. Marks the order `paid` and sets three tries. When `FinalizeTxn` fails, and before a cancel, it asks Steam (`QueryTxn`) whether the money was taken: an approved purchase is finished and a charged one is marked `paid`, so a lost answer never leads to a second charge. If Steam cannot be asked, a cancel answers `STEAM_ERROR` and the order stays `paying`. For a website player it asks Stripe about the order's Checkout Session instead: with `authorized: true` a paid session marks the order `paid` with three tries and an open one leaves it `paying`; with `authorized: false` it expires the page and puts the order back to `checked`, unless the session was paid. If Stripe cannot be asked it answers `STRIPE_ERROR` and the order stays `paying`. |
| `draw` | Spends a try and queues the character drawing, with an optional correction note. If the photo was cleared after a day away, the game can send it again with this call; a photo sent again goes through the same animal check, which still accepts the order's own animal if it has been switched off since, counts against the check limits, and on a rejection answers `PHOTO_REJECTED` without spending a try. |
| `order` | The polling call. Polls PixelLab for the order's running jobs, starts queued ones and returns the order, its progress (clips done of nine, ten for a bird that flies or eleven for a turtle) and, while drawn, a preview of the character. |
| `keep` | Keeps the drawn character and queues the nine clips, ten for a bird that flies or eleven for a turtle, deleting the photo. On a failed order it re-queues only the failed clips. |
| `result` | Returns the character and every clip frame as base64, for a `ready` order. |
| `done` | The game confirms it saved the pet. Marks the order `delivered` and deletes its stored clips. |
| `extras` | `{orderId}`, for a `delivered` turtle drawn before its shell clips. Queues `head_in` and `shell` the first time, and again if the order's folder has been cleared, then answers `{status: "drawing", progress}` or `{status: "done", species, character, clips}`, where `character` is the first frame of `head_in`. A website pet's kept copy gets the clips too. Answers 409 `NO_EXTRAS` for any other order and 409 `EXTRAS_FAILED` when PixelLab fails a clip twice. The game asks once each start, and every 20 seconds while the clips are drawn. |
| `restore-code` | `{email}`, no session. Always `{success: true, sent: true}` for a valid email. An email with kept website pets, or with paid orders not yet delivered, gets a 6-digit code. |
| `restore` | `{email, code}`, needs a website session. Returns `{success: true, pets: [{id, species, character, clips}], moved}`, where `moved` counts the unfinished orders moved to this key, or 400 `WRONG_CODE`. |
| `orders` | Lists the signed-in player's orders worth showing in the game (checked and not yet bought, paid, in progress, ready, or failed and retryable). For a website player it also returns `credits`, the pets left from packs and gifts. |
| `redeem` | `{code}`, needs a website session. Adds a gift to the player, or moves it from another computer (see Gifts). Answers `{success: true, result, credits, pets, moved}`, where `result` is `added`, `already` (this player holds it already) or `moved`, and `pets` lists the kept pets made from the gift when it moved. 400 `WRONG_CODE` for a code that is not a paid gift of this environment, 409 `GIFT_CANCELLED` for a refunded one, 403 `WEB_ONLY` for a Steam player. |

## Environment variables

Set in `.env`. `APP_ENV` decides the Steam interface and which rows the code touches.

| Variable | Meaning |
|---|---|
| `PIXELTWIN_STEAM_APP_ID` | The game's Steam App ID. |
| `PIXELTWIN_STEAM_WEB_API_KEY` | The publisher Web API key (see Steam setup). |
| `PIXELLAB_TOKEN` | PixelLab API token. |
| `GEMINI_API_KEY` | Used for the photo check. The same key the rest of the site uses for Gemini. |
| `PIXELTWIN_SESSION_SECRET` | Signs session tokens. Must be at least 32 characters; shorter or empty means sessions are refused. |
| `PIXELTWIN_VISION_MODEL` | Optional. The Gemini model for the photo check. Default `gemini-3.5-flash`. |
| `PIXELTWIN_MAX_PIXELLAB_JOBS` | Optional. How many PixelLab jobs may run at once across the whole account. Default 6. |
| `PIXELTWIN_DEV_BYPASS` | Local testing only, see below. |
| `PIXELTWIN_SANDBOX_STEAM_IDS` | Comma-separated Steam IDs allowed to sign in when `APP_ENV` is not `production`. Nobody else gets a session there, since a sandbox purchase moves no money but the work still costs Gemini and PixelLab credit. The dev bypass ID needs no listing. |

### Rate limits

Defined in `config/rate_limits.php`. Each one can be overridden with `RL_<NAME>_MAX` and `RL_<NAME>_WINDOW` (seconds) in `.env`.

| Limit | Default | Applies to |
|---|---|---|
| `RL_PIXELTWIN_SESSION_IP_*` | 30 per 15 minutes | `session`, per IP |
| `RL_PIXELTWIN_CHECK_STEAM_*` | 12 per day | `check`, per Steam ID |
| `RL_PIXELTWIN_CHECK_IP_*` | 40 per day | `check`, per IP |
| `RL_PIXELTWIN_CHECK_GLOBAL_*` | 3000 per day | `check`, every player together, so a script over many free accounts shows up as refusals and not as a bill |
| `RL_PIXELTWIN_BUY_STEAM_*` | 30 per day | `buy` and `finalize`, per Steam ID or website player. The website copy's `finalize` with `authorized: true`, sent every 3 seconds while the payment page is open, counts against `RL_PIXELTWIN_POLL_STEAM_*` instead |
| `RL_PIXELTWIN_BUY_IP_*` | 80 per day | `buy` and `finalize`, per IP, apart from the website copy's `finalize` with `authorized: true` |
| `RL_PIXELTWIN_POLL_STEAM_*` | 900 per 15 minutes | `orders`, `order`, `draw`, `keep`, `result`, `done`, and the website copy's `finalize` with `authorized: true`, per Steam ID or website player |
| `RL_PIXELTWIN_RESTORE_CODE_IP_*` | 10 per hour | `restore-code`, per IP |
| `RL_PIXELTWIN_RESTORE_CODE_EMAIL_*` | 5 per hour | `restore-code`, per email |
| `RL_PIXELTWIN_RESTORE_IP_*` | 30 per hour | `restore`, per IP |
| `RL_PIXELTWIN_RESTORE_EMAIL_*` | 15 per hour | `restore`, per email |
| `RL_PIXELTWIN_GIFT_REDEEM_PLAYER_*` | 10 per hour | `redeem`, per website player |
| `RL_PIXELTWIN_GIFT_REDEEM_IP_*` | 20 per hour | `redeem`, per IP |
| `RL_PIXELTWIN_GIFT_CHECKOUT_IP_*` | 20 per hour | the store's `gift`, per IP |
| `RL_PIXELTWIN_GIFT_CODE_IP_*` | 120 per 15 minutes | the store's `gift-code`, per IP, which the thanks page asks every few seconds |

## Dev bypass for local testing

Steam tickets only exist inside the running game with Steam open. To test without them, set `PIXELTWIN_DEV_BYPASS=1` in `.env` and send the ticket `dev` to `session`. It returns a session for the fixed test Steam ID `76561190000000001`.

The bypass only works when all of these are true: `APP_ENV` is `sandbox`, the flag is exactly `1`, and the request comes from `127.0.0.1` or `::1`. In production the dev Steam ID is refused everywhere, even with a valid signature.

## Steam setup

- Create a publisher Web API key in Steamworks (Users & Permissions, Manage Groups, the publisher group) and put it in `PIXELTWIN_STEAM_WEB_API_KEY`. A normal user key does not work for `AuthenticateUserTicket` or the microtransaction API.
- Turn on microtransactions for the app in Steamworks and add the item.
- Outside production the code calls the sandbox interface, `ISteamMicroTxnSandbox`. Production calls `ISteamMicroTxn`. The choice follows `APP_ENV`, in `pixeltwin_config()`.
- Prices are set per currency in `pixeltwin/lib/prices.php`. CAD is \$2.99.

## Cleanup

`cron/pixeltwin.php` runs every 5 minutes (see `read-me/Cron-jobs.md`). It advances orders nobody is polling, including the shell clips of a delivered turtle, times out stuck jobs, asks Steam about Steam purchases, and Stripe about website Checkout Sessions, left unfinished for a day (a charged one becomes `paid`, so a website buyer who closed the game before the payment went through still gets the pet), expires unpaid orders after a day, and deletes photos a day after their last use and clip folders once an order is delivered or expired. A photo is also deleted as soon as the character is kept. Delivering an order, or expiring it, also clears its description, short name and correction note, as the privacy policy promises; the order keeps its Steam ID, species and payment.

Kept pixel art in `storage/pixeltwin/kept/` is never deleted by the cron.

Production and dev share the database but each has its own `storage/pixeltwin/` folder, so each server's cron deletes only its own environment's photos and folders. If dev is ever used for Pixel Twin, give it its own cron entry, or its photos stay on its disk.

The admin page is at `https://slowsundaygames.com/admin/pixel-twin/`. It shows checks and rejections by reason (from `pixeltwin_checks`), paid and delivered orders, failures and the PixelLab jobs running now. It shows only the last four digits of a Steam ID and never the photo or description.

## Costs

- **Photo check:** one Gemini call per check, with the photo, at low thinking, about \$0.01 CAD. Rejected photos cost the same as passed ones, which is why `check` is rate limited. See `read-me/Api-costs.md`.
- **PixelLab:** about \$0.22 of PixelLab credit per photo pet, and about \$0.45 if all three tries are used. Animations are only made for the pet the player keeps. A turtle's two shell clips add about \$0.03 CAD.

## HeidiSQL block

The database is shared by production and dev, so run this once. The `CREATE TABLE` statements and the first `ALTER TABLE` are safe to run again. The other `ALTER TABLE` statements run once: a second run fails on the columns that already exist.

The website block, the next two `ALTER TABLE` statements, adds the website columns and the restore code scope, and needs `slowsunday_restore_codes` to exist first. The last one adds `refunded_at`, which the Slow Sunday stats page uses to take a refunded photo pet out of the revenue. Run it before deploying the code that writes it, or a refund fails to record.

The gift block, the `CREATE TABLE` for `pixeltwin_gifts` and the last `ALTER TABLE`, lets a credit come from a gift. Run it before deploying the gift code, or every gift payment fails to record.

The first `ALTER TABLE` line widens `species` on a table made when only cats and dogs were allowed, and running it again changes nothing. Run it once before deploying server code that allows the new animals, or an order for any other animal fails when it is saved.

```sql
CREATE TABLE IF NOT EXISTS pixeltwin_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    steam_id VARCHAR(20) NOT NULL,
    status ENUM('checked','paying','paid','drawing','drawn','animating','ready','delivered','failed','expired') NOT NULL DEFAULT 'checked',
    species VARCHAR(20) NOT NULL,
    short_name VARCHAR(80) NOT NULL,
    description TEXT NOT NULL,
    photo_file CHAR(64) DEFAULT NULL COMMENT 'Random name of the photo under storage/pixeltwin.',
    tries_left TINYINT NOT NULL DEFAULT 0,
    tries_used TINYINT NOT NULL DEFAULT 0,
    currency CHAR(3) DEFAULT NULL,
    amount_cents INT DEFAULT NULL,
    steam_transid VARCHAR(32) DEFAULT NULL,
    steam_order_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Fresh per InitTxn, because Steam rejects a reused orderid.',
    paid_at DATETIME DEFAULT NULL,
    character_id VARCHAR(64) DEFAULT NULL,
    note VARCHAR(200) DEFAULT NULL,
    error_code VARCHAR(40) DEFAULT NULL,
    last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pto_env_steam (environment, steam_id),
    UNIQUE KEY uq_pto_steam_order (steam_order_id),
    INDEX idx_pto_status_used (status, last_used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pixeltwin_orders MODIFY species VARCHAR(20) NOT NULL;

ALTER TABLE pixeltwin_orders
    MODIFY steam_id VARCHAR(64) NOT NULL COMMENT 'Steam ID, or for the website copy the SHA-256 of its secret key.',
    ADD COLUMN stripe_session_id VARCHAR(255) DEFAULT NULL COMMENT 'Stripe Checkout Session of a website purchase.' AFTER steam_order_id,
    ADD COLUMN email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email of a website purchase, for getting photo pets back.' AFTER stripe_session_id,
    ADD INDEX idx_pto_env_email (environment, email);

ALTER TABLE slowsunday_restore_codes
    ADD COLUMN scope VARCHAR(20) NOT NULL DEFAULT 'games' COMMENT 'games for the store, pixeltwin for photo pets.' AFTER email;

ALTER TABLE pixeltwin_orders
    ADD COLUMN refunded_at DATETIME DEFAULT NULL COMMENT 'When Stripe fully refunded a website purchase.' AFTER paid_at;

CREATE TABLE IF NOT EXISTS pixeltwin_jobs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    order_id BIGINT NOT NULL,
    kind VARCHAR(20) NOT NULL COMMENT 'character, or the name of an animation clip.',
    depends_on VARCHAR(20) DEFAULT NULL,
    pixellab_job_id VARCHAR(64) DEFAULT NULL,
    character_id VARCHAR(64) DEFAULT NULL,
    status ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
    attempts TINYINT NOT NULL DEFAULT 0,
    frames TINYINT DEFAULT NULL,
    error VARCHAR(400) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ptj_status (status),
    INDEX idx_ptj_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_credits (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    steam_id VARCHAR(64) NOT NULL COMMENT 'The website player who can spend it: the SHA-256 of their key.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email the pack was paid with, for moving it to another computer. NULL for a gift.',
    pack_order_id BIGINT DEFAULT NULL COMMENT 'The order whose payment bought the pack, or NULL for a gift.',
    gift_id BIGINT DEFAULT NULL COMMENT 'The gift the pet came from, or NULL for a pack.',
    slot TINYINT NOT NULL COMMENT 'Which pet of the pack or gift this is, so recording it twice adds none.',
    used_by_order_id BIGINT DEFAULT NULL COMMENT 'The order it paid for.',
    used_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL COMMENT 'When a full refund of the pack cancelled it unused.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ptcr_pack_slot (pack_order_id, slot),
    UNIQUE KEY uq_ptcr_gift_slot (gift_id, slot),
    UNIQUE KEY uq_ptcr_used_by (used_by_order_id),
    INDEX idx_ptcr_env_steam (environment, steam_id),
    INDEX idx_ptcr_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pixeltwin_gifts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    status ENUM('open','paid','expired') NOT NULL DEFAULT 'open',
    pets TINYINT NOT NULL COMMENT 'How many photo pets the gift gives: 1 or 3.',
    stripe_session_id VARCHAR(255) DEFAULT NULL,
    code CHAR(12) DEFAULT NULL COMMENT 'The gift code without its dashes, made when the payment is recorded.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email of the buyer, who is sent the code.',
    currency CHAR(3) DEFAULT NULL,
    amount_cents INT DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    email_sent_at DATETIME DEFAULT NULL,
    redeemed_by VARCHAR(64) DEFAULT NULL COMMENT 'The website player who holds the gift now: the SHA-256 of their key.',
    redeemed_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ptg_code (code),
    UNIQUE KEY uq_ptg_session (stripe_session_id),
    INDEX idx_ptg_env_status (environment, status),
    INDEX idx_ptg_env_paid (environment, paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pixeltwin_credits
    MODIFY email VARCHAR(255) DEFAULT NULL COMMENT 'Lowercased email the pack was paid with, for moving it to another computer. NULL for a gift.',
    MODIFY pack_order_id BIGINT DEFAULT NULL COMMENT 'The order whose payment bought the pack, or NULL for a gift.',
    ADD COLUMN gift_id BIGINT DEFAULT NULL COMMENT 'The gift the pet came from, or NULL for a pack.' AFTER pack_order_id,
    MODIFY slot TINYINT NOT NULL COMMENT 'Which pet of the pack or gift this is, so recording it twice adds none.',
    ADD UNIQUE KEY uq_ptcr_gift_slot (gift_id, slot);

CREATE TABLE IF NOT EXISTS pixeltwin_checks (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    reason VARCHAR(30) DEFAULT NULL COMMENT 'Why the photo was rejected. NULL means it passed.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ptc_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
