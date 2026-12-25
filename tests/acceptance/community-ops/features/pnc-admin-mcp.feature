# F-98 PNC admin MCP server (#18): news posts and events only, tagged PNC, bin instead of delete.
@cap:pnc-admin-mcp @kind:api @tier:lean
Feature: The P&C's assistant manages the P&C's posts and events, and nothing else

  @readonly @ac:AC-P1 @tier:smoke
  Scenario: The P&C assistant sees exactly the P&C tools
    Given I am signed in to the "pnc" MCP server as "pnc_assistant"
    When I list the tools
    Then the tools are exactly "list-posts, list-events, save-post, save-event, trash-post, trash-event, recent-changes, list-donations"

  @readonly @ac:AC-P2
  Scenario: The list tools return the P&C's items only
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "list-posts" with {"status": "any"}
    Then the answer lists items
    And every item in the answer belongs to "pnc"
    When I call "list-events" with {"scope": "all"}
    Then every item in the answer belongs to "pnc"

  @readonly @ac:AC-P3
  Scenario: A new post is previewed and nothing is saved
    Given I am signed in to the "pnc" MCP server as "pnc_assistant"
    When I call "save-post" with {"title": "[TEST] P&C preview only", "content": "Preview."}
    Then the answer is a preview with changes

  @readonly @ac:AC-P3
  Scenario: A category off the P&C allow list is refused
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "save-post" with {"title": "[TEST] Wrong category", "content": "x", "category": "deals", "confirm": true}
    Then the call is refused with "category_not_allowed"

  @writes @twin:none @ac:AC-P3 @ac:AC-P6
  Scenario: A confirmed post is saved tagged P&C in the P&C category, and logged
    Given I am signed in to the "pnc" MCP server as "pnc_assistant"
    When I call "save-post" with {"title": "[TEST] P&C working bee", "content": "Saturday at the school garden.", "status": "draft", "confirm": true}
    Then the answer is saved
    And the saved item has "tenant" equal to "pnc"
    And the saved item's "categories" includes "pnc-news"
    When I call "recent-changes" with {"limit": 5}
    Then the answer lists a change by "save-post"

  @writes @twin:none @ac:AC-P4
  Scenario: A confirmed event is saved tagged P&C with the P&C organiser
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "save-event" with {"title": "[TEST] P&C movie night", "start": "2027-03-12T18:30:00+11:00", "end": "2027-03-12T20:30:00+11:00", "venue": "Wentworth Point Public School", "status": "draft", "confirm": true}
    Then the answer is saved
    And the saved item has "tenant" equal to "pnc"
    And the saved item's "organiser" includes "P&C"

  @readonly @ac:AC-P5
  Scenario: A WPCG post cannot be binned by the P&C
    Given I am signed in to the "wpcg" MCP server as "wpcg_admin"
    When I call "list-posts" with {"search": "fun run"}
    And I note the item "fun run thanks" as "wpcg-post"
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "trash-post" with {"id": {found:wpcg-post}, "confirm": true}
    Then the call is refused with "not_owned"

  @writes @twin:none @ac:AC-P5
  Scenario: A P&C post goes to the bin, not away for good
    Given I am signed in to the "pnc" MCP server as "pnc_assistant"
    When I call "save-post" with {"title": "[TEST] P&C post to bin", "content": "Bin me.", "status": "draft", "confirm": true}
    Then the answer is saved
    When I call "trash-post" with {"id": {saved}}
    Then the answer is a preview with changes
    When I call "trash-post" with {"id": {saved}, "confirm": true}
    Then the answer is saved
    And the saved item has "status" equal to "trash"
