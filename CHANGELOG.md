# Changelog

All notable changes to RivianTrackr Passkeys will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.21.2 - 2027-01-01

### Changed
- **Comments on your posts.** Members who post an owner request or an article now hear about new comments in a RivianTrackr email with the commenter's name, what they wrote and a link to it. WordPress's own notice only goes to people who moderate comments.

### Added
- "Comments on your posts" switch on the Notifications tab, on by default.

## 1.21.1 - 2026-12-29

### Fixed
- The email address on the Notifications tab uses the same font and size as the sentence around it.

## 1.21.0 - 2026-12-28

### Added
- **Tire review email.** 24 hours after a member adds a Rivian to their garage, an email asks how its tires are and links to the Tire Guide's review page. A Rivian wheel shows the guide's factory tire in that size (photo, size, how many reviews it has) with that tire already picked on the page. Other wheels, and vehicles saved without wheels, link to the tire search. Several vehicles added within a day make one email. Nothing is sent for a vehicle that was removed, or for a size the member already reviewed, and each vehicle is asked about once. **Off by default**: turn it on under Settings → Passkeys → Pages. Vehicles added while it is off are only emailed about if you run the one-time send below.
- **Members who already had a garage** can be asked once with `TireReviewEmail::queue_existing( false )`, run by hand. It follows the same rules, sends about ten a minute, and the email doesn't say the car was just added. Without `false` it only reports who would get it.
- **Tire review reminder on the Notifications tab**, plus a "Stop these emails" link in the email and one-click unsubscribe. The switch shows only while the email is turned on.
- Action `riviantrackr_garage_vehicle_added` ( $user_id, $id ) after a vehicle is added.
- `render_branded()` takes `footnote_link` and `footnote_url`, a link that ends the footnote.

## 1.20.2 - 2026-12-24

### Changed
- **Form fields are 16px.** The comment form, sign in, sign up, password reset, the account forms, the passkey rename field and the branded wp-login.php fields were 14 to 15px, so iPhones zoomed in when you tapped them.
- **My Account, signed out, follows the empty state spec.** The large person icon is gone. The card now has a heading ("Sign in to see your account"), one line, the Sign in button and the join link.

## 1.20.1 - 2026-12-21

### Changed
- **Branded emails can say what they are about.** `render_branded()` takes `kicker` (a line above the heading) and `footer` (a line under the card), and `dateline` moved above the heading. Without a footnote or fallback link the button no longer leaves a gap under it. Only the Owner requests summary uses these; other emails are unchanged.

## 1.20.0 - 2026-12-21

### Added
- **Choices on the Notifications tab.** An email can offer more than on and off. A plugin passes `choices` (value => label and one line) and `value` through `riviantrackr_passkeys_notifications`, and the row shows the design system's neutral segmented control, full width under the text on phones. The line under the name follows the choice. REST `POST account/notifications` takes `value` for these. `Notifications::CHOICES` tells other plugins this is supported. Owner requests 1.4.0 uses it for its summary email.
- **Richer branded emails.** `InviteService::render_branded()` takes an own HTML body drawn from the palette (`body_html`), a date under the heading (`dateline`), a second footer link (`manage`, `manage_url`) and `fallback => false` to leave out the "Button not working?" link. Class `rtpk-line` switches a divider's color in dark mode. Existing emails are unchanged.

## 1.19.0 - 2026-12-16

### Added
- **"While you're here" on the account Overview.** One line at the top of the Overview tab points members to the tire guide to review their tires, to Owner requests to vote, and to the delivery checklist. Each link drops out once it no longer applies: tires after the member's first review, requests after their first vote, the checklist once they start one. When all three are done the line goes away. A link shows only when its plugin is on (its count is on the page). Styled as the design system's Notice. A close button (40px tap area) hides the line for good on every device: it saves `riviantrackr_passkeys_hints_hidden` user meta through REST `POST account/hints/hide`, and the line comes back if the save fails. Filter `riviantrackr_passkeys_overview_hints` changes the links.

### Fixed
- Coding standards check: the Google Analytics footer script string from 1.18.0 uses single quotes where it can.

## 1.18.0 - 2026-12-15

### Added
- **Google Analytics `sign_up` event.** Each new member sends GA4's recommended `sign_up` event (method `email`) once, so account signups can be a key event. The account is created on wp-login.php, where Site Kit's tag doesn't load, so the verified signup leaves a one-day `rtpk_ga` cookie and a footer script on the next front-end page sends the event through Site Kit's `gtag` and clears it. Works on cached pages.

## 1.17.5 - 2026-12-15

### Fixed
- **Emails in dark mode.** Apple Mail and iOS Mail in dark mode turned the white card of the light emails dark but left the text dark, so admin notices (Owner requests approvals), invitations, sign-up links, two-step and comment emails were unreadable. The template now carries a dark-mode block that switches the page, card, border, heading, text and link colors together to the ink and brass palette, also for Outlook.com. Light mail apps are unchanged.

## 1.17.4 - 2026-12-15

### Changed
- **Clearer fields and focus.** Text fields on the sign-in, join, reset, account and passkey pages and the comment form use the site's control border (`--rtc-control-line`, 3:1 in both modes). Focus rings use `--rtc-focus` (brass in light, gold in dark), and a focused field gets a 2px ring instead of the gold glow. `.is-light` carries literal values.
- **Colors from the site.** The account, sign-in, join, reset, setup, passkey manager, comment and garage styles read the site's `--rtc-*` tokens with the dark value as fallback, so a palette change on riviantrackr.com reaches them without a release. `.is-light` keeps its own values for pages without the site's color modes. The settings switch reads `--rtc-switch-on`.
- **Light emails.** Invitations, sign-up links, two-step and the other branded emails default to the light palette, like the site. Sites that saved Dark are moved to Light once (DB version 5); picking Dark again under Users, Passkey invitations sticks.
- **Create account header.** The intro is 16px with an 8px gap under the heading, and the heading tracks at -0.6px on phones.
- Reply avatars' initials are 12px (were 11px), and the admin stat labels are in sentence case.

## [Unreleased]

## [1.17.3] - 2026-12-15

### Changed

- **Plainer empty garage.** With no vehicles saved, My account says "Add the Rivian you drive." instead of "No vehicles yet. Add the Rivian you drive to get started."

## [1.17.2] - 2026-12-14

### Changed

- **Sign-in page.** The "Sign in" title is visible, the same size as the join page's title. The passkey button stays the one gold button and password sign-in is an outline button.
- **My account header.** The member's name is the page title at 32px with a short lede, on the page like the Owner requests board header. The gold "My account" eyebrow and the gray band are gone, and the tabs and panels sit in one card below.
- **Neutral selected tab.** The selected sidebar tab is the card surface with a border instead of gold, and on phones the selected pill is ink.
- **Plain overview icons.** The count tiles show a small muted icon without the gold circle.
- **Notices like the article Update box.** Sign-in, join, reset, wp-login and account notices use a soft gold box with a thin border on all sides instead of a left bar. Errors and successes use the same shape in their own color.
- **Admin and light variants in paper and ink.** Settings > Passkeys, Passkey invitations and every `theme="light"` variant drop the old Apple blue for the tire guide admin palette (gold buttons, brass links). Light invitation emails use brass links.
- **iPhone mono font.** Mono text starts with `ui-monospace` so it no longer falls back to Courier on iOS.
- **Comment dates** have a 40px tap area.
- **Sign-in and join titles** are 32px/700 like every other page title on the site (28px on phones).

## [1.17.1] - 2026-12-14

### Fixed

- **R2 starts at 2027.** The R2's first model year is 2027, so the garage no longer offers 2026 for it (`Vehicles` R2 gen1 now 2027 onward). The four garages that had a 2026 R2 were moved to 2027 on the site.

## [1.17.0] - 2026-12-14

### Added

- **A new Overview tab.** It shows an "Add a passkey" prompt (only until the member has one), a "Your Rivians" card with every garage vehicle and each checklist's progress, the count tiles and a "Recent activity" list of the newest five comments, reviews and saved tires. The name card and the list of links that repeated the sidebar are gone.
- Filters `riviantrackr_passkeys_overview_stats` (tab, value, label, icon, order) and `riviantrackr_passkeys_overview_activity` (verb, title, url, meta, time), so other plugins can add tiles and activity. The Owner requests plugin adds request votes.

### Changed

- **Owner tags name every vehicle.** A member with an R1S and an R2 gets "R1S owner" and "R2 owner" next to their name, default vehicle first, each model once. The post author gets "Author" and a site admin "Admin" before their vehicle tags. No vehicle, no tag.
- The comment form's "Show “R2 owner” next to my name" checkbox is removed, and tags always show. The old setting is ignored.

## [1.16.1] - 2026-12-14

### Changed

- **My account is full width.** `.rtpk-account` no longer caps itself at 1040px, so on riviantrackr.com it takes the page's content width (1290px, the same edges as the Owner requests board and the header) like the other pages.

## [1.16.0] - 2026-12-14

### Added

- **Notifications tab in My account**, in the Account group after Security. An Email card lists one switch per email a member can get, each saving as it changes (REST `POST account/notifications` with `id` and `on`). Other plugins add theirs through the `riviantrackr_passkeys_notifications` filter (`id`, `label`, `desc`, `on`, `set` callable, optional `error` and `order`); RivianTrackr Newsletter 0.6.1 adds RivianTrackr Weekly and RivianTrackr Requests 1.2.1 adds Owner requests. An "On this device" card holds the News alerts button, which the site's rt-color-modes script fills in and hides where web push can't work. A closing line says sign-in, reset and email-change mails always send.
- **Comment replies switch.** On by default. Off leaves "Email me when someone replies" unticked on the member's new comments and stops reply emails on comments they already left (user meta `riviantrackr_passkeys_reply_emails`). Stopping reply emails from an email's link turns the switch off too.
- `Notifications::manage_line()` prints "… are on/off. Manage emails" for a feature tab; the Comments tab uses it.

## [1.15.2] - 2026-12-14

### Fixed

- **Blank passkey setup page.** The page chosen under Settings → Passkeys → Pages → Passkey setup now shows the setup card even when its content doesn't hold `[riviantrackr_passkey_setup]`. On riviantrackr.com that page was empty, so new members landed on a blank screen after confirming their email. `SetupPageIntegrationTest` covers the empty page, signed-out visitors, a page that has the shortcode (one card), other pages and no setup page.

## [1.15.1] - 2026-12-14

### Fixed

- The join form's checkbox row matches the fields above it: an outlined box on the card instead of a filled gray square, a medium-weight label, and the note wraps without a lone last word.

## [1.15.0] - 2026-12-14

### Added

- **Extra fields on the join form.** The `riviantrackr_passkeys_signup_fields` action prints inside `[riviantrackr_signup]`, after Name. Inputs marked `data-rtpk-extra` are sent with the request (a checkbox only when ticked), kept with the pending signup, and handed to `riviantrackr_passkeys_signup_verified` as `$row['extras']` once the address is confirmed. At most ten keys of `[a-z0-9_]`, short plain-text values. `.rtpk-signup__check` styles a checkbox row in both modes. RivianTrackr Newsletter 0.5.0 uses it for an unticked "Send me RivianTrackr Weekly" box.
- **`riviantrackr_passkeys_setup_after` action** at the end of the passkey setup card (page and wp-login.php screen), the first screen a new member sees.

### Changed

- Pending signups table gets an `extras` column (DB version 4). Until the upgrade runs on the next admin page load, signups go ahead without extras.

## [1.14.2] - 2026-12-14

### Fixed

- The join page is kept out of Cloudflare APO like the sign-in page. A cached copy older than 12 hours carried a stale form token, so every signup failed with "This page has expired" and reloading served the same copy.

## [1.14.1] - 2026-12-12

### Fixed
- **Comment form checkboxes.** Blocksy styles `.comment-form input[type=checkbox]` itself (no native look, a white tick on its palette colour), so in dark mode a ticked box showed as a blank white square and `accent-color` did nothing. The plugin now draws them: an outlined box on the input colour, gold with a dark tick when ticked, in both modes.
- **"Show more comments" stayed after the last threads opened.** The script hid it with the `hidden` attribute, but the wrap's `display: flex` won, so the button stayed on screen with a stale count and did nothing. It now goes away.

## [1.14.0] - 2026-12-12

### Added
- **The plugin's own comment section** (Settings → Passkeys → "Use the plugin's comment layout", on by default). It replaces the theme's `comments.php` through the `comments_template` filter:
  - The form comes first. Signed-out visitors see the textarea, Name and "Email, never shown", and one line, "Have an account? Sign in to skip the name and email." Members see "Commenting as Name" with their photo or initials. The comment card from 1.11 is skipped while this layout is on.
  - Threads with the latest activity come first. Five show, then "Show more comments" adds ten at a time. Each thread shows two replies, then "Show N more replies". Replies are one level deep, and a reply to a reply starts with "Replying to Name".
  - Every comment is in the HTML, so the page is the same for every signed-out visitor (Cloudflare APO) and readable without JavaScript. `assets/passkeys-comment-list.js` only folds and unfolds, and opens whatever a `#comment-123` link points to.
  - Avatars are the member's uploaded photo or plain initials; no Gravatar requests. The post author's comments carry an "Author" tag, and members with a garage get an owner tag from their default vehicle ("R2 owner"), which they can hide from the form (user meta `riviantrackr_passkeys_comment_badge`).
  - Short dates in mono ("Oct 18"), with the full date on hover. Light and dark styles in `assets/passkeys-comment-list.css`.
- **Reply emails.** "Email me when someone replies" (ticked by default) stores comment meta `rtpk_notify`. When a reply to that comment is approved, straight away or later from moderation, the commenter gets one branded email with the reply and a link to it. No email for replying to yourself, or to the post author, who already gets WordPress's own notice. Each email has a "Stop these emails" link and `List-Unsubscribe` / one-click headers; the link (`wp-login.php?action=rtpk-comment-unsub`, signed with the auth salt) asks before it stops reply emails for that address. `InviteService::render_branded()` takes an optional `unsubscribe` URL for the footer.
- `Comments`, `CommentThreads` (pure: threading, initials, dates, owner tag, email rules). Uninstall removes the new meta.

## [1.13.1] - 2026-12-12

### Fixed
- **Invitation links skipped two-step verification.** With magic sign-in on, an unexpired invitation link signed a member in from the email alone, even after they had turned on two-step verification. For those members the link now goes to the sign-in page instead (password, then code), and passkey setup follows as before. `TwoStepIntegrationTest` covers it.

## [1.13.0] - 2026-12-12

### Added
- **Two-step verification for password sign-ins.** Members turn it on under My Account → Security: scan a QR code with an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password and so on), enter the first code, and save 10 one-time backup codes. From then on a right password on wp-login.php (or the `[riviantrackr_login]` form, which posts there) shows a code screen instead of signing in, and the session starts only after a good code or backup code. Passkey sign-ins never ask for it. The card shows only for accounts that have a password. Members can make new backup codes or turn it off with a current code.
- Codes are RFC 6238 (SHA-1, 30 seconds, 6 digits, one step of clock drift). A code can't be used twice, a backup code is used up, and the code screen is single use, valid 10 minutes and allows 5 wrong codes (plus 10 tries per 15 minutes per member). The secret is encrypted with a key from the auth salt (`sodium_crypto_secretbox`) and backup codes are stored as HMACs, in user meta `riviantrackr_passkeys_two_step`. Other password sign-ins for those members (XML-RPC, plugins calling `wp_signon()`) are refused with `rtpk_two_step_required`; application passwords still work.
- Admins see the status on a member's profile screen in wp-admin and can turn it off there for someone who lost their phone and backup codes.
- REST: `POST account/two-step/setup`, `account/two-step/enable`, `account/two-step/codes`, `account/two-step/disable`. Actions `riviantrackr_passkeys_two_step_enabled` and `_disabled`. `Totp`, `TwoStep`; the QR code is drawn by `assets/passkeys-qr.min.js` (bundles qrcode-generator, MIT), loaded only when setup starts. Uninstall removes the meta.

## [1.12.1] - 2026-12-02

### Changed
- **Phones get one row of pills instead of the full list.** Under 600px the sidebar is a single row of pill tabs that scrolls sideways, in the same group order, with a thin divider between groups (the group labels are hidden). The selected pill is scrolled into view, so a link like `#newsletter` shows where you are. Replaces the two-per-row grid from 1.12.0, which still put ten buttons above the content. Desktop and tablet are unchanged.

## [1.12.0] - 2026-12-02

### Changed
- **The account sidebar is grouped.** Overview sits on its own, then small sentence-case labels split the rest: Your Rivian (Garage, Checklists), Tires (Reviews, Saved tires), On the site (Comments, Newsletter) and Account (Profile, Security, Your data). Under 600px each group's tabs sit two to a row, so the list above the content is about half as tall. Tab ids and `#hash` links are unchanged. `AccountPage::group_labels()`, `default_groups()`, `group_tabs()`; `default_tab_ids()` follows the new order. Each group is its own `role="tablist"` labelled by its heading.
- Tabs from the `riviantrackr_passkeys_account_tabs` filter can set `group` (`rivian`, `tires`, `site` or `account`). Without one, a known id (like the newsletter plugin's `newsletter`) uses its default group and any other tab joins the group of the tab before it.

### Fixed
- **Only the selected sidebar tab is gold.** The page's own link colour outranked the tab colour, so every tab showed in gold.

## [1.11.1] - 2026-12-02

### Changed
- **The Checklists tab always shows**, after Garage. With no checklist saved yet it shows a "Taking delivery soon?" card with a **Start the delivery checklist** button. The link is `home_url( '/delivery-checklist/' )`, filterable with `riviantrackr_passkeys_checklist_start_url` (return '' to hide the button). `AccountPage::default_tab_ids()` and `tabs()` drop the `$checklists` flag added in 1.11.0.

## [1.11.0] - 2026-12-02

### Added
- **Flagged issues on checklists.** `POST account/checklists/{list}` also takes `issues` (`{ id, label, note }`, at most 50, label 160 and note 300 characters, plain text), `total`, `title` and `path` (a site path only). `GET` returns them. A list with nothing ticked or flagged is still dropped. `Checklists::clean_issues()`, `clean_path()`, `clean_row()`; `save()` now takes the row as an array. Older rows read back with empty issues.
- **Checklists tab on the account page.** Shown once a member has started a checklist, after Garage: each checklist with its progress bar, flagged issues and notes, last change date and a link back to the page, newest first. `AccountPage::render_checklists()`, `default_tab_ids()` takes a third `$checklists` flag.
- Personal-data exports list flagged issues and use the checklist's title.

## [1.10.1] - 2026-12-01

### Fixed
- **Aftermarket wheel sets can be told apart.** An aftermarket wheel picked from the Tire Guide's list (named generically, like 18" Aftermarket) now shows the "Wheel name (optional)" field. What the member types is kept as the set's `custom_name` (stored and returned by `riviantrackr_garage` next to `name`, which stays the guide's name) and shown on the garage card and in personal-data exports. Factory wheels are unchanged. In the wheel dropdown, wheels that share a name (the guide lists two 18" Aftermarket wheels for the R2) show their sizes. `Garage::validate_vehicle()`, `stored()`, `describe()`, `export()`, `assets/passkeys-account.js`. Tests in `GarageTest` and `tests/js/garage.test.mjs`.

## [1.10.0] - 2026-12-01

### Added
- **Checklists saved to the account.** Checklist pages on the site (the delivery-day checklist first) save ticks in the browser for everyone. For members, `window.riviantrackrChecklists` (printed in the head for signed-in visitors only) gives them a REST endpoint and nonce, and `GET`/`POST account/checklists/{list}` keeps the ticked item ids in user meta (`riviantrackr_passkeys_checklists`). Up to 10 lists of 200 items, 120 saves a minute. A list with nothing ticked is dropped. Included in personal-data exports, removed by erasure requests, account deletion and uninstall.

## [1.9.2] - 2026-11-17

### Changed
- **Labels in sentence case.** The sign-in "or" divider, the account page eyebrow and stat labels, and the passkey badges no longer use uppercase with wide letter spacing. Anything under 12px moves to 12px. The wheel size input keeps uppercase, since it formats what members type.

## [1.9.1] - 2026-11-16

### Added
- **Site light mode on the branded wp-login.php screens.** RivianTrackr's color modes now set `data-rt-theme` on wp-login.php too. In light mode the branded skin (`body.rtpk-branded`) uses the light palette on a paper background, the passkey setup and signup cards follow it, and gold used as text becomes brass. Dark mode and sites without the attribute are unchanged.

## [1.9.0] - 2026-11-16

### Added
- **Site light mode.** When the site sets `data-rt-theme="light"` on `<html>` (RivianTrackr's color modes), the comment and garage prompts, the sign-in, join, reset and setup pages, the passkey manager and the account page switch to the light ink-and-brass palette. Without the attribute nothing changes. The existing `.is-light` variants are untouched.
- **`--rtpk-accent-text` tokens** (and `--rtpk-cta-accent-text` in the prompts). Gold used as text goes through them, so light mode swaps it for brass (`#8a5800`) while buttons keep the gold fill.
- **Turnstile follows the site mode** on the join form, so the widget is light on a light page.

## [1.8.6] - 2026-11-11

### Fixed
- **Password sign-in on the custom sign-in page works again.** Really Simple Security rejects a `wp-login.php` POST without its `rsssl_login_nonce`, and only adds that field to the stock form. The `[riviantrackr_login]` form now carries it too.
- **The sign-in page stays out of Cloudflare APO.** A cached copy held a nonce that had expired, so it failed even with the field added.

## [1.8.5] - 2026-10-31

### Changed
- **Muted text passes contrast.** `--rtpk-text-muted` and the invite email's muted color move from `#79766f` (3.9:1 on cards) to `#8f8c85` (at least 4.75:1 on every surface).
- **Mono type on iOS.** The account page's mono rules now start with `ui-monospace` and include `Menlo`. iOS has none of the old named fonts and fell back to Courier New.
- **Each page has one `h1`.** The sign-in and account pages get a visually hidden `h1`, and the signup form title moves from `h3` to `h1`.
- **40px tap targets on the sign-in page.** Applies to the Remember Me label and the links under the form.

## [1.8.4] - 2026-10-27

### Added
- **A verified passkey counts as the second factor.** Really Simple Security's two-factor `wp_login` handler (`RSSSL\Security\WordPress\Two_Fa\Rsssl_Two_Factor::rsssl_wp_login`) ends the session and asks for a code from anyone whose role has two-factor, including after a passkey, so staff roles that enforce it could not sign in with a passkey at all (1.8.3 at least said so). New `SecondFactor` class: `login/verify` fires `wp_login` through `SecondFactor::fire_wp_login()`, which removes the known two-factor handlers while `wp_login` runs and adds them back at the same priority right after (in a `finally`), only when the authenticator set the UV flag (biometric or PIN). Every other `wp_login` handler still runs, password sign-ins are untouched, and a passkey with user presence only still gets the prompt. `WebAuthnService::verify_login()` now returns `user_verified`. Filters: `riviantrackr_passkeys_passkey_is_second_factor` (`$is_second_factor, $user, $row`; return `false` to keep the prompt after passkeys too) and `riviantrackr_passkeys_two_factor_login_hooks` (the callbacks to step around, for other two-factor plugins).

### Tests
- `WebAuthnServiceTest`: `user_verified` is true with UV and false for a presence-only assertion. `SecondFactorTest`: the Really Simple Security callback is named with its namespace. `PasskeyRestFlowTest` (real WordPress): a verified passkey skips a stand-in two-factor handler while other `wp_login` handlers run and the handler is registered again afterwards, a presence-only passkey still runs it, the filter can keep it on, and a fixture class with Really Simple Security's exact namespace, class and registration is stepped around and restored. The two skip tests fail without the change.

## [1.8.3] - 2026-10-27

### Fixed
- **A passkey sign-in stopped by another plugin looked like a success.** A member reported signing in with a passkey, seeing "Signing you in…" and landing on a signed-out account page, on every device. The cause on riviantrackr.com is Really Simple Security's two-factor login: its `wp_login` handler (`Rsssl_Two_Factor::rsssl_wp_login()`, 9.8.4) sees that the member's role has two-factor available but not set up, destroys the session, clears the auth cookie and redirects to `wp-login.php?action=rsssl_onboarding`. `login/verify` fires `wp_login`, so the REST call was redirected to that HTML page, `rtpkCore.request()` read the non-JSON 200 as `{}`, and `passkeys-login.js` redirected to `redirectTo` without a session. The script now redirects only when the answer carries `success: true` (which `login/verify` always sends) and otherwise shows the new `unfinished` message ("Your passkey was accepted, but sign-in didn't finish…") and re-enables the button. The site fix itself is a Really Simple Security setting (two-factor off for the Subscriber role), since a passkey with user verification is already two factors.

### Tests
- JS (`login.test.mjs`): an HTML answer from `login/verify` and a JSON answer without `success` both show the message and do not redirect (both fail on 1.8.2). The happy-path mock now sends `success: true`. `PasskeyRestFlowTest` asserts `login/verify` returns `success: true`.

## [1.8.2] - 2026-10-27

### Fixed
- **Emailed password reset links landed on the cached request form.** The link (`/password-reset/?key=…&login=…`) stores the key in a cookie and redirects to the bare page, so the key stays out of the address bar. The cookie was named `rtpk-resetpass-<hash>`, and Cloudflare APO only bypasses its cache for cookies starting with `wp-`, `wordpress`, `comment_` or `woocommerce_`. So the redirect was answered from the edge with the cached "Reset your password" form, and every reset link on riviantrackr.com looked broken. Confirmed against the live site: the bare page with the old cookie was a cache `HIT`, and the same request with a `wp-` cookie went to the origin (`DYNAMIC`). `PasswordResetPage::cookie_name()` is now `wp-rtpk-resetpass-<hash>`, like core's own `wp-resetpass-<hash>`. A reset link opened before the update needs to be opened again.

### Tests
- `PasswordResetPageTest`: the new cookie name, and that it starts with `wp-` so page caches step aside.

## [1.8.1] - 2026-10-26

### Fixed
- **Double gap under the comment form card.** Blocksy lays out `#commentform` as a grid with a 1.5em row gap, so the card's own 20px bottom margin stacked on top of it and left about twice the space below the card as above it. `.comment-form > .rtpk-comment-cta` now has no bottom margin: the grid gap spaces it on themes like Blocksy, and the notes paragraph's top margin does on classic ones. The members-only card, which core prints outside the form, keeps its margin.

### Changed
- **Shorter card copy.** "Comment under your own name and photo, skip the fields below, and sign in with Face ID or Touch ID instead of a password." replaces the three-line description, so the card no longer outweighs the form it introduces.

### Tests
- `CommentPromptTest` checks the new description.

## [1.8.0] - 2026-10-26

### Added
- **Comment form card.** New `CommentPrompt` class hooks core's `comment_form()`, so it works with any theme that uses it. Signed-out visitors get a "Join the conversation" card at `comment_form_top` (inside the form, above the notes and fields) with **Create a free account** and **Sign in**. When "Users must be registered and logged in to comment" is on, `comment_form_defaults` swaps the card ("Sign in to comment") in for `must_log_in`. Sign in is `wp_login_url()` with the post's permalink plus `#respond`, so the login router carries it to the sign-in page and members land back on the form. Create a free account is the join page with the same `redirect_to` while open signup is on, else core registration when "Anyone can register" is on, else left out (Sign in becomes the gold button). Members see the plain form. New `assets/passkeys-comments.css` (the garage card's layout, `rtpk-comment-cta`), enqueued in the head on singular posts with open comments for signed-out visitors. New setting **Invite commenters to sign in or join** (`comment_prompt`, on by default) under Pages. Filters `riviantrackr_passkeys_comment_prompt` (`$html, $post_id, $required`; `''` hides it) and `riviantrackr_passkeys_comment_prompt_theme` (`'dark'` or `'light'`).
- **Signups come back to where they started.** `POST signup/request` takes `redirect_to`. `SignupService::return_url()` keeps it only when `wp_validate_redirect()` says it stays on this site and it is at most 2,000 characters, and it is stored on the pending row (new `redirect_to` column, DB version 3), never in the email. After the link is clicked, `SignupService::continue_url_for( $row )` checks it again and hands it to passkey setup as its continue URL, falling back to the continue setting. The "already has an account" path uses it too. `passkeys-signup.js` reads `redirect_to` from the address bar, not the markup, since a full-page cache can serve the join page rendered for someone else, and adds it to "Already a member? Sign in". On the sign-in page, `LoginPage::join_link()` carries the page's own `redirect_to` to "Create an account" unless it leads to passkey setup. A signed-in visitor on the join page gets a Continue link to `redirect_to` when there is one.

### Changed
- `Installer::is_current()` reports whether the tables match `RTPK_DB_VERSION`. `PendingSignupStore::insert()` writes `redirect_to` only once the table has the column, since `maybe_upgrade()` runs on `admin_init`, and a signup sent between the plugin update and the next admin page load goes ahead without its return address instead of failing.

### Tests
- `CommentPromptTest`: join links (join page with the return address, core registration, nobody can join), the card's buttons and order, the no-join and members-only variants, escaping, the setting's default and sanitizing. `SignupServiceTest`: the return address is stored and used after setup but not mailed, off-site, protocol-relative, `javascript:` and oversized addresses are dropped, old rows without the column. `LoginPageTest`: the join link carries `redirect_to` except toward passkey setup. `CommentPromptIntegrationTest` (real WordPress, through `comment_form()`): the card above the fields with both return links and the stylesheet enqueued, nothing for members, the members-only replacement shown once, Sign in only without a join page, the per-post filter, nothing registered with the setting off. `SignupFlowIntegrationTest`: a signup with `redirect_to` stores it in the new column, keeps it out of the email and ends at the setup page with the post as its continue URL, and an off-site one is ignored. JS (`signup.test.mjs`): `redirect_to` from the address bar is posted and added to the sign-in link, and an off-site one is dropped.

## [1.7.1] - 2026-10-21

### Fixed
- **Signups failed on cached join pages with "That was quick…".** The form's signed timestamp (`ts`/`sig`) was only ever printed into the page HTML, so a full-page cache (Cloudflare APO here, serving `/register/` with an age of about 64 hours) handed every visitor a token past the 12-hour `FORM_TOKEN_MAX_AGE`, and reloading served the same stale copy. New public route `GET signup/token` returns a fresh token with `Cache-Control: no-store`; `passkeys-signup.js` fetches it on load and waits for it before posting, keeping the rendered token if the call fails. A submit that still comes back expired (a tab left open past 12 hours) fetches another token and retries once with the same Turnstile answer, which the server has not spent yet because it checks the form token first.
- **The error now says what happened.** `SignupService::form_token_problem()` reports `invalid`, `early` or `stale` (`verify_form_token()` wraps it). Too soon keeps `rtpk_signup_form` with "That was quick. Please wait a moment and try again."; forged, missing or stale tokens return `rtpk_signup_form_expired` with "This page has expired. Please reload it and try again."

### Tests
- `SignupServiceTest`: the new error codes and messages, `form_token_problem()` for each case. `SignupFlowIntegrationTest`: the token route (fresh, signed, `no-store`, 403 while signups are off) and a three-day-old token reported as expired. JS (`signup.test.mjs`): the fresh token replaces the rendered one, an expired token is refreshed and retried once with the same Turnstile answer, a second expiry shows the message instead of looping, a too-quick submit is not retried.

## [1.7.0] - 2026-10-19

### Added
- **My Garage.** Members keep the Rivians they drive on their account so the other RivianTrackr plugins can show what applies to them. New `Vehicles` class holds the shared vocabulary: models `r1t`, `r1s`, `r2` with their label (`R1T`, `R1S`, `R2`, as the Tire Guide's reviews and wheels write them), Software Updates platform (`r1`, `r2`, whose `gen1`/`gen2` slugs are reused as-is), Tire Guide filter group (`R1`, `R2`) and generations by model year (R1 `gen1` 2022–2024 and `gen2` 2025+, R2 `gen1` 2026+), extendable through `riviantrackr_garage_models` (R3 once it ships; malformed entries are dropped). Pickers offer years from a model's first to next year. New `Garage` class stores up to five vehicles in `riviantrackr_passkeys_garage` user meta: model, model year, generation (taken from the year when not chosen), an optional nickname and up to four wheel sets, each a Tire Guide wheel with one of its sizes or any wheel with the tire size typed in (metric, LT, Z-rated and flotation sizes, normalized), plus a label like "Winter". One vehicle is the default: the first one, or whichever is picked; removing it hands the default to the next. `Garage::for_user()` describes each vehicle with every plugin's vocabulary, its wheel sets and every tire size it wears; wheels from the guide are read fresh, so renames follow and a dropped size falls back to stock.
- **Garage tab** on the account page, after Profile: the list of vehicles (nickname or year and model, generation, a chip per wheel set with aftermarket ones outlined in violet, a Default badge, **Make default**, **Edit**, **Remove**) and a form with model, model year, generation (set from the year, changeable), nickname and wheel rows (factory wheels, then aftermarket, then "Another wheel" with tire size and name fields; up to four). An empty garage opens the form straight away. Field errors land on the right row (`wheels.1.size`). The Overview shows a Vehicles count, a "Your garage" quick link and, while the garage is empty, an **Add your Rivian** card. Selects on the account page get a drawn chevron.
- **Reading the garage from other plugins.** `apply_filters( 'riviantrackr_garage', null, $user_id )` returns the garage (or `null` when this plugin is inactive, an empty garage when signed out); `riviantrackr_garage_updated` fires after every change. Every front-end page gets `window.riviantrackrGarage` in the head (script handle `riviantrackr-garage`): `signedIn`, `vehicles`, `defaultId`, `garageUrl`, `joinUrl`, `signInUrl`, `maxVehicles`; the same for every visitor who is signed out, so cached pages stay correct. `riviantrackr_passkeys_garage_script` turns it off. The account page updates it and fires `riviantrackr:garage` on `document` after each change.
- **`[riviantrackr_garage_cta theme="dark|light"]`**: "Save your Rivian" with **Create a free account** (the join page, or core registration when open) and **Sign in** for visitors who are signed out; "Add your Rivian" linking to the Garage tab for members with an empty garage; nothing once a vehicle is saved. New `assets/passkeys-garage.css`, loaded only where the card renders. The signed-out account page adds "New here? Create a free account" when a join page is set.
- REST routes `GET account/garage`, `POST account/garage/vehicles`, `POST|DELETE account/garage/vehicles/{id}` and `POST account/garage/default` (writes 30/min per user; 409 when the garage is full).
- `TireGuide::wheels()` reads the guide's wheels (`RTG_Database::get_all_wheels()`, or `wp_rtg_wheels` on builds without it) as id, name, sizes (stock first), vehicles and whether it is aftermarket.
- Personal-data exporter and eraser for the garage, so "Request my data" includes it and erasure requests remove it.

### Changed
- The default tab list is `overview`, `profile`, `garage`, `security`, … The tabs filter contract is unchanged.
- Uninstall also removes the garage meta.
- `TireGuide` keeps its table checks in a static property with `forget_tables()`, so tests can look again.
- `.phpcs.xml` accepts the shared `riviantrackr_garage` hook prefix.

### Fixed
- The Profile tab's photo card sat flush against the Display name field; it now has the same gap as the other cards.

### Tests
- `VehiclesTest`: the built-in models and their slugs, generation by year, year ranges (open and retired), labels, the models filter and what it drops, the picker catalog. `GarageTest`: wheel normalization, validation (generation from the year or kept, model and year limits, nickname, guide wheels with stock or alternate sizes, typed sizes, blank rows, per-row errors, aftermarket wheels for another model, the four-set cap), tire sizes, add/update/remove/default, the five-vehicle cap, the updated action, tidying stored data, fresh guide wheels and fallbacks, the filter, the page data, the call-to-action states, privacy export and erase. `TireGuideTest`: wheels from the table fallback. `AccountPageTest`: the garage tab id. `GarageIntegrationTest` (real WordPress): sign-in required, add/edit/default/remove through REST, field errors, the filter, the printed script, the exporter and account deletion. JS (`garage.test.mjs`): the empty garage opens the form, years and generations follow model and year, wheel options follow the model, size picks and typed sizes, saving posts every wheel set and redraws (nudge, count, page-wide garage, event), server errors per row, the wheel row cap, editing, make default, remove, a full garage.

## [1.6.0] - 2026-10-19

### Added
- **Profile photos.** The account page's Profile tab opens with a **Your photo** card: the current avatar, **Upload a photo** (JPG, PNG, GIF or WebP, 2 MB by default via the new `riviantrackr_passkeys_avatar_max_bytes` filter, never below 100 KB) and **Remove photo**. New `Avatars` class: uploads are checked server-side (upload error, size, real MIME through `wp_check_filetype_and_ext()`, at least 64px each way), cropped to a centred square of at most 512px with the image editor (the editor's output path is used, since PHP temp names have no extension), stored through `media_handle_sideload()` as a private attachment owned by the member (members need no `upload_files`; the checks stand in for it), and pointed at by `riviantrackr_passkeys_avatar` user meta. `pre_get_avatar_data` serves the photo for every shape `get_avatar()` accepts (ID, email, `WP_User`, `WP_Post`, `WP_Comment`), so it shows in the account header, comments, author boxes and wp-admin; everyone else keeps Gravatar. A new upload deletes the previous attachment, Remove deletes it and falls back to Gravatar, and deleting the account takes it along with the member's other posts. New routes `POST account/avatar` (multipart field `avatar`, 10/hour per user) and `DELETE account/avatar`; `riviantrackr_passkeys_avatar_updated` action. The account script validates size and type before uploading, posts multipart with the REST nonce and swaps every avatar image on the page.

### Changed
- Uninstall also removes the avatar pointer meta (uploaded photos stay in the media library).

### Tests
- `AvatarsTest`: user resolution for every `get_avatar()` input, the filter's square/full fallback, validation of missing, failed, oversized, non-image, mislabelled and tiny uploads, the size filter's floor. `AvatarIntegrationTest` (real WordPress): a 640×480 sample becomes a 480×480 private attachment served by `get_avatar_url()` by ID, email and comment; a 1920×1080 replacement is cropped and scaled to 512×512 and the old attachment deleted; text files, mislabelled images, tiny images and signed-out requests are refused; removal returns to Gravatar; deleting the account deletes the photo. JS: local size/type checks, the multipart upload swapping every avatar image, and confirm-gated removal.

## [1.5.0] - 2026-10-19

### Added
- **Passkey setup page.** New `[riviantrackr_passkey_setup theme="dark|light"]` shortcode renders the one-tap setup screen (pitch, benefits, embedded manager with a single Create button, done panel with Continue, Skip) in the sign-in page's card; signed-out visitors get a Sign in button that brings them back. **Settings → Passkeys → Pages: Passkey setup page.** Once chosen, `InviteService::setup_url()` points at it, so the invitation and signup landing URLs and the sign-in page's "set up your passkey" hint end there, and `wp-login.php?action=passkey-setup` forwards signed-in visitors to it after checking its token. `SetupPage::leads_to_setup()` takes the page URL (paths and plain permalinks). New `assets/passkeys-setup-page.css`.
- **Expired signup links land on the join page.** With a join page chosen, `wp-login.php?action=passkey-signup` sends expired, used and failed tokens to it with `?rtpk_signup=expired|failed`; `[riviantrackr_signup]` shows the notice above the form with a "Send me a new link" button (`SignupPage::notice()`). Without a join page the wp-login.php page stays.
- **Branded emails** (`BrandedEmails`): the password reset email (`retrieve_password_notification_email`, with the very link core builds so the router can route it, the link lifetime and requesting IP), the new-member welcome (`wp_new_user_notification_email`, set-password link lifted from core's text), the admin's new-member notice (`wp_new_user_notification_email_admin`) and the account page's email-change confirmation (new `riviantrackr_passkeys_email_change_mail` filter) now use the invitation template, logo, palette and from address. `riviantrackr_passkeys_brand_core_emails` filter (default true) turns it off.
- **Set a password.** Accounts created by open signup are flagged (`riviantrackr_passkeys_no_password` user meta, `AccountService::mark_no_password()`, cleared by the core `wp_set_password` action) and the Security tab shows a **Set a password** card that emails the reset link instead of the change form that demanded a current password they never had. The change form gains **Forgot your current password? Email me a reset link**. New `POST account/password/link` route (3/hour per user).
- **Email change completes on the account page.** The confirmation link points at the account page when one is set (`AccountService::confirm_email_url()`); `AccountPage::maybe_confirm_email()` applies the change like `user-edit.php` (`AccountService::confirm_email_change()`, hash compared with `hash_equals`, a wrong hash leaves the pending change alone), signed-out visitors are sent to sign in and brought back, and the Profile tab shows "Your email address has been updated" or an invalid-link notice (`?rtpk_email=changed|invalid`).
- **Your data tab** on the account page: **Request my data** files a confirmed core export request (`AccountService::privacy_request()`, 409 when one is open); **Delete your account** needs the username typed and either deletes immediately (`AccountService::delete_account()`: `wp_delete_user()`, passkeys dropped through `deleted_user`, `riviantrackr_passkeys_account_deleting` action, sign-out, redirect home) for members without `edit_posts`/`delete_users`/`manage_options`, or files a confirmed erasure request for everyone else (`AccountService::deletion_mode()`). New routes `POST account/data/export` and `DELETE account` (`confirm`). New setting **Let members delete their own account** (default on). The default tab list ends with `data`; the tabs filter contract is unchanged.
- **Scheduled cleanup.** A daily WP-Cron event (`Installer::PURGE_EVENT`, `riviantrackr_passkeys_purge_signups`) runs `PendingSignupStore::purge_expired()`; scheduled on activation and by `maybe_upgrade()` for sites that upgraded, cleared on deactivation (new `register_deactivation_hook`) and uninstall.
- **More authenticator names.** `Helpers::authenticator_names()` adds Proton Pass, KeePassXC, Chrome (Chromium platform authenticator), YubiKey 5 FIPS variants and the Security Key by Yubico models, and is filterable through `riviantrackr_passkeys_authenticator_names` (keys lower-cased, empty labels dropped). The default name at registration and the provider badge already used this map.
- **Integration test suite** (`tests/integration`, `phpunit.integration.xml`, `bin/install-wp-tests.sh`, own `composer.json` with PHPUnit 9 and the Yoast polyfills) running the plugin inside WordPress's PHPUnit test library: REST registration and login with the software authenticator (replay and wrong-origin rejection, rename/remove), wp-login.php routing against real pages and permalinks, the password reset flow from branded email to new password (mismatch, bad nonce, spent key, request form, the per-IP limit through `retrieve_password()`), account routes (password link, export request, deletion for members and editors, email-change confirmation), open signup end to end and the installer's tables and cron. CI runs it on the latest WordPress with PHP 8.2 and 8.4 against a MariaDB service; `WP_FROM_GITHUB=true` installs core and the library from a shallow `wordpress-develop` clone where wordpress.org is unreachable.
- **JS tests** for the browser scripts through jsdom (`tests/js/dom.mjs` harness): login (block relocation, unsupported and insecure contexts, the options → get → verify flow with `redirect_to` and remember, cancellation, REST errors, conditional UI), signup (validation, Turnstile gate, sent panel and reset, server errors), manager (unsupported, register flow with provider badge and device label, setup done panel, duplicate authenticator, confirm-gated removal, inline rename with Escape) and account (tabs by hash, click, quick link and arrow keys; profile save and field errors; password change; reset link; sign-out-others; export; username-gated deletion and the erasure-request outcome).

### Changed
- **The reset rate limit now lives inside `retrieve_password()`** (`PasswordResetPage::guard_lostpassword()` on `lostpassword_post`), so posting to `wp-login.php?action=lostpassword` or any other plugin's form counts against the same 5 per hour per IP; the page maps the resulting `rtpk_rate_limited` error to its "too many requests" notice. Core's `invalid_email` (an email that matches no account) now reads as "sent" like `invalidcombo`, so the page never reveals who is registered; the "valid email" notice is gone.
- `PasswordResetPage::request()` no longer takes an IP. `AccountRest` takes `Settings` as an optional second constructor argument; `SignupPage` takes `Settings` as a third.
- Settings copy for the Pages section, the redirect and branding toggles mentions the setup page and the new deletion toggle.
- CI runs on pushes to every branch, not only `main` and `develop`.

### Fixed
- Uninstall left the invitation token and invited-at user meta behind; it now removes them (and the new password flag) with the user handles, and clears the purge event.
- `PasswordResetPage` no longer tries to set its cookie once headers are sent.

### Tests
- `AccountServiceTest`: the no-password flag and the `wp_set_password` hook, the password link, the confirmation URL with and without an account page, confirming with the right and wrong hash, deletion mode by role and setting, privacy requests (confirmed, not duplicated), account deletion. `AccountPageTest`: the `data` tab and the email notices. `BrandedEmailsTest`: every branded email, the core reset link, From headers (line breaks stripped, invalid addresses ignored), the disable filter, link extraction. `PasswordResetPageTest`: the guard limits per IP and blocks the email. `InviteServiceTest`: `setup_url()` prefers the setup page. `LoginPageTest`: the setup hint for the page URL, `leads_to_setup()` cases, join-page notices. `LoginRouterTest`/`SettingsTest`: the new page and toggle round-trips. `HelpersTest`: new AAGUIDs and the filter. `SignupServiceTest`: new accounts are flagged.

## [1.4.0] - 2026-10-18

### Added
- **Password reset page.** New `[riviantrackr_password_reset theme="dark|light"]` shortcode renders the reset flow in the sign-in page's "ink & brass" card, as plain forms that post back to the page (no JavaScript): **Reset your password** (username or email, "Send reset link") calls `retrieve_password()` so the standard WordPress email and its hooks apply, and always answers "Check your inbox" so nothing reveals who is registered (empty input, a malformed address, an account with reset disabled and a mail failure show an inline error; 5 emails per hour per IP, `RTPK_RESET_RATE_LIMIT`). **Choose a new password** is reached from the emailed link: like wp-login.php the key is moved from the URL into a page-scoped cookie before anything renders, the password is asked twice (at least 8 characters, no backslash), `check_password_reset_key()`, `validate_password_reset` and `reset_password()` do the work, and "Password updated" offers a **Sign in** button. An expired or spent key shows a notice above the request form; signed-in visitors are pointed at the account page. Every outcome is a redirect back with `?rtpk_reset=<code>`.
- **Settings → Passkeys → Pages: Password reset page** (published page only). With **Send wp-login.php visitors to these pages** on, `wp_lostpassword_url()` (every "Lost your password?" link) points at it keeping `redirect_to`, and GET requests for `wp-login.php?action=lostpassword|retrievepassword|rp|resetpass` are redirected there: the emailed link's `key` and `login` ride along, `redirect_to` is kept, and wp-login.php's `error=expiredkey|invalidkey` bounce becomes the page's expired notice. The toggle now takes effect with a reset page alone, and its missing-page warning only fires when neither a sign-in nor a reset page is chosen. `LoginRouter::resolve()` takes the reset page as a seventh argument; `LoginRouter::RESET_ACTIONS` and `reset_page_link()` are new.
- New stylesheet `assets/passkeys-reset-page.css` (same palette and controls as the sign-in page).

### Changed
- Settings copy: the Pages intro lists the reset shortcode, and the redirect and branding toggles say that password reset only stays on wp-login.php while no reset page is chosen.

### Tests
- `PasswordResetPageTest`: screen selection, every notice code, the `retrieve_password()` result mapping (an unknown account reads as sent), the new-password rules, the request's rate limit and the cookie name. `LoginRouterTest`: the four reset actions route to the reset page (GET only, signed-out only, with or without a sign-in page), `key`/`login`/`redirect_to` pass-through, the expired-key bounce, the `lostpassword_url` filter, and `Settings` accepting a reset page alone.

## [1.3.0] - 2026-10-18

### Changed
- **Favorites are now the tire guide's saved tires.** The account page's Favorites tab read the tire guide's retired `wp_rtg_favorites` table (the guide dropped favorites in 1.90.0 and stopped creating the table), so on a fresh site the tab never appeared, and on an older site it showed a stale list the guide's heart never wrote to. The tab is now **Saved tires**, fed by what the guide's heart saves (`wp_rtg_saved_tires`, tire guide 2.14.0+): `TireGuide::supports_favorites()` detects `RTG_Database::get_saved_tires()` or the table, `favorites()` returns each saved tire with today's price, `price_at_save`, a whole-dollar `price_move` (the guide's rule: 0 when either price is unknown) and `saved_at`, `favorite_count()` uses `get_saved_count()`, `remove_favorite()` calls `unsave_tire()`, and `saved_tires_url()` points at the guide's saved tires page (`RTG_Saved_Tires::url()`, or the `saved_tires_slug` setting). The tab lists size, "$289 today", "Saved Oct 3" and a green "▼ $12 since you saved it" (or a rise), links to the guide's page to compare, and its empty state says where the heart is. The overview stat, quick link, confirm prompt, REST messages, settings description, invitation email ("Save tires and leave or edit your tire reviews") and docs follow. The tab id, the `riviantrackr_passkeys_account_tabs` filter contract and the `DELETE account/favorites/{tire_id}` route are unchanged.

### Tests
- `TireGuideTest`: the fallback reads `wp_rtg_saved_tires` joined to the tires table, carries the price movement, counts the list, removes a row, and points at the saved tires page from the slug setting. `InviteServiceTest` follows the new perk line.

## [1.2.2] - 2026-10-18

### Fixed
- **The Reviews tab's Edit button went nowhere useful.** It linked to the tire page, which has no review form, so it read as a button that does nothing. It now opens the tire guide's review page with the member's review loaded for editing: `TireGuide::review_edit_url()` asks `RTG_Tire_Review::url( $tire_id, true )` on tire guide 2.14.1 or later and assembles the same `/{tire_review_slug}/?tire={id}&edit=1` URL itself on older builds, where the page simply preselects the tire. Each row from `TireGuide::reviews()` carries it as `edit_url`, and the tab's description says what Edit and Delete do.

### Tests
- `TireGuideTest`: the edit URL carries the tire and the edit flag, honors the slug setting, rides on every review row, and is empty without a tire. The bootstrap gains a `sanitize_title()` stub.

## [1.2.1] - 2026-10-18

### Fixed
- **Fatal error on the account page with an older Rivian Tire Guide build** (`Call to undefined method RTG_Database::get_user_favorites()`), which also broke the block editor's preload when editing the page. The tire guide bridge now feature-detects every `RTG_Database` helper (`get_user_reviews`, `delete_user_rating`, `get_user_favorites`, `remove_favorite`, `get_tire`) and falls back to the `wp_rtg_ratings`, `wp_rtg_favorites` and `wp_rtg_tires` tables when a helper is missing. The Reviews and Favorites tabs, their overview counts and their REST routes are now enabled independently (`TireGuide::supports_reviews()` / `supports_favorites()`): a tab is hidden only when neither the helper nor the table exists. `AccountPage::default_tab_ids()` takes the two flags separately.

## [1.2.0] - 2026-10-18

### Added
- **Member account page.** New `[riviantrackr_account theme="dark|light"]` shortcode renders a tabbed "My Account" page in the dark "ink & brass" theme (left tab rail on desktop, stacked list under 600px, no icon-font dependency): **Overview** (avatar, name, email, member since, passkey/review/favorite/comment counts, quick links), **Profile** (display name, first/last name, email, website, bio; an email change stores WordPress's `_new_email` meta and emails the standard confirmation link, so it completes exactly like the profile screen and can be cancelled from the page), **Security** (the passkey manager, a change-password form that requires the current password and keeps this browser signed in while signing out every other device, and a "Sign out other devices" button), **Reviews** and **Favorites** (only while the Rivian Tire Guide is active: the member's approved and pending tire reviews with stars, status badge, excerpt, Edit link to the tire page and Delete; favorite tires with View and Remove) and **Comments** (recent approved comments with post links). Signed-out visitors get a sign-in link.
- **Tabs filter.** `riviantrackr_passkeys_account_tabs` lets other plugins add, remove or reorder sections (`id`, `label`, optional inline-SVG `icon`, `render` callable receiving the `WP_User` and a context array). Invalid entries are dropped, ids are slugified and de-duplicated.
- **REST routes** under `riviantrackr-passkeys/v1` (logged in, cookie nonce): `POST account/profile`, `POST account/email/cancel`, `POST account/password` (5/min per user), `POST account/sessions/others`, `DELETE account/reviews/{tire_id}`, `DELETE account/favorites/{tire_id}`. Field-level validation errors come back in `data.fields` and are shown inline.
- **Settings → Passkeys → Pages: Account page** (published page only). When set, members without `edit_posts` land on it after any login (password, passkey, invitation, signup) instead of the dashboard, both through the core `login_redirect` filter and the passkey REST login's redirect resolver (shared `AccountRedirect::target()` rule: an explicit front-end `redirect_to` is honoured, anything pointing at wp-admin goes to the account page); it becomes the default destination after passkey setup and after signup when those fields are blank. New toggles **Hide the admin bar for members without editing rights** (on by default, only while an account page is set) and **Add an "Account" link to the main menu** (off by default; appends to the theme's first registered menu location for signed-in members).
- **Hooks:** `riviantrackr_passkeys_profile_updated` (`$user, $data`) and `riviantrackr_passkeys_password_changed` (`$user`) actions.
- `rtpkCore.request()` now exposes the REST error's `data` on the thrown error (`err.data`), so callers can read field-level errors.

## [1.1.1] - 2026-10-16

### Fixed
- **Passkey invitations never sent: "This send job has expired. Start again."** The batch job ID was generated with `wp_generate_password()` (mixed case) but every follow-up request ran it through `sanitize_key()` (lowercase), so the job transient was never found. Job IDs are now lowercase hex.

## [1.1.0] - 2026-10-15

### Added
- **Custom login pages.** New `[riviantrackr_login theme="dark|light" redirect=""]` shortcode renders `wp_login_form()` in the plugin's card: passkey button first, "or", username, password, "Keep me signed in", "Sign in", "Lost your password?" and (while signups are allowed and a join page is set) "Create an account". It shows messages for `?login=failed`, `?login=empty`, `?loggedout=true`, `?checkemail=confirm`, `?rtpk_invite=expired` and `?rtpk_signup=exists`, the "sign in once with your password" hint when `redirect_to` leads to passkey setup, and "You're signed in as …" with a Continue link for signed-in visitors.
- **Settings → Passkeys → Pages:** pick a **Sign-in page** and a **Join page** (published pages only), **Send wp-login.php visitors to these pages** and **Brand the remaining wp-login.php screens**.
- **wp-login.php routing** (`LoginRouter`, when the redirect toggle is on and a sign-in page is set): `login_url` points at the sign-in page (keeping `redirect_to`; forced reauth stays on wp-login.php), `register_url` at the join page; GET requests for the login or register screen are redirected with `redirect_to`, `login`, `loggedout`, `checkemail`, `rtpk_invite` and `rtpk_signup` carried over; `wp_login_failed` and empty-credential `authenticate` results send the visitor back with `?login=failed|empty`. POST requests, `interim-login`, `reauth`, signed-in visitors and the `postpass`, `logout`, `lostpassword`, `retrievepassword`, `resetpass`, `rp`, `confirmaction`, `passkey-setup` and `passkey-signup` actions are never redirected. The decision is a pure `LoginRouter::resolve()` covered by tests.
- **wp-login.php skin** (`LoginBranding`, `assets/passkeys-wp-login.css`): dark `#121418` page, `#16191e` card, `#3a3e45` inputs and borders, warm-neutral text, gold `#fba919` primary with `#15130e` text, gold links and checkbox; the WordPress logo is replaced by the invitations logo → theme custom logo → site icon → site name, and the header links to the home page. `passkeys-setup.css` gains a `body.rtpk-branded` variant so the passkey setup and signup landing pages (and the manager/signup form embedded in them) match.

- **Open signup without "Anyone can register".** New `[riviantrackr_signup]` shortcode (dark "ink & brass" by default, `theme="light"`) with email and optional name. Requests go to `POST riviantrackr-passkeys/v1/signup/request`; **no WordPress user is created** until the visitor clicks the emailed link. Pending requests live in a new `wp_riviantrackr_pending_signups` table (SHA-256 of a 32-byte single-use token, hashed IP, configurable expiry, default 24 hours) and are purged as they expire.
- **Spam defences on signup:** hidden honeypot field, signed minimum-time check (3 s), 5 requests/hour per IP and 3/hour per address, a built-in list of ~170 disposable-email domains (subdomains included) plus an admin-editable list, and optional Cloudflare Turnstile (site/secret keys; verified server-side via `siteverify`, skipped when the keys are blank). The response is always "check your inbox"; an address that already has an account gets a sign-in reminder instead of a signup link, so nothing reveals who is registered.
- **Verification landing page** at `wp-login.php?action=passkey-signup&token=…`: creates the user (role from settings, never Administrator; random password; username derived from the email's local part and de-duplicated), fires `user_register`, signs the member in and redirects to the existing passkey setup page with the configured continue URL. Expired or used tokens show a friendly page with a "send me a new link" form.
- **Settings → Passkeys → Open signup:** allow toggle with pending-link count, role, link expiry, continue URL, Turnstile keys, extra blocked domains, verification email subject/message, admin notification toggle.
- **Hooks:** `riviantrackr_passkeys_signup_allowed` filter (`$allowed, $email, $input`), `riviantrackr_passkeys_signup_email` and `riviantrackr_passkeys_blocked_domains` filters; `riviantrackr_passkeys_signup_requested`, `_signup_verified` and `_signup_login` actions. Constants `RTPK_SIGNUP_IP_RATE_LIMIT`, `RTPK_SIGNUP_EMAIL_RATE_LIMIT`, `RTPK_SIGNUP_MIN_SECONDS`.
- **Passkey invitations.** New **Users → Passkey invitations** screen: see how many members have a passkey, filter by role and previous invitations, edit the email (plain text with `{name}`, `{site}`, `{link}`, `{expires}`, `{login_url}` placeholders, wrapped in a branded HTML template), send yourself a test, then send in batches of 20 with a live progress log. Only members without a passkey are ever emailed.
- **Users list integration.** A "Passkeys" column (count, or "Invited N ago"), a "Send passkey invite" row action, and a "Send passkey invitation" bulk action.
- **One-tap setup page** at `wp-login.php?action=passkey-setup`: a focused screen with the pitch, a single "Create a passkey" button, a "Continue" button on success and "Skip for now". Invitation links carry a single-use token (SHA-256 hash stored in user meta, expiry configurable, default 7 days). With "Link signs the member in" enabled (default), a valid token sets the auth cookie and opens setup directly — the same trust level as a password-reset email; otherwise, or once the token is spent, the normal login form shows a hint and redirects to setup after sign-in.
- **Hooks:** `riviantrackr_passkeys_invite_email` filter; `riviantrackr_passkeys_invite_sent` and `riviantrackr_passkeys_invite_login` actions.
- Settings → Passkeys links to the invitations screen.
- **Email branding.** The invitation is rendered in the site's dark "ink & brass" palette (deep `#121418` background, `#16191e` card, warm-neutral text, gold button with dark text) or a light variant, with your logo in the header (media-library picker; defaults to the theme's custom logo, then the site icon, then the site name). A **Preview** button renders the current draft inline, and **From name / From email** apply to invitation emails only (an SMTP plugin that forces a from address still wins).
- **Bulleted lists in the email.** Lines starting with `*` or `-` render as a gold-bulleted list; the default message now lists what signing in unlocks (commenting, tire favourites and reviews, new-article notifications).
- **Asset cache-busting.** Scripts and styles are now versioned with the file's modification time, so every deploy refreshes browser caches without a version bump.

### Changed
- Invitation, setup and signup links are built from `site_url( 'wp-login.php' )` instead of `wp_login_url()`, so they keep pointing at wp-login.php when `login_url` is filtered. `SetupPage::expired_hint()`, `SetupPage::setup_hint()` and `SignupPage::exists_hint()` expose the hint copy shared with the sign-in page.
- `ProfileManager::markup()` is now public and accepts title/description/button/setup overrides so other screens can embed the manager.
- `InviteService::render_branded()` and `InviteService::deliver()` expose the branded email template and from-address handling so other emails (signup verification) share them. Database schema version is now 2.
- Uninstall also removes the pending-signups table and the invitation/signup option rows (unless "Keep passkeys when the plugin is deleted" is on).

## [1.0.1] - 2026-10-15

### Changed
- **Passkey button now leads the login form.** On `wp-login.php` and forms built with `wp_login_form()`, the "Sign in with a passkey" block is inserted at the top of the form with an "or" divider beneath it, and the username/password fields follow, so the passwordless path is the primary action. Previously the block was appended after the floated Log In row, which left the divider sitting beside the submit button.
- **Button restyled as a filled brand-gold primary** (`#fba919` with dark text) on both the light `wp-login.php` page and dark front-end forms; `.is-dark` now only adjusts the divider and status-message colours. The shortcode `[riviantrackr_passkey_login]` renders the same button.

### Fixed
- **CI: PHPCS job failed on a clean codebase.** The progress output printed before the checkstyle XML broke the `cs2pr` annotator; `phpcs` now runs with `-q` in the workflow.

## [1.0.0] - 2026-10-15

### Added
- **Passkey (WebAuthn / FIDO2) sign-in.** "Sign in with a passkey" on `wp-login.php` and `wp_login_form()` forms, plus browser autofill (conditional UI) so saved passkeys appear in the username field. Successful logins set the normal auth cookie and fire `wp_login`.
- **Self-service passkey manager** on the WordPress profile screen (add, rename, remove) and via the `[riviantrackr_passkeys]` shortcode for front-end account pages (dark "ink & brass" theme, `theme="light"` available). Administrators can remove passkeys from other users' profiles.
- **Settings → Passkeys** screen: relying party name and ID, user-verification policy (preferred/required), additional allowed origins, prompt timeout, login button and autofill toggles, keep-data-on-uninstall.
- **REST API** under `riviantrackr-passkeys/v1`: `register/options`, `register/verify`, `login/options`, `login/verify`, `credentials`, `credentials/{id}` (rename, delete).
- **Security model:** single-use challenges that expire after five minutes, exact-origin matching on `clientDataJSON.origin` ahead of the library's suffix check, signature-counter regression detection for cloned authenticators, per-IP rate limits on login endpoints and per-user on registration, opaque 32-byte user handles, and a cap of 10 passkeys per account.
- **Hooks:** `riviantrackr_passkeys_pre_login` (deny with `false` or `WP_Error`), `riviantrackr_passkeys_allowed_origins`, `riviantrackr_passkeys_client_ip`; actions `riviantrackr_passkeys_registered`, `_login`, `_deleted`, `_counter_mismatch`.
- **Bundled `lbuchs/webauthn` v2.2** (MIT) under `lib/`, autoloaded by the plugin; no Composer required on the server.
- **Tooling:** PHPUnit suite with a software P-256 authenticator that drives real registration and assertion verification, `node:test` JS tests, PHPCS (WordPress standard), esbuild minification, and GitHub Actions CI on PHP 8.1–8.4.

[Unreleased]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.6.0...HEAD
[1.6.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.2.2...v1.3.0
[1.2.2]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/RivianTrackr/riviantrackr-passkeys/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/RivianTrackr/riviantrackr-passkeys/releases/tag/v1.0.0
