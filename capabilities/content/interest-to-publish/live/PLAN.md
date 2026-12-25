# Event photos on the live site: the plan (#94, #71)

Prepared 25 Dec 2026, not deployed. It goes on live only after Gaurav has reviewed staging and says yes to this version.

Same code on staging and live (12-factor config parity). What differs is settings only, listed below. Putting photos live is a
config change, plus the files the first time.

## What it needs first

- The approvals engine 0.7.0 on live. That comes with offer a class (`experiments/approvals/live/PLAN.md`). Photos go after it,
  never before.
- The engine's committee and voting rule. They belong to the engine (offers thread), not to photos: on live the committee is
  Gaurav's account alone, so his vote decides. When the engine reads approvers and the voting rule from the committee sheet,
  photos follow it with no change here.

## What is added, and nothing else

| Added | What it does | Taken off by |
|---|---|---|
| `mu-plugins/wpcg-event-photos.php` and its folder, 0.4.0 | upload, review, gallery, take-down, at `/app/photos/...` | the rollback below |
| key `photos` inside the engine's `wpcg_appr_settings` option | every setting that differs from staging | deleting that key |
| one engine key, named `photos` | signs the calls to the live photo store | `wp option delete` of that key |

No plugin, theme, existing page or menu changes. ProfilePress and wpDataTables are not touched.

## Settings that differ between staging and live

All live under `wpcg_appr_settings['photos']`, except the door, which is the engine's `doors` list.

| Setting | Staging | Live, at first |
|---|---|---|
| door `photos` (in `doors`) | open (staging is always open) | not listed: the page says "Photos open soon" |
| `terms` (`version`, `text`) | not set: the draft shows, marked Draft | must be set to the text Gaurav approves; until then live refuses every upload ("terms not set") |
| `children_rule` | empty | the wording Gaurav approves; the committee sees it on every review card |
| `who_may_send` | `signed_in` | `signed_in` (anyone signed in with Google through ProfilePress) |
| `who_may_ask` (take-down requests) | `signed_in` | Gaurav's choice: `signed_in`, `members` or `nobody` |
| `max_photos`, `max_mb`, `open_days` | 10, 10, 7 | same unless he says otherwise |
| `web_px`, `phone_px`, `asks_per_day` | 1600, 2560, 5 | same |
| `workflow_url` | the staging store's address | the live store's address (kept out of this public repo) |

## The live photo store in n8n

Made on 25 Dec 2026, switched off: "[LIVE, switched off] WPCG event photo store (key required)". Same steps as the staging
store. Its environment values sit in one node, "Settings (live)": the key's SHA-256 and the two private Drive folders
(pending, approved). With the placeholders it refuses every call; a test call with a wrong key got "unauthorised".

Before it is switched on:

1. Make two private folders in the WPCG Drive: live pending and live approved. Nobody else is given access.
2. Put their ids in "Settings (live)".
3. Make the live key on the live site and put its SHA-256 in "Settings (live)" (the deploy prints only the fingerprint).
4. Publish the workflow. Its address goes in `workflow_url` on live, or in the constant `WPCG_PHOTOS_N8N_URL` in `wp-config.php`.
5. Add the store's host to live's outbound allow-list, if live has one.

## Order on the day

1. Gaurav approves the photo terms text, the children rule and who may ask for a take-down.
2. Offer a class's live plan has put engine 0.7.0 on live.
3. Gaurav says yes to this version (0.4.0, commit to be named in his yes).
4. Keep a copy of `mu-plugins` and the database on the hosting account, as on staging.
5. Add the six files from that commit, each checked by sha256. Check `/wp-json/wpcg/v1/photos/session` and `/app/photos/` answer.
6. Set the settings above with the door still shut. Live now refuses uploads.
7. Do the n8n steps above.
8. One test upload as a test account, with a generated photo: it lands in the live pending folder; Gaurav approves; it moves to
   live approved and shows in the gallery; take it down again.
9. Add `photos` to `doors`. Photos are open.

## Rollback

- **Close:** take `photos` out of `doors`. Uploads stop at once; nothing is deleted.
- **Files:** put back the `mu-plugins` copy from step 4. Photos already approved stay in Drive; their web copies stay in the
  media library until the committee takes them down.
- Nothing here deletes a Drive file. Rejected originals stay in the private pending folder.

## What to know before saying yes

- **Publishing is public.** An approved photo shows in the event gallery to anyone, and can be shared.
- **Children.** The rule is a check the committee does by eye on every review card. Nothing detects faces.
- **The originals** stay in private Drive folders. The site keeps only a web-size copy of approved photos and a small preview
  for the committee.
- **Take-down** by the committee is immediate; a request from a resident mails the committee and waits for them.
