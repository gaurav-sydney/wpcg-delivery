# Event photos: production brief (24 Dec 2026)

Part of epic #39. Requested by the owner: take event photos to production quality. This page says what production quality means for this feature, what already meets it, and each gap, with its issue and whether it needs the owner.

## What production quality means here
A guest at an event scans a QR code, signs in free, picks photos on a phone on a poor connection, agrees to real terms, and knows their photos arrived. Nothing is public until the committee approves. The committee can take any photo down later, and anyone can ask them to. Every screen has words for empty, waiting and failure, and a way back. Nothing reaches the live site without the owner's yes, from staging screenshots.

## Already meets it (staging run, 23 Dec)
- Sign-in by any account, free role included; visitors are sent to sign in.
- Terms box required, checked on the server.
- Up to 10 photos, 10 MB each, file type checked on the server.
- Originals private: outside the web root, and in the Drive pending folder through n8n with an md5 check.
- Committee decides through the shared approvals engine (signed_in entry point, publish and reject hooks).
- Approved photos get a web copy (1600 px, metadata stripped) in the gallery; rejected ones stay private.
- Visitors get 403 on every private route.

## Gaps

| # | Gap | Issue | Needs the owner? |
|---|---|---|---|
| G1 | Phone on a slow connection: one big request, waits on Drive, no progress or retry, a retry can make a duplicate | #71 | No |
| G2 | Waiting photos: other signed-in users not tested; private thumbnails could be cached | #72 | No |
| G3 | Taking a photo down after approval, and asking for it | #73 | Only who may ask (proposed: anyone signed in) |
| G4 | Terms and consent text is a placeholder; the version agreed is not recorded | #74 | Yes: the text (proposal below) |
| G5 | Photos of children: no rule | #75 | Yes: the rule (proposal below) |
| G6 | Empty and error states: no-connection and vote errors have no message; Share only says it copied | #76 | No |
| G7 | QR entry is only a link; nothing to print | #77 | No |
| G8 | The back link goes nowhere (#) | #78 | No |
| G9 | Staging findings: [TEST] twice in mail subjects, slow first thumbnails, tab title, send bar overlap | #79 | No |

## Status on 24 Dec (draft PR #92, not deployed)
Fixed and tested on a private WordPress copy (16 API checks and 12 screen checks, green in CI on the approvals engine
0.6.0 and on staging's 0.2.0): G1, G2, G3, G6, G7, G8, G9, and G4's code (terms from settings, version recorded, live
refuses uploads until terms are set). Still open: G4's text and G5's rule, both for the owner and committee.
Screenshots: docs/screenshots/71/.

Before this reaches staging: the photo workflow address must be set on the server (constant WPCG_PHOTOS_N8N_URL in
wp-config.php, or option wpcg_photos_n8n_url), since it is no longer in the code.

Not in the screens yet: putting a removed photo back (it works through the API, and committee members can do it there),
and the take-down tools in the design contract and twin (they run in WordPress only for now).

## Proposed photo terms (draft, for the owner and committee to change)
Version: photos-terms-draft-1.

By sending photos to WPCG you confirm that:
1. You took the photos, or have the right to share them.
2. People who can be recognised in them are happy to appear. For any child who can be recognised, you are their parent or guardian and you agree.
3. The WPCG committee may choose not to use them. Approved photos may appear in the event gallery on the WPCG website and app, and in WPCG's own posts about the event.
4. WPCG keeps the original privately and shows a smaller copy. WPCG does not sell photos or give them to others.
5. You can ask for a photo to be taken down at any time from the gallery, and the committee will remove it.

## Proposed rule for photos of children (G5)
Guests only send photos where no child can be recognised, unless they are that child's parent or guardian. The committee checks this before approving, and removes on request.

## What the approvals engine needs (owned by the offer a class thread)
- E1: a hook in take-down (wpcg_appr_move) for items with no page, so the engine's own screen can take down a photo upload, as it does an offer.
- E2: the engine's Approvals screen shows a photo upload's thumbnails (through wpcg_appr_public), so the committee can vote there too.
- E3: the staging mail allow-list read as empty at 23:10 UTC on 23 Dec, when a burst of repeat mails was blocked; check that reminder mails send once and the list holds.
- E4: a test item's title is prefixed [TEST] by the engine; event photos now leave the prefix to the engine (G9).

## Not in this release
Face detection or blurring, guest downloads of originals, albums across events, comments and likes.
