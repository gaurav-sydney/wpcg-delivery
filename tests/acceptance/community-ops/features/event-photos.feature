# F-104 to F-107 Event photos, the first new entry point on interest-to-publish (#39, Memogram MVP).
# Twin first (design-first, AC-Y5); staging scenarios are added when the engine story (#41) and the photo stories land.
@cap:event-photos @kind:api @tier:lean
Feature: Guests send event photos; the committee decides; only approved photos reach the gallery

  @readonly @targets:twin @ac:AC-M1
  Scenario: A free signed-in user's photos are previewed before they are sent
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "title": "[TEST] Carols, preview", "photos": [{"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}], "accept_terms": true}
    Then the answer is a preview with changes

  @writes @twin:none @targets:twin @ac:AC-M1 @ac:AC-M5
  Scenario: A free signed-in user sends photos; they wait for the committee and show in my submissions
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "title": "[TEST] Carols from row three", "photos": [{"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the answer is saved
    And the saved item has "type" equal to "event_photo"
    And the saved item has "status" equal to "review"
    When I call "my-submissions"
    Then the answer lists "[TEST] Carols from row three"

  @readonly @targets:twin @ac:AC-M5
  Scenario: The member types still refuse a free signed-in user
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit" with {"type": "whats_on", "title": "x", "fields": {"body": "y"}, "confirm": true}
    Then the call is refused with "not_member"

  @readonly @targets:twin @ac:AC-M2
  Scenario: Photos without the terms box ticked are refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "photos": [{"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}], "accept_terms": false, "confirm": true}
    Then the call is refused with "terms_required"

  @readonly @targets:twin @ac:AC-M3
  Scenario: Eleven photos in one upload are refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "photos": [{"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}, {"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the call is refused with "invalid_input"

  @readonly @targets:twin @ac:AC-M3
  Scenario: A photo over 10 MB is refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "photos": [{"title": "big.jpg", "type": "image/jpeg", "size": 10485761, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the call is refused with "invalid_input"

  @readonly @targets:twin @ac:AC-M3
  Scenario: A file that is not a photo is refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "photos": [{"title": "clip.gif", "type": "image/gif", "size": 2000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the call is refused with "invalid_input"

  @readonly @targets:twin @ac:AC-M4
  Scenario: Photos for an event that closed are refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9403, "photos": [{"title": "IMG_0001.jpg", "type": "image/jpeg", "size": 2400000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the call is refused with "photos_closed"

  @readonly @targets:twin @ac:AC-M6
  Scenario: The committee sees an upload's photos
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "list-event-photos" with {"submission_id": 703}
    Then the answer lists "carols-1.jpg"

  @readonly @targets:twin @ac:AC-M6
  Scenario: Another signed-in user can't see someone else's upload
    Given I am signed in to the "wpcg" MCP server as "wpcg_member"
    When I call "list-event-photos" with {"submission_id": 703}
    Then the call is refused with "forbidden"

  @writes @twin:none @targets:twin @ac:AC-M7
  Scenario: A rejected upload stays private
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "title": "[TEST] Blurry ones", "photos": [{"title": "blurry-1.jpg", "type": "image/jpeg", "size": 900000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "reject", "confirm": true}
    Then the saved item has "status" equal to "rejected"
    When I call "list-gallery" with {"event_id": 9402}
    Then the answer does not list "blurry-1.jpg"

  @writes @twin:none @targets:twin @ac:AC-M8
  Scenario: An approved upload reaches the gallery; private photos never do
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit-photos" with {"event_id": 9402, "title": "[TEST] Candles", "photos": [{"title": "candles-1.jpg", "type": "image/jpeg", "size": 900000, "data": "bW9jaw=="}], "accept_terms": true, "confirm": true}
    Then the answer is saved
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    And I call "vote" with {"id": {saved}, "vote": "approve", "confirm": true}
    Then the saved item has "status" equal to "approved"
    When I call "list-gallery" with {"event_id": 9402}
    Then the answer lists "candles-1.jpg"
    And the answer lists "carols-4.jpg"
    And the answer does not list "carols-1.jpg"

  @kind:ui-journey @readonly @targets:twin @ac:AC-M9
  Scenario: A visitor sees the approved photos and is asked to sign in to add some
    Given I open "app/e/9402/gallery"
    Then the page shows "Carols by the bay"
    And the page does not show "Waiting for the committee"
    Given I open "app/e/9402/photos"
    Then the page shows "Sign in to add photos"

  @kind:visual @readonly @targets:twin @ac:AC-M10
  Scenario: The QR link opens the upload screen for its event at phone width
    Given I open "app/e/9402/photos?as=wpcg_user"
    Then the page shows "Carols by the bay"
    And the page shows "Add photos"
    And the page fits a 390 px wide screen

  @readonly @targets:twin @ac:AC-I1
  Scenario: The entry points are configuration over one engine, and the design gate passes
    Then the command "python3 capabilities/content/interest-to-publish/tests/verify_entry_points.py" passes
    And the command "python3 tools/design_check.py" passes
