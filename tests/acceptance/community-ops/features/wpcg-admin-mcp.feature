# F-97 WPCG admin MCP server (#19): posts, events, listings and tiers, deals, committee votes.
@cap:wpcg-admin-mcp @kind:api @tier:lean
Feature: The WPCG committee's assistant manages content, listings and deals

  @readonly @ac:AC-G1 @tier:smoke
  Scenario: The WPCG assistant sees the WPCG tools and no PNC-only tool
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    When I list the tools
    Then the tools include "list-posts, save-post, list-events, save-event, list-listings, get-listing, save-listing, set-listing-featured, tier-get, list-deals, save-deal, end-deal, recent-changes"
    And the tools do not include "trash-post, trash-event, vote, submit"

  @readonly @ac:AC-G2
  Scenario: Correcting a listing's phone changes only the phone
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "list-listings" with {"search": "Bayside Clay"}
    And I note the item "Bayside Clay Studio" as "listing"
    When I call "save-listing" with {"id": {found:listing}, "phone": "+61 400 000 009"}
    Then the answer is a preview with changes
    And the answer's changes name only "phone"

  @readonly @ac:AC-G3
  Scenario: Current deals leave out the ended ones
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    When I call "list-deals" with {"scope": "current"}
    Then the answer lists "Member service discount"
    And the answer does not list "First lesson free"

  @writes @twin:none @ac:AC-G3 @ac:AC-G6
  Scenario: A new deal is published, then ended, and both changes are logged
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    When I call "save-deal" with {"business": "[TEST] Harbourside Tutoring", "title": "[TEST] First session half price", "discount": "50% off", "details": "Staging test deal.", "claim": "Mention WPCG.", "start_date": "2026-12-22", "end_date": "2027-03-31", "status": "publish", "confirm": true}
    Then the answer is saved
    And the answer's event is "community.deal.published"
    When I call "end-deal" with {"id": {saved}, "confirm": true}
    Then the answer is saved
    When I call "list-deals" with {"scope": "current"}
    Then the answer does not list "[TEST] First session half price"
    When I call "recent-changes" with {"limit": 5}
    Then the answer lists a change by "end-deal"

  @readonly @ac:AC-G4
  Scenario: The committee sees submissions waiting for a vote
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I list the tools
    Then the tools include "list-pending, vote"
    When I call "list-pending"
    Then the answer lists items

  @readonly @ac:AC-G4
  Scenario: The tenant assistant cannot vote for the committee
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    When I call "vote" with {"id": 1, "vote": "approve", "confirm": true}
    Then the call is refused with "forbidden"

  @readonly @ac:AC-G5
  Scenario: A P&C event cannot be changed from the WPCG server
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "list-events" with {"scope": "all"}
    And I note the item "P&C summer disco" as "pnc-event"
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "save-event" with {"id": {found:pnc-event}, "title": "Taken over", "confirm": true}
    Then the call is refused with "not_owned"

  @writes @twin:none @ac:AC-G5
  Scenario: A WPCG post is never tagged for the P&C
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    When I call "save-post" with {"title": "[TEST] WPCG working bee", "content": "Foreshore clean-up.", "status": "draft", "confirm": true}
    Then the answer is saved
    And the saved item has "tenant" equal to "wpcg"
