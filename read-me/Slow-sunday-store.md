# Slow Sunday Games store

The server side of the store on slowsundaygames.com, which sells the four Roman games: Farmus Maximus, Fishus Maximus, Mosaicus Maximus and Legionus Maximus. The download is free and plays like the demo; one purchase through Stripe unlocks the same installed copy in place. The games and the website talk to the endpoints under `api/slowsunday/`; the code lives in `slowsunday/lib/`. All prices are in CAD.

There are no accounts. A purchase belongs to the email the buyer gave Stripe Checkout, and a copy of a game is known by its install secret.

## How a purchase moves

1. The game makes an install secret once (64 lowercase hex characters, kept in `user://store.cfg`). The server only ever stores its SHA-256.
2. The player chooses to unlock. The game asks for a checkout (`checkout`), opens the buy link it gets back in the browser and polls `status` every 3 seconds. The link leads straight on to the Stripe Checkout page (see [How a sale finds its creator](#how-a-sale-finds-its-creator)).
3. The buyer pays on Stripe's page. Stripe sends them to `https://slowsundaygames.com/thanks/?game=<id>`.
4. The purchase is recorded by whichever comes first: `status`, which asks Stripe about this copy's open checkouts, or the webhook. Recording is keyed on the Checkout Session id and the game, so it happens once, links the copy that opened the checkout, and sends one receipt.
5. `status` answers `owned: true` and the game opens up.

On another computer, or after a reinstall, the player chooses Restore purchase: they type their email (`restore-code`), get a 6-digit code by email, and type it (`restore`), which links the new copy to their purchase.

A player who won a giveaway code from a creator chooses Redeem a code and types it (`redeem`), which links the copy to the code's free copy. See [Giveaway codes](#giveaway-codes).

A full refund in Stripe, or a dispute the buyer wins against the payment, marks the purchase refunded, and every copy it unlocked answers `owned: false` at its next start-up. A partial refund changes nothing.

### The Maximus Bundle

All four games in one purchase for CA\$24.99 (the four separately cost CA\$32.96), bought on the website with no game installed.

1. The site's buy button calls `bundle-checkout` and opens the Stripe Checkout page it gives.
2. The buyer pays. Stripe sends them to `https://slowsundaygames.com/thanks/?bundle=<session id>`, and the thanks page polls `bundle-status` with that id.
3. The bundle is recorded by whichever comes first: `bundle-status`, which asks Stripe about the session while it is still open, or the webhook. Recording happens once per session: it gives the buyer's email one paid purchase of each of the four games and sends one receipt, "Your Maximus Bundle", with the four games' downloads.
4. The buyer installs each game and chooses Restore purchase with that email, which unlocks it like any bought copy, on this computer or any other.

The amount paid is split across the four purchases in proportion to the games' prices, with the rounding remainder on the last, so the stats page's revenue adds up to what the buyer paid. Each of the four counts as a sale of its game. A full refund of the bundle's charge, or a lost dispute of it, marks all four refunded; a partial refund changes nothing.

## Games

The game table is `SLOWSUNDAY_GAMES` in `slowsunday/lib/games.php`. The price there is the only price the server charges. The bundle's price, name and games are `SLOWSUNDAY_BUNDLE` in the same file. Stripe sells through Managed Payments, its merchant of record service: it shows each buyer the price in their own currency and adds their sales tax or VAT on top, which Stripe then owes and files. Managed Payments adds 3.5% to Stripe's fee on each sale.

| Id | Name | Price |
|---|---|---|
| `farmus` | Farmus Maximus | CA\$4.99 |
| `fishus` | Fishus Maximus | CA\$9.99 |
| `mosaicus` | Mosaicus Maximus | CA\$4.99 |
| `legionus` | Legionus Maximus | CA\$12.99 |
| `maximus` | The Maximus Bundle, all four games | CA\$24.99 |

The game's page on the site is `https://slowsundaygames.com/mosaicus-maximus/`, which is also where Stripe sends a buyer who cancels.

## Downloads and updates

The copy sold on the site is each game's "website" export, which has the store and an updater built in; Steam's builds have neither. Its files are uploaded by hand into `slowsundaygames/` on the server, in two folders the slowsunday repo's deploy leaves alone:

- `downloads/<id>/<version>/`: `Mosaicus-Maximus-1.0.1-Setup.exe` (the Windows installer, signed), `...-Windows.zip` (what the updater installs from on Windows), `...-Mac.zip` (signed and notarized) and `...-Linux.tar.gz`.
- `updates/<id>.json` and `<id>.json.sig`: the newest version, the address, size and SHA-256 of each file under `files` and of the Windows setup under `installers`, and the game's page, signed with the studio's update key. Every website copy reads this a little after it starts and every four hours, downloads a newer version in the background and offers "Update & restart".

`https://slowsundaygames.com/download/<id>/<windows|mac|linux>` is the address the site's buttons and the store's emails use. The root `.htaccess` sends it to `api/slowsunday/download.php`, which reads `updates/<id>.json` and redirects to that version's file, so it always gives the newest version. For Windows that is the setup when the version file lists one, and the zip otherwise. It answers 404 while there is no version file, or when the file names a download outside `downloads/<id>/`. Once the redirect is sent it records the download for the stats (see [Stats](#stats)), so a slow or missing database never holds the download up.

Pixel Twin (`pixeltwin`, Windows and Mac only) is downloaded the same way but is not one of the games the store sells: it is listed in `SLOWSUNDAY_FREE_DOWNLOADS` in `slowsunday/lib/games.php`, not in `SLOWSUNDAY_GAMES`, so no checkout, price or restore can be made for it.

`tools/release_game.py` in the slowsunday repo makes a release: it runs the game repo's "Website builds" workflow on GitHub (tests, the three exports, and the Mac app signed and notarized), signs the Windows exe with Azure Trusted Signing on this computer, packs it into the setup with Velopack (`vpk`, as Argo Books does), signs the version file with the update key in `%LOCALAPPDATA%\slowsunday-update\` and writes both folders to `Desktop\Slow Sunday Games versions\<Game>\<version>\`, ready to drag into `public_html/slowsundaygames/` with FileZilla: `downloads` first, then `updates`. Each game's `docs/Release-builds.md` has the steps.

## Endpoints

Base address: `https://slowsundaygames.com/api/slowsunday/`. Every call but `scores` reading, `buy` and the creator dashboard is a JSON `POST` to `<name>.php` and answers JSON, HTTP 200 on success. An error answers `{"error": "<CODE>", "message": "<plain English>"}` with a non-200 status.

| Endpoint | Body | Answer |
|---|---|---|
| `price` | `{game}` | `{price: "CA$4.99"}` |
| `checkout` | `{game, install}` | `{url}`, a buy link on the host the call came to: `.../api/slowsunday/buy.php?c=<token>`. |
| `buy` | `GET ?c=<32 hex token>`, opened in the browser | A redirect to the checkout's Stripe Checkout page. A token that is over 1 day old, unknown or already paid goes to the home page. See [How a sale finds its creator](#how-a-sale-finds-its-creator). |
| `status` | `{game, install}` | `{owned}`: whether a paid, unrefunded purchase of that game is linked to that install. It first asks Stripe about this install's open checkouts for the game from the last 24 hours. |
| `started` | `{game, install}` | `{ok: true}`. Only for Pixel Twin, which is free: it notes the copy as a player for the stats. |
| `play` | `{game, channel, player, version, start, seconds, focused, milestones}` | `{ok: true}`, also when the report is not recorded. A desktop copy's play time and milestones from every game, website, itch and Steam alike. See [Play stats](#play-stats). |
| `scores` | `POST` `{game, player, name, board, score, kills, seconds, vows, version, channel}`, or `GET ?game=&board=&player=` | `POST`: `{ok: true, rank, of, best}`. `GET`: `{top, you, of}`. Legionus Maximus leaderboards. See [Leaderboards](#leaderboards). |
| `restore-code` | `{email}` | `{sent: true}`, always. When the email has a paid purchase, it gets a 6-digit code, valid 15 minutes, with 5 tries. Every guess spends a try, the right one included. A new code replaces the last one. |
| `restore` | `{email, code, game, install}` | `{owned: true}`, and the install is linked to that email's purchase of the game. |
| `redeem` | `{game, code, install}` | `{owned: true}`, and the install is linked to the giveaway code's free copy, so `status` answers owned from then on. The code is taken in any case, with or without dashes and spaces. The same install redeeming the same code again also answers owned. An unknown game answers `BAD_REQUEST`. See [Giveaway codes](#giveaway-codes). |
| `gift` | `{pets}`, 1 or 3 | `{url}`, a Stripe Checkout page for a Pixel Twin photo pet gift. See Gifts in `read-me/Pixel-twin.md`. |
| `bundle-checkout` | `{}` or `{from}`, a source tag (letters, digits, `-` and `_`, up to 30; anything else is left out) | `{url}`, a Stripe Checkout page for the Maximus Bundle. The tag is kept in the session's metadata as `from`, and a creator's code from the `ssg_ref` cookie as `affiliate`. |
| `bundle-status` | `{session}`, a Checkout Session id | `{status}`: `waiting` until the bundle is paid, then `paid`, or `refunded`. It asks Stripe first when the webhook has not come yet. 404 `NOT_FOUND` for a session that is not a bundle. |
| `gift-code` | `{session}`, a Checkout Session id | `{status}`: `waiting` until the gift is paid, then `paid` with `code` and `pets`, or `refunded`. It asks Stripe first when the webhook has not come yet. 404 `NOT_FOUND` for a session that is not a gift. |
| `links` | `{email}` | `{sent: true}`, always. When the email has paid purchases, it gets one email listing each game with its downloads and receipt details. Used by the website's "Lost your receipt?" form. |
| `subscribe` | `{email, from}`, where `from` is a source tag (letters, digits, `-` and `_`, up to 30; anything else is stored as empty) | `{sent: true}`, always for a well-formed email, so the form never shows who is on the list. A new or unconfirmed address gets the confirmation email. See [News signup](#news-signup). |
| `free-weekend` | `{email, newsletter}`, where `newsletter` is `true` to sign up for news too | `{result, message}`: `given` when the email gets a free copy of the weekend's game, or `owned` when it already has one, each with a message saying how to unlock it. Outside the window it answers 403 `NOT_STARTED` or `ENDED`. See [Free weekend](#free-weekend). |
| `itch-redeem` | `{download_url_or_key, email}`, where `download_url_or_key` is an itch.io download link (`https://<user>.itch.io/<game>/download/<key>`) or the key alone | `{result, game, message}`: `given` when the key unlocks a game for the email, or `owned` when the email already has it, each with a message saying how to unlock it. See [itch.io bundle keys](#itchio-bundle-keys). |
| `send-link` | `{game, email}` or `{game, email, ref}`, where `ref` is a creator's code, used when the `ssg_ref` cookie names no active creator | `{sent: true}`, and the email gets the game's page link to open on a computer, with the active creator's `ref` on it. Any game the site offers for download, Pixel Twin included. Used by the box that replaces the download buttons on phones and tablets. 503 `NOT_SENT` when the email cannot be sent. |
| `creator-apply` | `{name, email, channel_url, pitch}`: a name of 2 to 120 characters, a channel address starting `https://`, and a message of up to 500 characters that may be empty | `{sent: true}`, also when the email already has an affiliate account, so the form never shows who applied. A bad field answers 400 `BAD_REQUEST`. See [Applying](#applying). |

The exceptions are `unsubscribe.php` and `confirm.php`, which answer HTML pages: a `GET` shows a button and the button's `POST` does the work. See [Free copies and creator outreach](#free-copies-and-creator-outreach) and [News signup](#news-signup). `creator-dashboard.php` is an HTML page too, with its own forms (see [The creator dashboard](#the-creator-dashboard)).

| Code | Status | When |
|---|---|---|
| `BAD_REQUEST` | 400 | The body is not JSON, `install`, `email` or `code` is missing or malformed, a `play` report or a `scores` post breaks one of its rules, or a `scores` read has a bad game, board or player. 405 when the call is not a `POST` (`scores` also takes a `GET`). |
| `NAME_REFUSED` | 400 | `scores` only: the name is not 3 to 16 letters, digits or underscores, or holds a banned word. |
| `UNKNOWN_GAME` | 400 | The game id is not in the table. `redeem` answers `BAD_REQUEST` instead. |
| `RATE_LIMITED` | 429 | Too many calls; `Retry-After` gives the seconds to wait. |
| `STORE_UNAVAILABLE` | 503 | Stripe or the database cannot be reached. `status` also answers this when it cannot ask Stripe about an open checkout and the copy is not yet owned, so a payment waiting at Stripe never reads as "not owned". |
| `WRONG_CODE` | 400 | `restore`: the code is wrong, expired, used, or out of tries. `redeem`: the code is unknown, or it has already unlocked 3 other computers. |
| `OTHER_GAME` | 400 | `redeem` only: the code is for another game, which the message names, such as "That code is for Fishus Maximus." |
| `NOT_OWNED` | 404 | `restore` only: the code was right but the email never bought this game. The code stays usable for a game the email did buy. |
| `NOT_STARTED`, `ENDED` | 403 | `free-weekend` only: the free weekend has not started, or is over. |
| `BAD_KEY` | 400 | `itch-redeem` only: the link or key is malformed, or itch.io does not know it as a key for any of the four games. |
| `WRONG_GAME` | 400 | `itch-redeem` only: the link is for someone else's itch.io game. |
| `ALREADY_REDEEMED` | 409 | `itch-redeem` only: the key has already unlocked a game for another email. |
| `NOT_CONFIGURED`, `ITCH_UNAVAILABLE` | 503 | `itch-redeem` only: `ITCH_API_KEY` is not set, or itch.io cannot be reached or refuses the API key. |
| `NOT_FOUND` | 404 | `gift-code` and `bundle-status` only: the session is not a gift, or not a bundle, of this server. |

### Rate limits

Defined in `config/rate_limits.php`. Each one can be overridden with `RL_<NAME>_MAX` and `RL_<NAME>_WINDOW` (seconds) in `.env`.

| Limit | Default | Applies to |
|---|---|---|
| `RL_SLOWSUNDAY_PRICE_IP_*` | 300 per 15 minutes | `price`, per IP |
| `RL_SLOWSUNDAY_CHECKOUT_IP_*` | 30 per hour | `checkout`, per IP |
| `RL_SLOWSUNDAY_BUNDLE_CHECKOUT_IP_*` | 30 per hour | `bundle-checkout`, per IP |
| `RL_SLOWSUNDAY_BUNDLE_STATUS_IP_*` | 120 per 15 minutes | `bundle-status`, per IP |
| `RL_SLOWSUNDAY_STATUS_INSTALL_*` | 600 per 15 minutes | `status` and `started`, per install. Polling every 3 seconds is 300. |
| `RL_SLOWSUNDAY_STATUS_IP_*` | 1800 per 15 minutes | `status` and `started`, per IP |
| `RL_SLOWSUNDAY_RESTORE_CODE_IP_*` | 10 per hour | `restore-code`, per IP |
| `RL_SLOWSUNDAY_RESTORE_CODE_EMAIL_*` | 5 per hour | `restore-code`, per email |
| `RL_SLOWSUNDAY_RESTORE_IP_*` | 30 per hour | `restore`, per IP |
| `RL_SLOWSUNDAY_RESTORE_EMAIL_*` | 15 per hour | `restore`, per email |
| `RL_SLOWSUNDAY_REDEEM_IP_*` | 20 per hour | `redeem`, per IP |
| `RL_SLOWSUNDAY_REDEEM_INSTALL_*` | 10 per hour | `redeem`, per install |
| `RL_SLOWSUNDAY_CREATOR_APPLY_IP_*` | 5 per hour | `creator-apply`, per IP |
| `RL_SLOWSUNDAY_CREATOR_CODE_IP_*` | 10 per 15 minutes | Sign-in codes for the creator dashboard, per IP |
| `RL_SLOWSUNDAY_CREATOR_CODE_EMAIL_*` | 3 per 15 minutes | Sign-in codes for the creator dashboard, per email |
| `RL_SLOWSUNDAY_CREATOR_SIGNIN_EMAIL_*` | 10 per day | Wrong sign-in codes typed on the creator dashboard, per email. The one that reaches the limit burns the live code, and the email gets no new code and cannot sign in until the day is over. |
| `RL_SLOWSUNDAY_CREATOR_SIGNIN_IP_*` | 30 per day | Sign-in codes typed on the creator dashboard, per IP |
| `RL_SLOWSUNDAY_LINKS_IP_*` | 10 per hour | `links`, per IP |
| `RL_SLOWSUNDAY_LINKS_EMAIL_*` | 3 per hour | `links`, per email |
| `RL_SLOWSUNDAY_SEND_LINK_IP_*` | 10 per hour | `send-link`, per IP |
| `RL_SLOWSUNDAY_SEND_LINK_EMAIL_*` | 3 per hour | `send-link`, per email |
| `RL_PIXELTWIN_GIFT_CHECKOUT_IP_*` | 20 per hour | `gift`, per IP |
| `RL_PIXELTWIN_GIFT_CODE_IP_*` | 120 per 15 minutes | `gift-code`, per IP |
| `RL_SLOWSUNDAY_UNSUBSCRIBE_IP_*` | 30 per hour | `unsubscribe.php`, per IP |
| `RL_SLOWSUNDAY_SUBSCRIBE_IP_*` | 10 per hour | `subscribe`, per IP |
| `RL_SLOWSUNDAY_SUBSCRIBE_EMAIL_*` | 3 per hour | `subscribe`, per email |
| `RL_SLOWSUNDAY_FREE_WEEKEND_IP_*` | 10 per hour | `free-weekend`, per IP |
| `RL_SLOWSUNDAY_FREE_WEEKEND_EMAIL_*` | 3 per hour | `free-weekend`, per email |
| `RL_SLOWSUNDAY_ITCH_REDEEM_IP_*` | 10 per hour | `itch-redeem`, per IP |
| `RL_SLOWSUNDAY_ITCH_REDEEM_EMAIL_*` | 5 per hour | `itch-redeem`, per email |
| `RL_SLOWSUNDAY_CONFIRM_IP_*` | 30 per hour | `confirm.php`, per IP |
| `RL_SLOWSUNDAY_VISIT_IP_*` | 120 per 15 minutes | `visit`, per IP. Past it, visits are not counted. |
| `RL_SLOWSUNDAY_DOWNLOAD_IP_*` | 20 per hour | Downloads counted per IP. Past it, the download still works but is not counted. |
| `RL_SLOWSUNDAY_PLAY_IP_*` | 240 per hour | `play`, per IP. A game reports 12 times an hour, so this leaves room for a household sharing one address. |
| `RL_SLOWSUNDAY_PLAY_PLAYER_*` | 40 per hour | `play`, per player code |
| `RL_SLOWSUNDAY_SCORES_IP_*` | 60 per hour | `scores`, per IP. Posts and reads are counted apart, so reading boards never uses up the posts. |
| `RL_SLOWSUNDAY_SCORES_PLAYER_*` | 30 per hour | `scores` posts, per player code |

## The webhook

`webhooks/slowsunday-stripe.php`, verified with the webhook signing secret. It handles:

- `checkout.session.completed` and `checkout.session.async_payment_succeeded`: record the purchase and send the receipt, once per Checkout Session. A session whose payment is still pending is recorded by the second event.
- The same two events for a Checkout Session whose metadata names the bundle (`metadata.bundle`, `maximus`): record the four purchases and send the bundle's receipt, once per session.
- The same two events for a Checkout Session whose metadata names a Pixel Twin photo pet (`metadata.pixeltwin_order`): mark that order `paid` with three tries instead of recording a store purchase. See `read-me/Pixel-twin.md`.
- The same two events for a Checkout Session whose metadata names a photo pet gift (`metadata.pixeltwin_gift`): give the gift its code and email it to the buyer.
- `charge.refunded`: when the charge is fully refunded, mark its purchase refunded, or all four of a bundle's, which share its payment. A refunded gift, named in `metadata.pixeltwin_gift`, is cancelled instead. A refunded photo pet, whose charge names its order in `metadata.pixeltwin_order`, ends that order's unused tries instead (see `read-me/Pixel-twin.md`).
- `charge.dispute.closed`: when the dispute is `lost`, the charge it took back is handled exactly as a full refund of it, with the same three cases. The dispute does not carry the charge's metadata, so the webhook asks Stripe for the charge first, and answers 500 for a retry when Stripe cannot give it. A dispute the store wins, a warning, and a dispute still open change nothing.

A session whose `metadata.environment` is not this server's environment is ignored, and so is a session or charge whose `livemode` does not match it: live on production, test on sandbox. If recording fails the webhook answers 500, and Stripe's retry is safe.

Recording a paid sale also records the creator's commission, and a full refund or a lost dispute voids it (see [Commissions and payment](#commissions-and-payment)).

A paid session always unlocks the copy that opened it. When the email Stripe gives is not a usable address, the purchase keeps it as given, so support can still find the buyer, and no receipt is sent.

## Checkout Sessions

Mode `payment`, one line item with `price_data` in CAD from the game table and the game's name as the product name and the tax code `txcd_10201000` (a downloaded video game with permanent rights, which Managed Payments requires), `customer_creation` `if_required` (no Stripe customer is made), `managed_payments` enabled (Checkout collects the email, and Managed Payments asks for what it needs to work out tax), `metadata` of `game` and `environment` (also on the payment), `success_url` `https://slowsundaygames.com/thanks/?game=<id>` and `cancel_url` the game's page.

The bundle's session follows the same rules, with one line item named "The Maximus Bundle", described as "All four games: Farmus Maximus, Fishus Maximus, Mosaicus Maximus and Legionus Maximus.", at the bundle's price from `SLOWSUNDAY_BUNDLE`; `metadata` of `bundle` (`maximus`), `environment`, when the call gave one, `from`, and when the buyer's `ssg_ref` cookie holds a code, `affiliate` (also on the payment); `success_url` `https://slowsundaygames.com/thanks/?bundle={CHECKOUT_SESSION_ID}`, which Stripe fills with the session id; and `cancel_url` `https://slowsundaygames.com/#bundle`. It is remembered in `slowsunday_checkouts` with the game `maximus` and no install, so `bundle-status` knows it without asking Stripe.

## Emails

All of them go through `create_smtp_mailer()` (Resend), with HTML and plain text, from `SLOWSUNDAY_MAIL_FROM`, with replies to `hello@slowsundaygames.com`, which Porkbun forwards to the Gmail inbox.

- **Receipt**, "Your copy of Mosaicus Maximus": the game, the amount and currency the buyer actually paid, the date, the payment reference (the Stripe payment id), how to restore on another computer, and the Windows, Mac and Linux downloads. Stripe also sends its own receipt as the seller.
- **Bundle receipt**, "Your Maximus Bundle": the amount and currency the buyer actually paid, the date and the payment reference, how to unlock the games (install each one, choose Restore purchase and enter this email), and each game's Windows, Mac and Linux downloads. One is sent per bundle, claimed on all four of its purchases.
- **Restore code**, "Your restore code: 123456".
- **Links**, "Your Slow Sunday Games receipt": every game the email owns with its downloads and receipt details. A game from the bundle shows its share, such as "9.86 CAD, its share of The Maximus Bundle".
- **News confirmation**, "Confirm your email for Slow Sunday Games news": a Confirm my email button, what the list is for, and an unsubscribe link, with the same `List-Unsubscribe` headers as the outreach emails. See [News signup](#news-signup).
- **Free weekend**, "Legionus Maximus is yours to keep": how to unlock it (download, open settings, choose Restore purchase and enter this email) and the Windows, Mac and Linux downloads. Sent only when `free-weekend` gives a new copy. See [Free weekend](#free-weekend).
- **itch.io key**, "Fishus Maximus is unlocked": the same unlock steps and downloads. Sent only when `itch-redeem` gives a new copy. See [itch.io bundle keys](#itchio-bundle-keys).
- **Download link**, "Farmus Maximus for your computer": a button to the game's page with `?from=emailed`, so the visit and its download show under `emailed` in Sources. A creator's code from the phone is added as `&ref=<code>`, since the computer has no cookie from the phone. On a phone or tablet, `assets/site.js` in the slowsunday repo swaps each game's download buttons for an email box that calls `send-link`, since the games run only on computers. The email address is used only to send this and is not stored.
- **Creator program**: the application notice to `hello@slowsundaygames.com`, "You're in: your Slow Sunday Games link" on approval, "Thanks for applying to Slow Sunday Games" when turned down, "Your Slow Sunday Games sign-in code" for the dashboard, and "Your Slow Sunday Games payout email was changed" when the PayPal email on the dashboard changes. See [Affiliates](#affiliates).

A receipt is marked sent only once it has gone, and a lock on the purchase stops two calls from sending it at the same time. A receipt that fails to send goes out when Stripe retries the webhook: the webhook answers 500 while the receipt is unsent, including while `status` or `bundle-status` is still sending it, and Stripe retries a live webhook for up to three days. `status` and `bundle-status` do not resend it, since they only ask about checkouts that are still open.

## Stats

The admin page at `https://slowsundaygames.com/admin/slowsunday-stats/` shows visitors, downloads, players and sales for a period (today, 7, 30 or 90 days, or all time): a row per game, visitors and downloads per day, and visitors and downloads by source, device and country, downloads by system, and the busiest pages. The stats set no cookie; the only one the site sets for a visitor is a creator's `ssg_ref`, which the server sets in its answer to the visit beacon (see [Affiliates](#affiliates)). The creator dashboard sets a sign-in cookie, `ssgcreator`.

- **Visits**: `assets/site.js` in the slowsunday repo posts each page view to `api/slowsunday/visit.php` with `fetch`: the page's path, `document.referrer`, the link's `?from=` tag (or `ref-<code>` for a creator's link), the creator code and the browser's time zone. It then takes `?from=` and `?ref=` off the address. `visit.php` answers 204 at once, with the creator cookie when the link is an active creator's, and records afterwards. The 404 page reports itself as `/404`, so mistyped addresses do not fill the page list.
- **Visitors**: each visit carries a code made from the IP and browser with a salt kept in `slowsunday_visitor_salts`. The salt is made by the first visit of the day and the older ones are deleted with it, so a visitor counts once a day and no code can be traced back to an address afterwards. A visitor's first page of the day is their landing, and only the landing carries the source and country.
- **Sources**: the `?from=` tag when the link has one (letters, digits, `-` and `_`, up to 30), or `ref-<code>` for a creator's `?ref=` link without one, otherwise the site that sent the visit (youtube, tiktok, instagram, google and others by name, any other site by its address), otherwise `direct`. A link in a bio or description such as `https://slowsundaygames.com/?from=tiktok` shows as `tiktok` even when the app sends no referrer.
- **Country**: from the browser's time zone, through PHP's time zone database, so no address is looked up anywhere. A browser in UTC counts as Unknown.
- **Downloads**: recorded by `download.php` with the source, device and country of the same visitor's landing that day. A download from someone who viewed no page that day is not counted, since bots fetch every game's Windows, Mac and Linux links within seconds without loading a page. The exception is a download whose referrer is itch.io: the itch pages link straight to the download, so those count with the source `itch`, the browser's device and no country, and they show under Sources with downloads but no visitors. The page counts a visitor's downloads of one game once a day.
- **Players**: `status`, which every copy from the site calls when it starts, notes the copy's install hash with when it first and last started, so the page shows new players and how many played in the period. Pixel Twin is free and has nothing to check at the store, so its website copy calls `started` instead, at the start and every six hours while it runs, which notes the copy the same way.
- **Sales**: from `slowsunday_purchases` (each game of a bundle counts as a sale of that game, with its share of the bundle's price) and, for Pixel Twin, from paid website orders in `pixeltwin_orders` and paid gifts in `pixeltwin_gifts`. A gift counts once however many pets it gives, and the Pixel Twin row notes how many of its sales were gifts. Revenue leaves out refunded purchases. Free copies (see [Free copies and creator outreach](#free-copies-and-creator-outreach)), giveaway codes included, are not counted as sales or as refunds. A game's name notes how many free weekend copies it gave in the period, such as "12 free weekend claims".

Bots (`is_likely_bot()` in `bot_filters.php`), datacenter addresses and `EXCLUDED_TRACKING_IPS` are never counted, so add your own IP there to keep your visits and test starts out.

The same admin answers on both sites, with a separate login on each. On slowsundaygames.com the menu holds only Stats, Players, Leaderboards, Outreach, Affiliates, News list and Pixel Twin, with the Slow Sunday logo; on argorobots.com it holds only the Argo Books pages. A page opened on the other site's address is sent to its own site (`admin/admin_site.php`). Dev and local copies show every page.

## Play stats

Every desktop copy of the five games, from the website, itch, Steam or the Steam demo, reports how long it ran and how far the player got to `api/slowsunday/play.php`. Phones never report, nor does a copy whose "Share anonymous play stats" setting is off. The owner reads the results at `https://slowsundaygames.com/admin/slowsunday-players/`.

A report is a JSON `POST` with these fields, and the server refuses with 400 `BAD_REQUEST` any report that breaks one of the rules:

| Field | Type | Rule |
|---|---|---|
| `game` | string | `farmus`, `fishus`, `mosaicus`, `legionus` or `pixeltwin` |
| `channel` | string | `website`, `itch`, `steam` or `steam_demo` |
| `player` | string | 64 lowercase hex: the SHA-256 of `play\|` and a random key the copy makes once and keeps for this alone, never the store's install id |
| `version` | string | the game's version, at most 20 characters of `[0-9A-Za-z.+-]` |
| `start` | bool | true until the first report of this run is accepted |
| `seconds` | int | seconds the game ran since its last accepted report, 0 to 3600 |
| `focused` | int | of those, seconds the window had focus, 0 to `seconds` |
| `milestones` | array | at most 50 strings, each `^[a-z0-9][a-z0-9:_-]{0,59}$`, reached and not yet accepted |

A game reports when it starts, every 5 minutes while it runs and once more when it closes. Anything but 200 makes it keep the time and milestones and send them with its next report, so a report the database cannot save answers 503 `STORE_UNAVAILABLE`. A report from `EXCLUDED_TRACKING_IPS` or a datacenter address answers 200 and is not recorded.

- **Days**: each report adds its seconds and focused seconds, and one session when `start` is true, to the player's row for today in `slowsunday_play_days`, and sets the row's channel and version to the report's. A row holds at most 86,400 seconds. No address is stored.
- **Milestones**: each is kept once per player in `slowsunday_play_milestones`, with when it first came, and a repeat is ignored. `ach:<id>` is an achievement, `stage:NN-<slug>` one of 5 to 12 progress points every player passes in order, `trial_end` the end of what a website or itch copy lets you play before buying, `demo_end` the end of the Steam demo, and `bought` a website or itch copy bought or restored (a photo pet in Pixel Twin).

The page filters by period (7, 30 or 90 days, or all time), game and channel, and updates in place. It shows:

- **Players**: the copies that played in the period. **New players**: those whose first day is in the period, counting only the chosen game and channel.
- **Median play time** per player in the period, with the average and the share of it in focus. **Days played**: the average number of days each player played in the period.
- **Came back another day**: the share of new players who played on a later day. **Came back after a week**: of the new players who started at least 7 days before today, the share who played 7 or more days after their first day. No new player in the 7 day period is that old, so it shows a dash.
- **Players per day**, as a line chart.
- With all games, a row per game: players, new players, median time, came back another day, and the share of the period's players who have reached the end of the free part (`trial_end` or `demo_end`) and who have bought.
- With one game, its milestones, each with how many of the period's players have ever reached it and what share that is, most reached first, named for reading: "Achievement: First harvest", "Stage 3: First vineyard", "Reached the end of the free part", "Bought".
- **Download all** saves everything on the page as JSON.

## Leaderboards

Legionus Maximus posts each finished run's score to `api/slowsunday/scores.php` and reads the boards back from it, so the game's leaderboards are the same for every copy, from the website, itch and Steam alike. The owner hides a name at `https://slowsundaygames.com/admin/slowsunday-boards/`.

A board is `<province>:<endless|decimatio>:<easy|medium|hard>`, such as `latium:endless:easy`, or `daily:<YYYY-MM-DD>`, the one board everyone plays that day. A player is the same kind of one-way code as in play stats, made from a random key the copy keeps for leaderboards alone. Each player has one row per board, holding their best score.

A post is a JSON `POST`, and the server refuses with 400 `BAD_REQUEST` any post that breaks one of the rules:

| Field | Type | Rule |
|---|---|---|
| `game` | string | `legionus` |
| `player` | string | 64 lowercase hex |
| `name` | string | `^[A-Za-z0-9_]{3,16}$` and holding none of the banned words, or the post answers 400 `NAME_REFUSED`. Digits that look like letters count as those letters and underscores are ignored when checking, so `Sh1t` and `F_u_c_k` are refused. The words are `SLOWSUNDAY_SCORES_BANNED_WORDS` in `slowsunday/lib/scores.php`. |
| `board` | string | a board as above, with a real date for a daily board |
| `score`, `kills`, `seconds` | int | whole numbers from 0, with `seconds` at most 21600, `kills` at most 40 for each second, and `score` at most 4 for each kill |
| `vows` | array | at most 20 ids of 1 to 32 characters of `[a-z0-9_-]`, at most 255 characters joined |
| `version` | string | at most 20 characters of `[0-9A-Za-z.+-]` |
| `channel` | string | `website`, `itch`, `steam` or `steam_demo` |

A post answers `{ok: true, rank, of, best}`: the player's place on the board, how many players it holds, and their best score there. A post with a lower or equal score changes nothing but the name, which is always the latest one the player sent, so renaming works. A higher score replaces the row's score, kills, seconds, vows, channel and version together.

A read is a `GET` of `scores.php?game=legionus&board=<board>&player=<code>`, where `player` is optional, and answers `{top, you, of}`. `top` is the best 10 rows, each `{rank, name, score, kills, seconds}`, best first, with equal scores sharing a place and the row that last changed earlier first. `you` is `{rank, score}` for the player, or `null` when they have no visible row. `of` is how many visible rows the board holds. A place is 1 more than the number of visible rows with a higher score.

Hiding a row from the admin page takes it out of `top`, `you`, `of` and every place at once, and it stays hidden when that player posts again. The page picks a board from a list and shows its best 50, hidden rows included and marked, each with Hide or Unhide. Posts from `EXCLUDED_TRACKING_IPS` are recorded like any other, so testing the game fills the sandbox boards.

## Free copies and creator outreach

A free copy is a row in `slowsunday_purchases` with `status` `paid`, `kind` `free`, `amount_minor` 0 and a `note` saying where it came from (`hand: <note>`, `creator: #<id>`, `giveaway code: #<creator id>`, `free weekend: <start date>` or `itch bundle: <first 8 characters of the key>`). It has a made-up `free-...` session id and `receipt_sent_at` already set, so it never gets a receipt. Everything that asks whether an email owns a game treats it like a bought copy: the person installs the game, chooses Restore purchase and types their email, and the 6-digit code email unlocks it. `slowsunday_give_free_copy()` in `slowsunday/lib/free_copies.php` makes one, and does nothing when the email already has a purchase of that game. Every new free copy comes from sending a creator their first email, from a giveaway code, from the [Free weekend](#free-weekend) or from an [itch.io bundle key](#itchio-bundle-keys). A giveaway code's copy has no email, so only its code unlocks it (see [Giveaway codes](#giveaway-codes)). Older copies given by hand carry a `hand:` note, and older ones given to giveaway winners by email carry `giveaway: #<creator id>`; both still unlock. In the "Lost your receipt?" email a free copy shows as "Free copy" instead of an amount.

The admin page at `https://slowsundaygames.com/admin/slowsunday-outreach/` is one page with two parts. Its notices float at the bottom right of the window, and after each change its lists are fetched again in place, so the page keeps its scroll position and any open creator stays open.

- **Creators**: the list of YouTube creators to write to. Most come from the channels found below; "Add a creator by hand" under the list adds one at a time or takes a pasted CSV with a header row (`name`, `email`, `channel_url`, `game`, `note`, and optionally `audience`: `games`, `history`, `study`, `productivity` or `classroom`). The form has an Audience choice too. Study and productivity creators take Farmus or Fishus, and classroom creators take Mosaicus or Legionus; any other pairing is refused. Each creator has a status: new, drafted, sent, replied, not interested, bounced or unsubscribed, and shows the visits and downloads their link brought (the game page link in their email carries `?from=creator-<id>`). Sending a follow-up marks the creator followed up. The list has two tabs: New, for creators who have not been sent their first email, and Sent. At the top of New, Draft all drafts every new or drafted creator again, replacing their drafts, and Send all sends the drafted emails, 15 seconds apart so they do not leave in a burst, with the page kept open. At most 20 first emails go out a day (`SLOWSUNDAY_OUTREACH_DAILY_LIMIT` in `.env` changes it), counted from midnight server time, so a new domain is not marked as spam: "Sent today" beside the buttons counts them, Send all sends only up to the limit, and the server refuses any send past it, Send all's or a creator's own. Both buttons ask first, works through the creators one at a time with the same checks as their own buttons, and ends with a notice naming any it could not do. Clicking a creator's row, or pressing Enter or Space on it, opens or closes its panel. Draft fills in one of the first emails written in `slowsunday/lib/creator_emails.php`, picked at random, and pressing it again always gives a different one; the draft can be edited and saved. Gaming channels get one of five emails that describe the game from `SLOWSUNDAY_CREATOR_PITCHES`. Each email offers the free copy, says the creator may monetise videos of the game, says they also get 5 codes to give away to their viewers in a separate email, and links the game's section of the press kit (`/press/#<game-page>`). A Legionus Maximus gaming channel that streams on Twitch, the only chat the game reads, gets one of four emails of its own instead (`SLOWSUNDAY_CREATOR_LEGIONUS_STREAMER_TEMPLATES`). Draft counts a creator as a Twitch streamer only when their note or their YouTube channel's description links a Twitch channel (`twitch.tv/<name>`); when YouTube cannot be asked, they get the usual gaming email. These emails lead with the chat feature: viewers type !join in Twitch chat and fight as named soldiers, chat votes on the gods' choice and on every fifth level-up, and !elite brings an elite in early. Each says the music is CC0 and so free to stream and monetise, and keeps the same free copy, monetising, 5 codes and press kit lines. A creator marked as a history channel (see "Finding creators" below) gets one of three that lead with the real history the game shows and a video idea, from `SLOWSUNDAY_CREATOR_HISTORY`. Those notes come from the games' own store pages. A study streamer (a study with me or work with me channel) gets one of three that offer the free copy and ask them to keep the game running in the strip along the bottom of their screen during streams, since it plays itself. A productivity writer gets one of three that pitch the game as a calm companion that plays in a strip while you work, offering the free copy to try and to mention to their readers. A classroom creator (a Latin, classics or history teacher, or a teachers' association) gets one of three that lead with the same real history and offer a free classroom code for up to 30 computers, asking them to share it with their students or members. Every audience except the classroom gets the promise of 5 codes. Each non-gaming creator carries a label with its audience in both lists. The emails never explain how to unlock the game, since the real steps are added under them when sent. They have no sign-off: creator emails end with "Evan" above the studio's name in the footer, and a closing "Evan" in an edited draft is removed. Nothing is sent without the owner clicking Send. Send gives the creator a free copy of their game, makes them an active affiliate and emails them the draft, with their own link (not for a classroom creator), the steps to unlock the copy and an unsubscribe link. If the send fails, the free copy is removed and the creator can be sent again. If the email goes out but recording it fails, the copy is kept and the creator still shows as sent.
- **Giveaway codes**: once a creator has been sent the first email, their panel has Make codes, which tops them up to 5 giveaway codes for their game, and lists each code with its state: "Not used yet", or "Used on 2 of 3 computers, first on Dec 18, 2026". Copy all copies the codes, one per line, for the owner to paste into his own email to the creator, who hands them to the winners. Copies given to winners by email before codes still unlock, count toward the 5 and are noted in the panel. A classroom creator's panel has Make classroom code instead, which makes their one code for up to 30 computers. See [Giveaway codes](#giveaway-codes).
- **Find more creators**: a button for each game, showing how many found channels are waiting for it, and a Find button that searches YouTube for channels that might want that game. See "Finding creators" below.

The outreach emails come from Evan <hello@slowsundaygames.com>, with that address as the reply address, through the same Resend relay as the other store emails.

**Follow-ups.** A creator who was sent the first email and has not been marked anything else has a Follow-up box in their panel, holding a fixed text until one is written for them (see [Writing follow-ups](#writing-follow-ups)). Send follow-up sends what the box holds as a reply in the first email's thread, with an unsubscribe link. Each creator gets one. On the Sent tab, Follow up all sends the boxes of those first emailed at least 7 days ago (`SLOWSUNDAY_FOLLOWUP_DAYS` in `slowsunday/lib/creators.php`), 15 seconds apart, with the page kept open. Follow-ups do not count toward the daily limit.

The owner sends giveaway codes from his own email app. A creator can be marked Replied or Not interested by hand.

Each sent creator's panel also has an Affiliate link section with their game link and a Copy button. Opening the page enrols any sent creator who has no affiliate account. An account already on that email is left as it is, and when it is not active the panel states its status instead of a link.

Delete creator, at the bottom of a creator's panel, asks first with the creator's name, then removes the creator and their `slowsunday_creator_log` rows. Their free copy, any copies given to their winners by email, their affiliate account and their giveaway codes stay, and the codes keep working, since viewers may already hold them. So does their `email_suppressions` entry. A creator added from a found channel leaves that channel marked added, so a later Find does not bring it back. The unsubscribe link in an email already sent to a deleted creator shows "This link is not recognised."

`https://slowsundaygames.com/api/slowsunday/unsubscribe.php?t=<token>` is the link in every outreach email, and in every news email (see [News signup](#news-signup)). It answers an HTML page, not JSON, always with status 200. The token is the creator's 64-character `unsubscribe_token`. A `GET` only shows an Unsubscribe button, since mail scanners open every link in an email. The button sends a `POST` with the token, which marks the creator `unsubscribed` and adds the address to `email_suppressions` with context `slowsunday_outreach`. The creator's first email also carries `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers, so a mail client's own unsubscribe button sends the same `POST`, with the token in the query string. An unknown or malformed token shows "This link is not recognised." on both. A permanent bounce or spam complaint, which `webhooks/resend.php` hands to `slowsunday_creator_bounced()`, marks the creator `bounced` and suppresses the address the same way. A suppressed or bounced address is never sent outreach again, but the free copy it was given is kept. Restore codes and receipts still go to it.

### Giveaway codes

A giveaway code is 12 characters from `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` (no 0, O, 1 or I), shown as `XXXX-XXXX-XXXX`. `slowsunday_make_giveaway_codes()` in `slowsunday/lib/creators.php` makes them, and `slowsunday/lib/giveaway_codes.php` holds the rest.

- Each code is a row in `slowsunday_giveaway_codes`, with the code in capitals and without dashes, its game, its creator and its free copy. The free copy is a row in `slowsunday_purchases` with `kind` `free`, `amount_minor` 0, an empty email and the note `giveaway code: #<creator id>`. With no email, Restore purchase never finds it, so the code is the only way to unlock it.
- In the game the player chooses Redeem a code and types it. `redeem` finds the code by its unique key, locks it, and links the install to its free copy in `slowsunday_unlocks`, as a restored purchase is linked, so `status` answers owned from then on with no special case.
- A code unlocks at most the installs in its `max_installs`: 3 for a viewer giveaway code, so a code posted online cannot unlock everyone, and 30 for a classroom code. The same install typing it again answers owned without using another. One install past the limit, or an unknown code, answers `WRONG_CODE`, and a code for another game answers `OTHER_GAME` naming that game.
- Codes are free copies, so the stats page never counts them as sales.
- Deleting a creator leaves their codes and the copies behind them, so the codes keep working.

### Finding creators

Under Find more creators the owner picks a game and presses its Find button. `slowsunday_find_creators()` in `slowsunday/lib/creator_finder.php` runs six YouTube searches for that game, each for videos from the last 30 days, in English and by relevance: four for gaming channels, for example "cozy farming game" and "new cozy games" for Farmus Maximus, and two for Roman history and classics channels, since the games are Roman:

The four gaming searches for Legionus Maximus look for survivors-like streamers: "megabonk", "bullet heaven game", "vampire survivors like" and "survivors like roguelite".

| Game | History searches |
|---|---|
| Farmus Maximus | "ancient Roman farming", "Roman daily life" |
| Fishus Maximus | "ancient Roman food", "Roman fishing history" |
| Mosaicus Maximus | "Roman mosaics", "Pompeii art" |
| Legionus Maximus | "Roman legion history", "Roman army" |

The first video found for a channel is the one shown, and the search that found it marks the channel `games` or `history` (the `audience` column). The gaming searches run first, so a channel both kinds turn up counts as a gaming channel. A history channel shows a small History label in both lists and keeps it when it is added as a creator, which decides how its first email is drafted. It then reads each new channel and keeps only those with 1,000 to 50,000 subscribers. A channel that hides its subscriber count is skipped. A channel already on the Creators list, matched by its channel link or its handle, is skipped, and so is one already found before for any game or hidden.

Three more checks leave out channels that would never play the game:

- **Studios.** A channel whose name has "studio", "interactive", "entertainment", "publishing" or "game dev", or whose description says it makes games ("indie studio", "we make cozy games", "we are a small developer", "our new game", "wishlist", "devlog"), is skipped. Creators often write "developers and publishers can email me", so those words alone do not count.
- **Trailers and Shorts.** A matching video whose title has "trailer", "teaser", "devlog", "wishlist" or "announcement", or that runs under 4 minutes, is skipped.
- **Quiet channels.** A channel that has not posted at least 3 videos in the last 60 days is skipped, read from its 5 newest uploads.

Each Find first checks the game's waiting channels the same way. A studio among them is hidden for good. One whose video is a trailer or a Short, or that has gone quiet, is removed, so a later Find can bring it back once it posts a real video. The page says how many new channels were found, how many were skipped and how many waiting ones were cleared.

Each channel is listed with its subscribers, the matching video and an email. The email is the first address found in the channel's description and then in the matching video's description, ignoring `noreply` and `example.com` addresses. YouTube hides the email a channel shows on its About page, so when none is found the row has an empty box and the owner opens the channel, copies the email by hand and pastes it in.

- **Add** puts the channel on the Creators list for that game, with its `games` or `history` mark and the note "Found by search: " and the video's title. Without an email it refuses with "Open the channel, copy its email and paste it in first." From there it is written to like any other creator.
- **Hide** removes the channel from the list for good, and a later Find does not bring it back.

For Farmus and Fishus a second button, Find study streams, runs four searches instead ("study with me", "work with me live", "study with me lofi" and "pomodoro study with me") and marks what it finds `study`, with the same checks. Those channels are pitched the strip at the bottom of the screen.

The search needs `YOUTUBE_API_KEY` in `.env`, the same free key the marketing agent uses (see step 6 of `read-me/Marketing-agent.md`). Without it the page says to add the key. One Find costs about 700 of the key's 10,000 daily units (six searches at 100 units, a few cheap reads, and one read of recent uploads per channel), shared with the marketing agent. When the units run out the page says to try again tomorrow. See `read-me/Api-costs.md`.

## Affiliates

A creator has their own link and earns 50% of the CAD list price of every website sale it brings. An affiliate is a row in `slowsunday_affiliates`, `pending`, `active` or `declined`, and only an active one earns. Creators join by applying on the website, or are enrolled by the outreach page when they are sent the first email. The code is in `slowsunday/lib/affiliates.php`.

### Links and the cookie

A link is any page of the site with `?ref=<code>`, such as `https://slowsundaygames.com/mosaicus-maximus/?ref=adaplays`. A code is 2 to 24 lowercase letters and digits, made from the creator's name.

The page side is in the slowsunday repo: the program page and application form at `/creators/`, and `assets/site.js`, which records the visit with `from=ref-<code>`. `visit.php` answers that visit with the `ssg_ref` cookie (`path=/`, 30 days, `SameSite=Lax`, `Secure` except over plain http, `HttpOnly`) when the code belongs to an active affiliate. A visit from the emailed download link, tagged `emailed`, gets the cookie from the `ref` it carries. A newer active creator's link replaces the cookie, and an unknown code leaves it alone. The amounts on `/creators/` are typed by hand, so they are changed there when a price or the percent changes.

### How a sale finds its creator

- **A purchase from inside a game.** The game has no browser cookies, so `checkout` answers a buy link, `<scheme>://<API host>/api/slowsunday/buy.php?c=<token>`, on the host the game's request came to. `buy.php` reads the `ssg_ref` cookie, notes the creator on the checkout in `slowsunday_checkouts` and redirects to Stripe. The first creator to claim a checkout keeps the sale. The link works while the checkout is open and less than a day old; otherwise it goes to the home page.
- **The Maximus Bundle.** `bundle-checkout` reads the cookie and keeps the code in the Stripe session's `metadata.affiliate`. The creator must be active when the payment is recorded.

Only sales paid through the website's Stripe checkout count. Steam, app store and Google Play sales, Pixel Twin photo pets and gifts, and free copies earn nothing.

### Commissions and payment

| Product | Commission |
|---|---|
| Farmus Maximus | CA\$2.50 |
| Fishus Maximus | CA\$5.00 |
| Mosaicus Maximus | CA\$2.50 |
| Legionus Maximus | CA\$6.50 |
| The Maximus Bundle | CA\$12.50 |

- The amount is a share of the list price, whatever currency and tax the buyer paid. `SLOWSUNDAY_AFFILIATE_PERCENT` in `.env` changes the share for later sales. The outreach email and the `/creators/` page say "half" whatever it is set to.
- One commission is recorded per Checkout Session, in `slowsunday_commissions`. A purchase with the affiliate's own email or PayPal email earns nothing.
- A commission is pending for 30 days, then payable. A full refund or a lost dispute before payment voids it; one already paid stays paid.
- The owner pays by hand through PayPal once CA\$20 or more is payable, then records it on the Affiliates admin page.

A failure to record a commission is logged with the prefix `slowsunday affiliate:` and does not stop the sale.

### Applying

The form on `/creators/` posts to `creator-apply`. A new email becomes a `pending` affiliate and the owner gets an email with what they wrote. An email already on file changes nothing and sends nothing. Approving or turning down on the admin page emails the applicant.

### The creator dashboard

`https://slowsundaygames.com/creators/dashboard/` (`api/slowsunday/creator-dashboard.php`). An active affiliate types their email and then the 6-digit code emailed to it. The code lasts 15 minutes with 5 tries, and is kept in `slowsunday_restore_codes` with the scope `creator`. Ten wrong codes for one email in a day burn its live code, and that email gets no new code and cannot sign in until the day is over, so a code cannot be guessed slowly over months. One IP can type 30 codes a day. The sign-in is a session cookie named `ssgcreator`, limited to `/creators/`, and every form carries a CSRF token.

The page shows:

- The creator's links: the home page and each game's page.
- Clicks, downloads, sales and earnings for 7 days, 30 days and all time. A click is a visitor whose first page of the day came through the link.
- Pending, payable and paid totals, and the last 50 sales with date, product, amount and state. Nothing about the buyer is shown.
- A box for the PayPal email payouts go to. Saving a different address emails the creator at their sign-in address, "Your Slow Sunday Games payout email was changed", with the old and the new address and a request to reply if they did not change it.

### The Affiliates admin page

`https://slowsundaygames.com/admin/slowsunday-affiliates/`, Affiliates in the menu.

- **Applications waiting**: name, channel, what they wrote and the date, with Approve and Turn down.
- **Affiliates**: code, name, status, clicks, sales, pending, payable, paid and PayPal email. Mark paid appears when CA\$20 or more is payable. Send the money first, then press it and add a note such as the PayPal reference. It records one row in `slowsunday_payouts` and marks those commissions paid. When the payable amount has changed since the page was loaded, nothing is recorded.

Every button asks first.

### Writing follow-ups

On the outreach page, **Write follow-up** in a creator's panel has Gemini write their follow-up from their YouTube channel and saves it as the draft in the box. **Write all follow-ups**, on the Sent tab, does the same one at a time for every creator due a follow-up, replacing their drafts. Nothing is sent until the owner clicks Send. The code and its rules are in `slowsunday/lib/followup_writer.php`.

It needs `YOUTUBE_API_KEY` and `GEMINI_API_KEY`. The model is `gemini-3.6-flash` unless `SLOWSUNDAY_FOLLOWUP_MODEL` says otherwise.

A follow-up is written only for a creator whose first email went out, who has not answered or been followed up, whose affiliate account is active and who is not a classroom creator. Their channel comes from the Find that found them, or from a `youtube.com/@handle` or `youtube.com/channel/` address in their channel link. Gemini is given the channel's name, subscribers, description (email addresses removed) and newest 10 video titles, the title of the video the Find matched, and a description of the game.

The prompt asks for under 120 words that open on a real video, say why the game suits their viewers, and mention the free copy, their link and the 5 giveaway codes. A draft is refused when it has:

- more than 160 words
- no link with their code
- an em or en dash, markdown, an exclamation mark or a list
- a phrase in `SLOWSUNDAY_FOLLOWUP_BANNED`, such as "I hope this finds you well" or "amazing content"

A refused draft is asked for once more, and if that one breaks a rule too, nothing is saved. Up to 5 of the newest sent follow-ups that Gemini wrote go into the prompt as examples of the voice.

### Affiliates HeidiSQL block

Run this before the code deploys, or game checkouts fail. Until it runs, the webhook also answers 500 for a paid game and for a refund, and the Affiliates page shows its missing-table state. The database is shared by production and dev, so run it once. The three `CREATE TABLE` statements are safe to run again. The `ALTER TABLE` line is not: it fails with "Duplicate column" once it has run.

```sql
USE argorobots_argo_books;

CREATE TABLE IF NOT EXISTS slowsunday_affiliates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    code VARCHAR(24) NOT NULL COMMENT 'The ?ref= value in the creator''s link.',
    name VARCHAR(120) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    channel_url VARCHAR(255) DEFAULT NULL,
    pitch TEXT DEFAULT NULL COMMENT 'What the creator wrote when applying.',
    creator_id INT DEFAULT NULL COMMENT 'The slowsunday_creators row, when the creator came from outreach.',
    status ENUM('pending','active','declined') NOT NULL DEFAULT 'pending' COMMENT 'Only an active affiliate''s link earns.',
    paypal_email VARCHAR(255) DEFAULT NULL COMMENT 'Where payouts are sent.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    approved_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_ssa_env_code (environment, code),
    UNIQUE KEY uq_ssa_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_commissions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    affiliate_id INT NOT NULL,
    session_id VARCHAR(255) NOT NULL COMMENT 'Stripe Checkout Session id.',
    product VARCHAR(20) NOT NULL COMMENT 'A game id, or maximus for the bundle.',
    amount_cents INT NOT NULL COMMENT 'CAD cents.',
    status ENUM('earned','void','paid') NOT NULL DEFAULT 'earned',
    payout_id INT DEFAULT NULL COMMENT 'The slowsunday_payouts row that paid it.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sscm_env_session (environment, session_id),
    INDEX idx_sscm_env_affiliate (environment, affiliate_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_payouts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    affiliate_id INT NOT NULL,
    amount_cents INT NOT NULL COMMENT 'CAD cents.',
    paid_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    note VARCHAR(255) DEFAULT NULL,
    INDEX idx_sspo_env_affiliate (environment, affiliate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE slowsunday_checkouts ADD buy_token CHAR(32) NULL COMMENT 'Names the checkout in a buy link that is opened on the website before Stripe.' AFTER status, ADD stripe_url TEXT NULL COMMENT 'Stripe Checkout page the buy link leads on to.' AFTER buy_token, ADD affiliate_id INT NULL COMMENT 'The slowsunday_affiliates row whose link brought the buyer.' AFTER stripe_url, ADD UNIQUE KEY uq_ssc_buy_token (buy_token);
```

## Free weekend

For one weekend a game is free to keep: anyone who enters their email on the site gets a free copy. `SLOWSUNDAY_FREE_WEEKEND` in `slowsunday/lib/free_weekend.php` holds the game and the window, Friday 2026-12-25 00:00 until Monday 2026-12-28 00:00 Toronto time, for Legionus Maximus. Change the game and dates there for the next one, and the matching dates in the slowsunday repo (see below).

1. The site's claim box posts the email and the newsletter checkbox to `free-weekend`.
2. In the window, `slowsunday_give_free_copy()` gives the game with the note `free weekend: <start date>`, and the email gets the "yours to keep" email. The copy unlocks like any free copy: download, open settings, choose Restore purchase and enter the email.
3. An email that already has the game, bought or free, answers `owned` with the same unlock steps, and nothing is added or sent.
4. With the checkbox ticked, the address goes through `slowsunday_subscribe()` with the source `free-weekend`, the same double opt-in as the signup form, so it gets the news confirmation email and is on the list only once it confirms.
5. Before or after the window it answers 403 and gives nothing.

On the site, `FREE_WEEKEND` in `tools/make_pages.py` of the slowsunday repo holds the same game and dates. The game's page and the home page show a block from now until the window ends, read from the visitor's clock, so nothing needs rebuilding when it starts or ends: before the start, the dates and a countdown; during, the claim box; after, nothing. The server still refuses outside its own window whatever the page shows.

## itch.io bundle keys

The itch.io pages only link to the website's downloads, so a game that comes in an itch.io bundle has nothing to unlock on itch. The buyer gets an itch download key instead, shown in their itch library as a link ending in `/download/<key>`. The site's page at `/bundle/` takes that link and an email, and `itch-redeem` turns the key into a free copy on the email. The code is in `slowsunday/lib/itch_bundle.php`.

1. The link must be on `slow-sunday-games.itch.io` and name one of the four games' pages, or be the key alone. A link to anyone else's game answers `WRONG_GAME`.
2. A key already in `slowsunday_itch_keys` answers `ALREADY_REDEEMED`, or `owned` when it is the same email.
3. The key is checked with itch.io's server-side API, `GET https://api.itch.io/games/<itch game id>/download_keys?download_key=<key>` with `Authorization: Bearer <ITCH_API_KEY>`. The game the link names is asked first, then the others, since itch.io answers "invalid download key" for a key of another game. `SLOWSUNDAY_ITCH_GAMES` holds each game's itch page and itch game id (Farmus 5639377, Fishus 5639386, Mosaicus 5639422, Legionus 5639434, read from each page's `data.json`).
4. A key itch.io knows is stored in `slowsunday_itch_keys` and `slowsunday_give_free_copy()` gives the game with the note `itch bundle: <first 8 characters of the key>`. The email gets the "is unlocked" email with the same steps as a free copy: download, open settings, choose Restore purchase and enter the email.
5. An email that already has the game answers `owned`, and the key stays unused.

The API key comes from https://itch.io/user/settings/api-keys on the studio's itch.io account and goes in `.env` as `ITCH_API_KEY`. It costs nothing. Without it, `itch-redeem` answers `NOT_CONFIGURED` and the page shows that message.

## News signup

A mailing list of people who want to hear when the next game comes out. Canada's anti-spam law needs express consent and an unsubscribe link in every email, so signing up is double opt-in: an address is on the list only once its owner clicks the link in the confirmation email. The code is in `slowsunday/lib/news.php`.

1. The site's signup form posts the email and a source tag to `subscribe`. It always answers `{sent: true}` for a well-formed address, and 400 `BAD_REQUEST` for a malformed one.
2. A new address is stored as `pending` with its source and two random 64-character tokens, and gets the confirmation email. An address still `pending` gets it again, with the same link and its first source kept. An address that is already confirmed, or is in `email_suppressions` under any context (an unsubscribe, a bounce or a complaint), gets nothing.
3. The email's button opens `https://slowsundaygames.com/api/slowsunday/confirm.php?t=<confirm token>`, an HTML page like `unsubscribe.php`. A `GET` only shows a Confirm button, since mail scanners open every link in an email; the button's `POST` marks the address `confirmed` with the time and shows "You're on the list." A confirmed address's link shows the same. An unknown token, or one whose address has since unsubscribed, shows "This link is not recognised."
4. Every news email links `unsubscribe.php?t=<unsubscribe token>` and carries `List-Unsubscribe` headers. The page takes a subscriber's token as well as a creator's. Its `POST` marks the subscriber `unsubscribed` with the time and adds the address to `email_suppressions` with context `slowsunday_news`, so it is never asked again.

The admin page at `https://slowsundaygames.com/admin/slowsunday-news/`, News list in the menu, shows how many confirmed subscribers there are and a table of them (email, source, confirmed date), newest first, with a Download CSV link. It has no sending yet; any news email sent later must go to confirmed addresses only and carry the subscriber's unsubscribe link and headers.

## Tables

Every table but `slowsunday_visitor_salts` has an `environment` column, and every query filters on it.

| Table | What it holds |
|---|---|
| `slowsunday_checkouts` | Each Checkout Session opened: session id, game, the install's SHA-256, and `open`, `paid` or `expired`. A bundle's has the game `maximus` and an empty install. A game's also has its buy link token, the Stripe page address and the affiliate who claimed it. |
| `slowsunday_purchases` | Each paid session: game, lowercased email (or the address as Stripe gave it, when it is not usable), session id (unique with the game, so a bundle's session has one row per game), payment id, amount and currency paid (a bundle's share), `paid` or `refunded`, `kind` (`sale` or `free`), a `note` for free copies and `bundle: maximus` on a bundle's rows, and when the receipt was sent. |
| `slowsunday_unlocks` | Which installs a purchase unlocked, one row per purchase and install. For a giveaway code's free copy, the computers the code was used on. |
| `slowsunday_restore_codes` | Restore codes: email, scope (`games` for the store, `pixeltwin` for photo pets and `creator` for the dashboard, so none replaces or satisfies another), SHA-256 of the code, tries, expiry and when it was used. |
| `slowsunday_visitor_salts` | Today's salt for visitor codes. Older days are deleted. |
| `slowsunday_visits` | Each page view: visitor code, page, source, device, country (landing only) and whether it was the landing. |
| `slowsunday_downloads` | Each download: game, system, visitor code, source, device and country. |
| `slowsunday_players` | Each copy that has started: game, install hash, first and last start. |
| `slowsunday_play_days` | Play stats, one row per game, player code and day: channel, seconds run, seconds in focus, starts and the last version. |
| `slowsunday_play_milestones` | Play stats milestones, one row per game, player code and milestone: channel and when it first came. |
| `slowsunday_scores` | Leaderboards, one row per game, board and player: the name shown, the best score with its kills, seconds, vows, channel and version, and whether the row is hidden. |
| `slowsunday_creators` | Each creator to write to: name, email (unique per environment), channel, game, `audience` (`games`, `history`, `study`, `productivity` or `classroom`), note, status, the first email's draft and the follow-up's draft, the sent message id, the free copy's purchase id, the unsubscribe token (unique) and when each email was sent. |
| `slowsunday_creator_log` | What happened to each creator (added, drafted, sent, followed up, unsubscribed, bounced and failures), newest first on the admin page. |
| `slowsunday_giveaway_codes` | Each giveaway code: the code in capitals without dashes (unique per environment), its game, the creator it was made for (kept when the creator is deleted), its free copy in `slowsunday_purchases` and `max_installs`, the computers it may unlock (3, or 30 for a classroom code). |
| `slowsunday_creator_candidates` | Each channel a Find has found: YouTube channel id (unique per environment), name, handle, subscribers, game, `audience` (`games`, `history` or `study`, by the search that found it), the matching video, the email found in the descriptions if any, and a status of new, hidden or added (with the creator it became). |
| `slowsunday_subscribers` | Each news signup: email (unique per environment), source tag, `pending`, `confirmed` or `unsubscribed`, the confirm and unsubscribe tokens (each unique), and when it was made, confirmed and unsubscribed. |
| `slowsunday_itch_keys` | Each itch.io download key that has unlocked a game: the key (unique per environment), the game and the lowercased email it went to. |
| `slowsunday_affiliates` | Each affiliate: code and lowercased email (each unique per environment), name, channel, what they wrote when applying, the outreach creator they came from, `pending`, `active` or `declined`, and their PayPal email. |
| `slowsunday_commissions` | What each website sale earns its affiliate: Checkout Session id (unique per environment), product, CAD cents, `earned`, `void` or `paid`, and the payout that paid it. |
| `slowsunday_payouts` | Each payment to an affiliate, recorded by hand: affiliate, CAD cents, date and note. |

## Environment variables

Set in `.env`. `APP_ENV` decides which Stripe keys are used and which rows the code touches.

| Variable | Meaning |
|---|---|
| `SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY` | The Slow Sunday Games account's live secret key. Used when `APP_ENV` is `production`, which refuses any key that is not live (`sk_live_` or `rk_live_`). |
| `SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY` | Its sandbox's secret key, used otherwise. Sandbox refuses any live key. The Argo Books test key cannot stand in, since its account has no Managed Payments. |
| `SLOWSUNDAY_STRIPE_LIVE_WEBHOOK_SECRET` | The live webhook's signing secret (`whsec_...`). |
| `SLOWSUNDAY_STRIPE_SANDBOX_WEBHOOK_SECRET` | The test-mode webhook's signing secret, if one is set up. |
| `SLOWSUNDAY_MAIL_FROM` | Optional. Default `Slow Sunday Games <hello@slowsundaygames.com>`. The domain must be verified in Resend. |
| `SLOWSUNDAY_OUTREACH_DAILY_LIMIT` | Optional. Default `20`. How many first emails to creators may go out a day. |
| `SLOWSUNDAY_SITE_URL` | Optional. Default `https://slowsundaygames.com`. Used for the thanks page, the game pages and the email footer. |
| `ITCH_API_KEY` | Optional. An itch.io API key from the studio's account, used by `itch-redeem` to check download keys. Without it bundle keys cannot be unlocked. |
| `SLOWSUNDAY_AFFILIATE_PERCENT` | Optional. Default `50`. The share of the list price an affiliate earns, from 0 to 100. |
| `YOUTUBE_API_KEY` | A YouTube Data API key, used to find creators and to write follow-ups. |
| `GEMINI_API_KEY` | A Gemini API key, used to write follow-ups. |
| `SLOWSUNDAY_FOLLOWUP_MODEL` | Optional. Default `gemini-3.6-flash`. The Gemini model that writes follow-ups. |

## Stripe setup

1. In Stripe, create a second account under the same login, called Slow Sunday Games, in Canada.
2. Set up Managed Payments (Settings, Managed Payments) with the category "Video Games - downloaded - non subscription - with permanent rights". Its setup asks for one product; the store does not use it, since each checkout names its game and price itself.
3. In its settings, under Customer emails, leave "Successful payments" off, since the store and Managed Payments each send a receipt.
4. Add a webhook endpoint at `https://slowsundaygames.com/webhooks/slowsunday-stripe.php` with the events `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded` and `charge.dispute.closed`. If the secret key is a restricted key (`rk_live_`), it also needs read access to Charges, since a lost dispute is settled by reading its charge.
5. Put the account's secret key in `SLOWSUNDAY_STRIPE_LIVE_SECRET_KEY` and the webhook's signing secret in `SLOWSUNDAY_STRIPE_LIVE_WEBHOOK_SECRET` in the server's `.env`. For testing, put the test-mode secret key in `SLOWSUNDAY_STRIPE_SANDBOX_SECRET_KEY`.

A test-mode webhook is optional: in sandbox, `status` asks Stripe directly, so a purchase still counts and its receipt still goes out without one.

## Routing

slowsundaygames.com is a cPanel alias of the argorobots.com folder. The root `.htaccess` serves every slowsundaygames.com and www.slowsundaygames.com request from the `slowsundaygames/` folder, except `/api/slowsunday/`, `/webhooks/slowsunday-stripe.php`, `/download/<id>/<os>`, `/creators/dashboard/`, `/admin/` and the shared styles and scripts the admin loads from `/resources/`, and answers 404 for `/slowsundaygames/` on any other host. The folder is filled by the slowsunday repo's own deploy, so both deploy workflows here exclude it from the full mirror, which would otherwise delete it.

## Search engines

The slowsunday repo's `tools/make_pages.py` writes `sitemap.xml` with the home page, the five game pages, press, the creator program page, privacy, support and terms. `robots.txt` points to it and keeps crawlers out of `/admin/`, `/api/`, `/webhooks/`, `/download/`, `/downloads/` and `/updates/`.

After each upload, that repo's deploy runs `tools/indexnow.py`, which sends the sitemap pages the push changed to IndexNow (Bing and the other engines that take part). It sends every page when the sitemap or the key file changed. The key file is `272eea55a84b0fd3e8da461880a707df.txt` at the site root, and the result is in the deploy's "Tell Bing about changed pages" step.

Google does not take part in IndexNow. The site is a URL-prefix property in Search Console under hello.slowsundaystudio@gmail.com, verified by `google68389c32950a5554.html` at the site root, which has to stay there.

## Testing

`tests/Unit/SlowSunday/` covers the game table, the download addresses and the version file they read, install checks, the Stripe key choice, recording a paid session twice (one purchase, one receipt), `status`, refunds, lost disputes and restore codes, with Stripe and email replaced by stand-ins. `StatsTest` covers the sources, devices, pages, countries, visitor codes and recording, `PlayTest` the play stats rules, recording and the players page's figures, `ScoresTest` the leaderboard rules, keeping a player's best run, places, hidden rows and the answers' shape, and `AdminSiteTest` which admin pages open on which site. `BundleTest` covers the bundle's checkout, recording it once as four purchases with one receipt, the split, `bundle-status`, refunds and restoring each game. `NewsTest` covers signing up, asking again, confirming, suppressed addresses, unsubscribing and the list. `FreeCopyTest` covers giving and unlocking free copies and how they list, `CreatorTest` covers adding and importing creators, drafting, sending with a free copy, failed sends, unsubscribing, bounces and deleting a creator, `FreeWeekendTest` covers the window's edges in Toronto time, a claim giving a copy that unlocks, claims before and after the window, an owner claiming, and the newsletter opt-in, `ItchBundleTest` covers a bundle link and a bare key unlocking their game, a key used twice, an owner keeping the key unused, bad keys, other people's games, and itch.io down or not set up, with itch.io replaced by a stand-in, and `GiveawayCodeTest` covers making codes up to 5, redeeming one, the same install twice, the limit of 3 installs, another game's code, wrong codes, typing with dashes, spaces and lower case, `status` after redeeming, and codes working after their creator is deleted. `AffiliateTest` covers codes, commission amounts, crediting and voiding, `AffiliateSaleTest` buy links, who a sale is credited to and refunds, `AffiliateAdminTest` applying, approving and paying out, `AffiliateDashboardTest` signing in and the dashboard's figures, and `FollowupWriterTest` the follow-up writer's channel reading and rules, with YouTube and Gemini replaced by stand-ins. Run it with `./vendor/bin/phpunit tests/Unit/SlowSunday`.

Locally, `checkout` makes a real test-mode Checkout Session with the store's sandbox key. Paying it in the browser with a Stripe test card and the email `delivered@resend.dev`, Resend's test inbox, and then calling `status` records the purchase and sends the receipt without reaching a real person.

## HeidiSQL block

The database is shared by production and dev, so run this once. Run it before deploying this code, otherwise the stats page shows its missing-table state until the `ALTER TABLE` lines run, and the players page shows its own and `play` answers 503 until the two `slowsunday_play_` tables exist. Until `slowsunday_scores` exists, `scores` answers 503 and the Leaderboards page shows its missing-table state. The `CREATE TABLE` statements are safe to run again; the `ALTER TABLE` lines at the top are not, and fail with "Duplicate column" or "Can't DROP" once they have run. A table made from its `CREATE` below already has the column or key, so skip its `ALTER TABLE` line. The `uq_ssp_session_game` line comes with the Maximus Bundle; until it runs, a bundle records only its first game, the webhook answers 500 and `bundle-status` answers 503, so run it before the bundle goes on sale. Stripe's retry after it runs adds the other three. Until `slowsunday_subscribers` exists, `subscribe` answers 503 and the News list page shows its missing-table state. The two `audience` lines come with the history channels; until they run, Find and adding a creator fail. The two `MODIFY COLUMN audience` lines and the `max_installs` line come with the study, productivity and classroom creators; until they run, adding one of those creators, making any giveaway code and redeeming a code fail. The two `MODIFY COLUMN` lines are safe to run again; the `max_installs` line is not. Until `slowsunday_itch_keys` exists, `itch-redeem` answers 503. Until `slowsunday_giveaway_codes` exists, `redeem` answers 503 and the Outreach page shows its missing-table state. A `slowsunday_restore_codes` table made before photo pets needs the `ALTER TABLE` for `scope` in the HeidiSQL block of `read-me/Pixel-twin.md`; a table made from the `CREATE` below already has the column, so skip that `ADD COLUMN scope` line. The affiliate tables and checkout columns have their own block, [Affiliates HeidiSQL block](#affiliates-heidisql-block); a `slowsunday_checkouts` made from the `CREATE` below already has those columns.

```sql
ALTER TABLE slowsunday_purchases ADD COLUMN kind ENUM('sale','free') NOT NULL DEFAULT 'sale' AFTER status;
ALTER TABLE slowsunday_purchases ADD COLUMN note VARCHAR(255) DEFAULT NULL AFTER kind;
ALTER TABLE slowsunday_purchases DROP INDEX uq_ssp_session, ADD UNIQUE KEY uq_ssp_session_game (session_id, game) COMMENT 'One purchase per game per Checkout Session; a Maximus Bundle session holds one of each of its games.';
ALTER TABLE slowsunday_creators ADD COLUMN audience ENUM('games','history') NOT NULL DEFAULT 'games' COMMENT 'A gaming channel, or a Roman history channel pitched the history in the game.' AFTER game;
ALTER TABLE slowsunday_creator_candidates ADD COLUMN audience ENUM('games','history') NOT NULL DEFAULT 'games' COMMENT 'Which kind of search found the channel: a gaming one or a Roman history one.' AFTER game;
ALTER TABLE slowsunday_creators MODIFY COLUMN audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Who the creator is, which picks the first email: a gaming or Roman history channel, a study streamer, a productivity writer or a classics teacher.';
ALTER TABLE slowsunday_creator_candidates MODIFY COLUMN audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Which kind of search found the channel: a gaming one, a Roman history one or a study stream.';
ALTER TABLE slowsunday_giveaway_codes ADD COLUMN max_installs SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'How many computers the code unlocks: 3 for a viewer giveaway, 30 for a classroom.' AFTER purchase_id;

CREATE TABLE IF NOT EXISTS slowsunday_checkouts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    session_id VARCHAR(255) NOT NULL COMMENT 'Stripe Checkout Session id.',
    game VARCHAR(20) NOT NULL,
    install_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the install secret of the copy that opened the checkout.',
    status ENUM('open','paid','expired') NOT NULL DEFAULT 'open',
    buy_token CHAR(32) DEFAULT NULL COMMENT 'Names the checkout in a buy link that is opened on the website before Stripe.',
    stripe_url TEXT DEFAULT NULL COMMENT 'Stripe Checkout page the buy link leads on to.',
    affiliate_id INT DEFAULT NULL COMMENT 'The slowsunday_affiliates row whose link brought the buyer.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssc_session (session_id),
    UNIQUE KEY uq_ssc_buy_token (buy_token),
    INDEX idx_ssc_env_install (environment, install_hash, game, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_purchases (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    session_id VARCHAR(255) NOT NULL,
    payment_intent VARCHAR(255) DEFAULT NULL,
    amount_minor INT NOT NULL COMMENT 'What the buyer paid, in the smallest unit of currency, as Stripe gives it.',
    currency CHAR(3) NOT NULL,
    status ENUM('paid','refunded') NOT NULL DEFAULT 'paid',
    kind ENUM('sale','free') NOT NULL DEFAULT 'sale',
    note VARCHAR(255) DEFAULT NULL,
    receipt_sent_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssp_session_game (session_id, game) COMMENT 'One purchase per game per Checkout Session; a Maximus Bundle session holds one of each of its games.',
    INDEX idx_ssp_env_email (environment, email),
    INDEX idx_ssp_env_intent (environment, payment_intent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_unlocks (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    purchase_id BIGINT NOT NULL,
    install_hash CHAR(64) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssu_purchase_install (purchase_id, install_hash),
    INDEX idx_ssu_env_install (environment, install_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_restore_codes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    email VARCHAR(255) NOT NULL,
    scope VARCHAR(20) NOT NULL DEFAULT 'games' COMMENT 'games for the store, pixeltwin for photo pets.',
    code_hash CHAR(64) NOT NULL,
    tries TINYINT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssr_env_email (environment, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_visitor_salts (
    day DATE PRIMARY KEY,
    salt CHAR(64) NOT NULL COMMENT 'Mixed into the day''s visitor hashes, and deleted the next day so a hash cannot be traced back to an address.'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_visits (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    visitor CHAR(64) NOT NULL COMMENT 'Hash of the address and browser with the day''s salt, so it changes every day.',
    page VARCHAR(80) NOT NULL,
    source VARCHAR(40) NOT NULL COMMENT 'The ?from= tag, the site that sent the visit, direct, or internal for a click between pages.',
    device ENUM('phone','tablet','computer') NOT NULL,
    country CHAR(2) DEFAULT NULL COMMENT 'Looked up on the landing only.',
    landing TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 on the visitor''s first page of the day.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssv_env_visitor (environment, visitor),
    INDEX idx_ssv_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_downloads (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    os ENUM('windows','mac','linux') NOT NULL,
    visitor CHAR(64) NOT NULL,
    source VARCHAR(40) NOT NULL COMMENT 'From the visitor''s landing that day when there is one.',
    device ENUM('phone','tablet','computer') NOT NULL,
    country CHAR(2) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssd_env_created (environment, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_players (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    install_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the install secret, as in slowsunday_checkouts.',
    first_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (environment, game, install_hash),
    INDEX idx_sspl_env_first (environment, first_seen),
    INDEX idx_sspl_env_last (environment, last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_play_days (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    channel VARCHAR(20) NOT NULL COMMENT 'website, itch, steam or steam_demo, as the day''s last report gave it.',
    player CHAR(64) NOT NULL COMMENT 'SHA-256 of a random key the copy keeps for play stats alone, never the store''s install id.',
    day DATE NOT NULL,
    seconds INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Seconds the game ran that day.',
    focused INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of those, the seconds its window had focus.',
    sessions SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Times the game started that day.',
    version VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'The game version in the day''s last report.',
    PRIMARY KEY (environment, game, player, day),
    INDEX idx_sspd_env_day (environment, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_play_milestones (
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    channel VARCHAR(20) NOT NULL COMMENT 'Where the copy came from when it first reported the milestone.',
    player CHAR(64) NOT NULL COMMENT 'As in slowsunday_play_days.',
    milestone VARCHAR(60) NOT NULL COMMENT 'ach:<id>, stage:NN-<slug>, trial_end, demo_end or bought.',
    reached_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When the server first heard of it.',
    PRIMARY KEY (environment, game, player, milestone),
    INDEX idx_sspm_env_game_milestone (environment, game, milestone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_scores (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    game VARCHAR(20) NOT NULL,
    board VARCHAR(64) NOT NULL COMMENT '<province>:<endless|decimatio>:<easy|medium|hard> or daily:<YYYY-MM-DD>.',
    player CHAR(64) NOT NULL COMMENT 'SHA-256 of a random key the copy keeps for leaderboards alone.',
    name VARCHAR(16) NOT NULL COMMENT 'The name shown on the board, as the player last sent it.',
    score INT UNSIGNED NOT NULL COMMENT 'The player''s best score on the board.',
    kills INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of the run that made the best score.',
    seconds INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Of the run that made the best score.',
    vows VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Comma separated vow ids of the run that made the best score.',
    channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'website, itch, steam or steam_demo, as the best run gave it.',
    version VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'The game version of the best run.',
    hidden TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set from the admin page to leave a row off the board and out of ranks.',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ssscore_player (environment, game, board, player),
    INDEX idx_ssscore_board (environment, game, board, hidden, score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creators (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    name VARCHAR(120) NOT NULL,
    email VARCHAR(255) NOT NULL,
    channel_url VARCHAR(255) DEFAULT NULL,
    game VARCHAR(20) NOT NULL,
    audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Who the creator is, which picks the first email: a gaming or Roman history channel, a study streamer, a productivity writer or a classics teacher.',
    note TEXT DEFAULT NULL,
    status ENUM('new','drafted','sent','followed_up','replied','not_interested','bounced','unsubscribed') NOT NULL DEFAULT 'new',
    draft_subject VARCHAR(255) DEFAULT NULL,
    draft_body TEXT DEFAULT NULL,
    followup_subject VARCHAR(255) DEFAULT NULL,
    followup_body TEXT DEFAULT NULL,
    message_id VARCHAR(255) DEFAULT NULL,
    purchase_id BIGINT DEFAULT NULL,
    unsubscribe_token CHAR(64) NOT NULL,
    sent_at DATETIME DEFAULT NULL,
    followed_up_at DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_ssc_env_email (environment, email),
    UNIQUE KEY uniq_ssc_token (unsubscribe_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creator_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    creator_id INT NOT NULL,
    action VARCHAR(40) NOT NULL,
    details TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sscl_env_creator (environment, creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_creator_candidates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    channel_id VARCHAR(40) NOT NULL,
    title VARCHAR(255) NOT NULL,
    handle VARCHAR(100) DEFAULT NULL,
    subscribers INT NOT NULL,
    game VARCHAR(20) NOT NULL,
    audience ENUM('games','history','study','productivity','classroom') NOT NULL DEFAULT 'games' COMMENT 'Which kind of search found the channel: a gaming one, a Roman history one or a study stream.',
    video_id VARCHAR(20) NOT NULL,
    video_title VARCHAR(255) NOT NULL,
    video_published_at DATETIME DEFAULT NULL,
    email VARCHAR(255) DEFAULT NULL,
    status ENUM('new','hidden','added') NOT NULL DEFAULT 'new',
    creator_id INT DEFAULT NULL,
    found_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_sscc_env_channel (environment, channel_id),
    INDEX idx_sscc_env_status (environment, status, game)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_giveaway_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    code CHAR(12) NOT NULL COMMENT 'The code in capitals without its dashes.',
    game VARCHAR(20) NOT NULL,
    creator_id INT NOT NULL COMMENT 'Kept when the creator is deleted, since their viewers may already hold the code.',
    purchase_id BIGINT NOT NULL COMMENT 'The free copy in slowsunday_purchases that the code unlocks.',
    max_installs SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'How many computers the code unlocks: 3 for a viewer giveaway, 30 for a classroom.',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssgc_env_code (environment, code),
    INDEX idx_ssgc_env_creator (environment, creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_subscribers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased.',
    source VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'The signup form''s from tag, or empty.',
    status ENUM('pending','confirmed','unsubscribed') NOT NULL DEFAULT 'pending' COMMENT 'Only confirmed addresses gave express consent and may be sent news.',
    confirm_token CHAR(64) NOT NULL,
    unsubscribe_token CHAR(64) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    confirmed_at DATETIME DEFAULT NULL,
    unsubscribed_at DATETIME DEFAULT NULL,
    UNIQUE KEY uniq_sss_env_email (environment, email),
    UNIQUE KEY uniq_sss_confirm (confirm_token),
    UNIQUE KEY uniq_sss_unsubscribe (unsubscribe_token),
    INDEX idx_sss_env_status (environment, status, confirmed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slowsunday_itch_keys (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    download_key VARCHAR(128) NOT NULL COMMENT 'An itch.io download key, from a bundle or a purchase there, that has unlocked a game once.',
    game VARCHAR(20) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Lowercased. The free copy in slowsunday_purchases is on this email.',
    redeemed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssik_env_key (environment, download_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```
