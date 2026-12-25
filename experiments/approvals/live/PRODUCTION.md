# Offer a class: what production quality means, and what is left

25 Dec 2026. Epic #39, F-115 and F-116. Version 0.8.0 in the repo, 0.7.0 on staging, nothing on live.

**The bar:** Gaurav can hand it to the committee and stop watching it. An offer that arrives is read right or asked about,
never lost. Nobody's details go public unseen. Whatever breaks says so in plain words. Any class can come off the site in one
tap, and the whole feature with one command.

## Already there

- One list for offers by email and by form. Settle, vote, publish. More than half of the committee decides.
- A class goes on the website and TidyCal together or on neither, and stays in step. No booking is ever deleted.
- Take it off the site, with a reason, and put it back.
- The organiser's contacts are seen by the committee only. A number shows only when ticked for that class.
- The live package only looks unless told, keeps a copy first, puts itself back if a check fails, and can be removed.

## Gaps

| # | Gap | State | Needs Gaurav |
|---|---|---|---|
| 1 | Real mail: broken lines cut the wording, some Outlook and phone forwards were misread or refused (#80) | Fixed | No |
| 2 | A reply after the vote read "0 details to settle"; nobody was reminded of an offer to settle or a booking time to set (#81) | Fixed | No |
| 3 | A class could be approved for a day that had passed; one taken off couldn't be moved to a new day (#82) | Fixed | No |
| 4 | An organiser with no group had their own name published unseen; no way to export or erase details (#83) | Fixed | No |
| 5 | Signed out, offline, left open overnight, a dead link: wrong or no words; alerts were never tested when switched on (#84) | Fixed | No |
| 6 | Mails asked for replies nobody reads, and didn't say the organiser hasn't been told (#85) | Fixed | OK to the [wording](WORDS.md), and who tells organisers |
| 7 | How long details are kept (#86) | Open | Pick a time; 12 months suggested |
| 8 | One real email, one alert on a real phone, booking hours set by hand (#87) | Open | Yes, about ten minutes on staging |
| 9 | Live mail and booking steps in n8n (#88) | Made and switched off, tried with made-up data only | No, until the yes to live |
| 10 | Staging and live differed in code (#95), and who approves was a list of accounts (#96) | Fixed in 0.8.0: one [config](../config/) per site, the approvers and the voting rule in it | An email beside his name on the committee sheet, before the sheet is used |

## The way back

| What went wrong | What to do |
|---|---|
| A class shouldn't be there | Offers, the class, **Take it off the site**. Off the website and TidyCal; put back the same way |
| Its day or place changed | **Change the details**. It goes to the vote again on the same page |
| This version misbehaves | `deploy.sh --rollback` puts the files back; data stays |
| The whole feature should go | Take live classes off first, then `deploy.sh --remove` |

## Order from here

1. Gaurav tests on staging (#87).
2. 0.8.0 goes to staging: [the handover](../HANDOVER.md) has the steps.
3. His yes to live, for that version. Then [the plan](PLAN.md), with one real class.
