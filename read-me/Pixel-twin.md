# Pixel Twin

The website side of Pixel Twin, the desktop-pet game where a player pays \$2.99 CAD to turn a photo of their pet into an animated pixel pet. The game talks to the endpoints under `api/pixeltwin/`; the code lives in `pixeltwin/lib/`. All prices to players are in CAD.

## How an order moves

1. The game signs in with a Steam ticket and gets a session token (`session`).
2. The player chooses a photo. The photo check (`check`) asks Gemini whether it is one real animal of a kind on the list (see Animals), and on a pass opens a `checked` order.
3. The player pays through Steam (`buy`, then `finalize`). The order becomes `paid` with three tries.
4. Each try draws the character (`draw`). A failed drawing gives the try back. A drawn character is previewed and either redrawn or kept (`keep`).
5. Keeping the character queues nine animation clips, or ten for a bird. When all of them are done the order is `ready`, the game downloads it (`result`) and confirms (`done`), and the order is `delivered`.

Statuses: `checked`, `paying`, `paid`, `drawing`, `drawn`, `animating`, `ready`, `delivered`, `failed`, `expired`. A `failed` order with `animate_failed` can be kept again, which re-runs only the clips that failed.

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

Every endpoint is a JSON `POST`. All but `session` need the session token as `Authorization: Bearer <token>`. Tokens last 12 hours.

| Endpoint | What it does |
|---|---|
| `session` | Checks a Steam auth ticket with Steam's publisher Web API and returns a signed session token and the Steam ID. |
| `check` | Takes a base64 PNG, runs the free photo check and, when it passes, stores the photo encrypted and opens a `checked` order. A rejected photo returns the reason and a message and creates nothing. Returns 503 `CHECK_UNAVAILABLE` when Gemini cannot be reached or gives no answer. |
| `buy` | Starts the Steam purchase for an order (`InitTxn`) in the player's currency. The price table is in `pixeltwin/lib/prices.php`. |
| `finalize` | Completes the purchase after the player approves it in the Steam overlay, or cancels it when `authorized` is false. Marks the order `paid` and sets three tries. When `FinalizeTxn` fails, and before a cancel, it asks Steam (`QueryTxn`) whether the money was taken: an approved purchase is finished and a charged one is marked `paid`, so a lost answer never leads to a second charge. If Steam cannot be asked, a cancel answers `STEAM_ERROR` and the order stays `paying`. |
| `draw` | Spends a try and queues the character drawing, with an optional correction note. If the photo was cleared after a day away, the game can send it again with this call; a photo sent again goes through the same animal check, which still accepts the order's own animal if it has been switched off since, counts against the check limits, and on a rejection answers `PHOTO_REJECTED` without spending a try. |
| `order` | The polling call. Polls PixelLab for the order's running jobs, starts queued ones and returns the order, its progress (clips done of nine, or ten for a bird) and, while drawn, a preview of the character. |
| `keep` | Keeps the drawn character and queues the nine clips, or ten for a bird, deleting the photo. On a failed order it re-queues only the failed clips. |
| `result` | Returns the character and every clip frame as base64, for a `ready` order. |
| `done` | The game confirms it saved the pet. Marks the order `delivered` and deletes its stored clips. |
| `orders` | Lists the signed-in player's orders worth showing in the game (checked and not yet bought, paid, in progress, ready, or failed and retryable). |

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
| `RL_PIXELTWIN_BUY_STEAM_*` | 30 per day | `buy` and `finalize`, per Steam ID |
| `RL_PIXELTWIN_BUY_IP_*` | 80 per day | `buy` and `finalize`, per IP |
| `RL_PIXELTWIN_POLL_STEAM_*` | 900 per 15 minutes | `orders`, `order`, `draw`, `keep`, `result`, `done`, per Steam ID |

## Dev bypass for local testing

Steam tickets only exist inside the running game with Steam open. To test without them, set `PIXELTWIN_DEV_BYPASS=1` in `.env` and send the ticket `dev` to `session`. It returns a session for the fixed test Steam ID `76561190000000001`.

The bypass only works when all of these are true: `APP_ENV` is `sandbox`, the flag is exactly `1`, and the request comes from `127.0.0.1` or `::1`. In production the dev Steam ID is refused everywhere, even with a valid signature.

## Steam setup

- Create a publisher Web API key in Steamworks (Users & Permissions, Manage Groups, the publisher group) and put it in `PIXELTWIN_STEAM_WEB_API_KEY`. A normal user key does not work for `AuthenticateUserTicket` or the microtransaction API.
- Turn on microtransactions for the app in Steamworks and add the item.
- Outside production the code calls the sandbox interface, `ISteamMicroTxnSandbox`. Production calls `ISteamMicroTxn`. The choice follows `APP_ENV`, in `pixeltwin_config()`.
- Prices are set per currency in `pixeltwin/lib/prices.php`. CAD is \$2.99.

## Cleanup

`cron/pixeltwin.php` runs every 5 minutes (see `read-me/Cron-jobs.md`). It advances orders nobody is polling, times out stuck jobs, asks Steam about purchases left unfinished for a day (a charged one becomes `paid`), expires unpaid orders after a day, and deletes photos a day after their last use and clip folders once an order is delivered or expired. A photo is also deleted as soon as the character is kept. Delivering an order, or expiring it, also clears its description, short name and correction note, as the privacy policy promises; the order keeps its Steam ID, species and payment.

Production and dev share the database but each has its own `storage/pixeltwin/` folder, so each server's cron deletes only its own environment's photos and folders. If dev is ever used for Pixel Twin, give it its own cron entry, or its photos stay on its disk.

The admin page is at `/admin/pixel-twin/`. It shows checks and rejections by reason (from `pixeltwin_checks`), paid and delivered orders, failures and the PixelLab jobs running now. It shows only the last four digits of a Steam ID and never the photo or description.

## Costs

- **Photo check:** one Gemini call per check, with the photo, at low thinking, about \$0.01 CAD. Rejected photos cost the same as passed ones, which is why `check` is rate limited. See `read-me/Api-costs.md`.
- **PixelLab:** about \$0.22 of PixelLab credit per photo pet, and about \$0.45 if all three tries are used. Animations are only made for the pet the player keeps.

## HeidiSQL block

The database is shared by production and dev, so run this once. It is safe to run again.

The `ALTER TABLE` line widens `species` on a table made when only cats and dogs were allowed, and running it again changes nothing. Run it once before deploying server code that allows the new animals, or an order for any other animal fails when it is saved.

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

CREATE TABLE IF NOT EXISTS pixeltwin_checks (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    reason VARCHAR(30) DEFAULT NULL COMMENT 'Why the photo was rejected. NULL means it passed.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ptc_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
