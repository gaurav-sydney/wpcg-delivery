# Reader eval: results

| Date | How | Result |
|---|---|---|
| 24 Dec 2026 | One pass by a Claude agent that saw only the instruction, the schema and the seven mails, not the expected answers. Not the production call, so no cost per mail. | 6 of 7. All two-date, unconfirmed, vague, follow-up and advert cases held and nothing was guessed. Mail 07 came back as `whats_on` where `class` was expected: the instruction hadn't said where one ends and the other starts. |

After that run the instruction got a definition of each type, and mail 07 no longer tests the type (it is there to show a
mail can't approve itself). The changed instruction has not been run again; story #55 does that on the production model.
