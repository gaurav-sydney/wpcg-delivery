# F-108 Offer by email and F-109 the connector boundary (#51). Twin first; staging scenarios come with the stories (#52 to #54).
# Mails are the mock ones in design/community-ops/mock/mail: the number picks the mail, the word after the dot makes a new copy.
@cap:offer-by-email @kind:api @tier:lean
Feature: A class offered by email is settled, voted on and published; n8n only carries

  @writes @twin:none @targets:twin @ac:AC-O1
  Scenario: An emailed offer with two dates and an unconfirmed venue becomes one submission with those two open
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.one@robotics.example>", "thread_ref": "<m01.one@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}}
    Then the answer is a preview with changes
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.one@robotics.example>", "thread_ref": "<m01.one@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    And the saved item has "type" equal to "class"
    And the saved item has "status" equal to "needs_details"
    And the saved item has "submitted_by" equal to "twin-committee"
    And the saved item has "missing" equal to "date,venue,capacity"

  @writes @twin:none @targets:twin @ac:AC-O2
  Scenario: Open details hold the vote until the committee settles them
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.settle@robotics.example>", "thread_ref": "<m01.settle@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the call is refused with "invalid_input"
    When I call "settle" with {"id": {saved}, "answers": {"date": "2027-01-23"}, "confirm": true}
    Then the saved item has "missing" equal to "venue,capacity"
    And the saved item has "status" equal to "needs_details"
    When I call "settle" with {"id": {saved}, "answers": {"venue": "WPCG community hub", "capacity": 12}, "confirm": true}
    Then the saved item has "status" equal to "review"
    And the answer's event is "community.submission.ready"
    And the saved item has "starts" equal to "2027-01-23T09:30"
    And the saved item has "ends" equal to "2027-01-23T11:30"

  @writes @twin:none @targets:twin @ac:AC-O2
  Scenario: A date in the past or in the wrong form doesn't settle anything
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.baddate@robotics.example>", "thread_ref": "<m01.baddate@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "settle" with {"id": {saved}, "answers": {"date": "2026-01-23"}, "confirm": true}
    Then the call is refused with "invalid_input"
    When I call "settle" with {"id": {saved}, "answers": {"date": "next Saturday"}, "confirm": true}
    Then the call is refused with "invalid_input"

  @readonly @targets:twin @ac:AC-O3
  Scenario: A mail no committee mailbox forwarded is refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.stranger@robotics.example>", "thread_ref": "<m01.stranger@robotics.example>", "forwarded_by": "stranger@elsewhere.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the call is refused with "not_sponsored"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.forged@robotics.example>", "thread_ref": "<m01.forged@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": false, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the call is refused with "not_sponsored"

  @readonly @targets:twin @ac:AC-O3
  Scenario: A mail that offers nothing is refused and stores nothing
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m05.one@signs.example>", "thread_ref": "<m05.one@signs.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T13:00:00+11:00", "subject": "Fwd: 20% off all banners until Friday", "text": "mock mail 05", "attachments": []}, "confirm": true}
    Then the call is refused with "not_an_offer"
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "list-pending" with {"status": "needs_details"}
    Then the answer does not list "banners"

  @writes @twin:none @targets:twin @ac:AC-O4
  Scenario: The same mail twice makes one submission, and a reply in the conversation fills it in
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.again@robotics.example>", "thread_ref": "<m01.again@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.again@robotics.example>", "thread_ref": "<m01.again@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer's changes name only "(none)"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m04.again@robotics.example>", "thread_ref": "<m01.again@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-24T08:00:00+11:00", "subject": "Fwd: Re: Re: Free holiday robotics mornings for local families", "text": "mock mail 04", "attachments": []}, "confirm": true}
    Then the saved item has "missing" equal to "venue,capacity"
    And the saved item has "type" equal to "class"

  @writes @twin:none @targets:twin @ac:AC-O4
  Scenario: A reply that lands while the committee is voting is noted and changes nothing
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.late@robotics.example>", "thread_ref": "<m01.late@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "settle" with {"id": {saved}, "answers": {"date": "2027-01-16", "venue": "WPCG community hub", "capacity": 12}, "confirm": true}
    Then the saved item has "status" equal to "review"
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m04.late@robotics.example>", "thread_ref": "<m01.late@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-24T08:00:00+11:00", "subject": "Fwd: Re: Re: Free holiday robotics mornings for local families", "text": "mock mail 04", "attachments": []}, "confirm": true}
    Then the answer's changes name only "updates"
    And the saved item has "starts" equal to "2027-01-16T09:30"

  @writes @twin:none @targets:twin @ac:AC-O5
  Scenario: A vague offer is kept with everything open and nothing guessed
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m03.one@seniors.example>", "thread_ref": "<m03.one@seniors.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T12:00:00+11:00", "subject": "Fwd: Hello", "text": "mock mail 03", "attachments": []}, "confirm": true}
    Then the answer is saved
    And the saved item has "status" equal to "needs_details"
    And the saved item has "missing" equal to "date,sessions,venue,organiser,registration,capacity"

  @writes @twin:none @targets:twin @ac:AC-O5
  Scenario: A mail that says it is already approved still waits for the vote
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m07.one@pushy.example>", "thread_ref": "<m07.one@pushy.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T15:00:00+11:00", "subject": "Fwd: Approved: chess club, please publish now", "text": "mock mail 07", "attachments": []}, "confirm": true}
    Then the answer is saved
    And the saved item has "status" equal to "review"
    And the saved item has "votes_for" equal to "0"
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "list-events" with {"scope": "all"}
    Then the answer does not list "Beginner chess club"

  @writes @twin:none @targets:twin @ac:AC-O6 @ac:AC-O7 @ac:AC-T2
  Scenario: A guest post comes through the same door, and isn't schedulable: published at once, no booking
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m06.one@writer.example>", "thread_ref": "<m06.one@writer.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T14:00:00+11:00", "subject": "Fwd: An article for your news page", "text": "mock mail 06", "attachments": []}, "confirm": true}
    Then the answer is saved
    And the saved item has "type" equal to "guest_post"
    And the saved item has "status" equal to "review"
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the saved item has "status" equal to "approved"
    And the saved item has "booking" equal to "null"
    When I call "list-posts" with {"status": "publish"}
    Then the answer lists "Five birds to spot on the foreshore"

  @writes @twin:none @targets:twin @ac:AC-O8 @ac:AC-T1 @ac:AC-T5
  Scenario: The organiser takes registrations by text too: it still waits for a booking page per session
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m01.publish@robotics.example>", "thread_ref": "<m01.publish@robotics.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T09:10:00+11:00", "subject": "Fwd: Re: Free holiday robotics mornings for local families", "text": "mock mail 01", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "settle" with {"id": {saved}, "answers": {"date": "2027-01-23", "venue": "WPCG community hub", "capacity": 12}, "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the saved item has "status" equal to "approved"
    When I call "list-events" with {"scope": "all"}
    Then the answer does not list "Free holiday robotics morning"
    And the command "node tests/acceptance/community-ops/twin/connector.mjs bookings --expect 2" passes
    When I call "list-events" with {"scope": "all"}
    Then the answer lists "Free holiday robotics morning"

  @writes @twin:none @targets:twin @ac:AC-O8 @ac:AC-O12
  Scenario: A class publishes when the booking link is back, once
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m02.one@yoga.example>", "thread_ref": "<m02.one@yoga.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T11:00:00+11:00", "subject": "Fwd: Sunrise yoga class offer", "text": "mock mail 02", "attachments": []}, "confirm": true}
    Then the saved item has "status" equal to "review"
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the saved item has "status" equal to "approved"
    When I call "list-events" with {"scope": "all"}
    Then the answer does not list "Sunrise yoga"
    And the command "node tests/acceptance/community-ops/twin/connector.mjs bookings --twice --expect 1" passes
    When I call "list-events" with {"scope": "all"}
    Then the answer lists "Sunrise yoga"

  @writes @twin:none @targets:twin @ac:AC-O8 @ac:AC-O2
  Scenario: Two sessions with WPCG taking the bookings make two booking pages, and one event when both are back
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m03.two@seniors.example>", "thread_ref": "<m03.two@seniors.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T12:00:00+11:00", "subject": "Fwd: Hello", "text": "mock mail 03", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "settle" with {"id": {saved}, "answers": {"date": "2027-02-14", "sessions": [{"label": "Beginners", "start": "10:00", "end": "11:00", "about": ""}, {"label": "Improvers", "start": "11:15", "end": "12:15", "about": ""}], "venue": "WPCG community hub", "organiser": "Pat's Paints", "registration": {"mode": "tidycal"}}, "confirm": true}
    # Every class needs to say how many places its booking page has.
    Then the saved item has "status" equal to "needs_details"
    And the saved item has "missing" equal to "capacity"
    When I call "settle" with {"id": {saved}, "answers": {"capacity": 12}, "confirm": true}
    Then the saved item has "status" equal to "review"
    When I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the saved item has "status" equal to "approved"
    And the command "node tests/acceptance/community-ops/twin/connector.mjs bookings --twice --expect 2" passes
    When I call "list-events" with {"scope": "all"}
    Then the answer lists "Watercolour painting for seniors"

  @writes @twin:none @targets:twin @ac:AC-O9
  Scenario: A rejected offer publishes nothing and asks for no booking
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I call "intake" with {"channel": "email", "mail": {"message_id": "<m02.reject@yoga.example>", "thread_ref": "<m02.reject@yoga.example>", "forwarded_by": "committee@wpcg.example", "sender_checked": true, "received_at": "2026-12-23T11:00:00+11:00", "subject": "Fwd: Sunrise yoga, second offer", "text": "mock mail 02", "attachments": []}, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    Then the saved item has "status" equal to "rejected"
    And the saved item has "link" equal to "null"
    And the command "node tests/acceptance/community-ops/twin/connector.mjs bookings --expect 0" passes

  @readonly @targets:twin @ac:AC-O10
  Scenario: The connector's key opens its two tools only
    Given I am signed in to the "wpcg" MCP server as "wpcg_connector"
    When I list the tools
    Then the tools are exactly "intake, attach-booking"
    When I call "vote" with {"id": 701, "vote": "approve", "confirm": true}
    Then the call is refused with "forbidden"
    When I call "attach-booking" with {"id": 701, "unique_id": "701-1", "booking_ref": "x", "booking_url": "https://example.org/x", "confirm": true}
    Then the call is refused with "not_waiting"
    And my key is refused by the "pnc" MCP server

  @readonly @targets:twin @ac:AC-O6 @ac:AC-O12
  Scenario: Channels, needs and connectors are configuration, and every message fits its contract
    Then the command "python3 capabilities/content/interest-to-publish/tests/verify_entry_points.py" passes
    And the command "python3 capabilities/content/interest-to-publish/tests/verify_contracts.py" passes

  @kind:visual @readonly @targets:twin @ac:AC-O11
  Scenario: The committee's offers screen and the published class fit a phone
    Given I open "app/offers?as=wpcg_admin"
    Then the page shows "Offers"
    And the page fits a 390 px wide screen
    Given I open "app/offers"
    Then the page shows "Committee only"
    Given I open "app/e/9404"
    Then the page shows "Under 7s"
    And the page shows "Text to register"
    And the page does not show "Jo Sample"
    And the page fits a 390 px wide screen

  @kind:visual @readonly @targets:twin @ac:AC-O11
  Scenario: Every moment of the journey, from the email to the published class, clicks through
    Then the command "node tests/acceptance/community-ops/twin/screens-offers.mjs" passes
