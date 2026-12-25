# F-99 A member's personal assistant (#20): submit for committee review, see own submissions.
@cap:member-assistant @kind:api @tier:lean
Feature: A member's assistant sends items to the committee, never straight to the site

  @readonly @ac:AC-S4 @tier:smoke
  Scenario: A member sees only the member tools
    Given I am signed in to the "wpcg" MCP server as "wpcg_member"
    When I list the tools
    Then the tools include "submit, my-submissions, submit-photos"
    And the tools do not include "save-post, list-pending, vote, recent-changes"

  @readonly @ac:AC-S4
  Scenario: A member calling an admin tool is refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_member"
    When I call "save-post" with {"title": "x", "content": "y", "confirm": true}
    Then the call is refused with "forbidden"

  @readonly @ac:AC-S1
  Scenario: A guest post is previewed before it is sent
    Given I am signed in to the "wpcg" MCP server as "wpcg_member"
    When I call "submit" with {"type": "guest_post", "title": "[TEST] Guest post preview", "fields": {"body": "Preview only."}}
    Then the answer is a preview with changes

  @writes @twin:none @ac:AC-S1 @ac:AC-S2
  Scenario: A guest post goes to the committee and shows in my submissions
    Given I am signed in to the "wpcg" MCP server as "wpcg_member"
    When I call "submit" with {"type": "guest_post", "title": "[TEST] Living by the bay", "fields": {"body": "A staging test guest post, three short paragraphs long at most.", "author_line": "Test member."}, "confirm": true}
    Then the answer is saved
    And the saved item has "status" equal to "review"
    When I call "my-submissions"
    Then the answer lists "[TEST] Living by the bay"

  @readonly @ac:AC-S3
  Scenario: A signed-in user with no paid plan is refused
    Given I am signed in to the "wpcg" MCP server as "wpcg_user"
    When I call "submit" with {"type": "guest_post", "title": "x", "fields": {"body": "y"}, "confirm": true}
    Then the call is refused with "not_member"
