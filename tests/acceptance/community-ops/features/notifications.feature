# F-100 Notifications as journey leaves (#21). The design names the leaves (AC-Y6); on staging the check reads the
# outbox and the notice ledger after a test item is published.
@cap:notifications @tier:lean
Feature: A journey end that publishes raises its tenant's alert, and nothing else

  @kind:api @writes @twin:none @ac:AC-N1
  Scenario: Publishing a P&C post records its domain event
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "save-post" with {"title": "[TEST] P&C notice check", "content": "Staging test of the news alert.", "status": "publish", "confirm": true}
    Then the answer is saved
    And the answer's event is "community.post.published"
    # The test post goes to the bin once its event is read, so it never sits in the P&C app's news (walk N2, 22 Dec 2026).
    When I call "trash-post" with {"id": {saved}, "confirm": true}
    Then the answer is saved

  @kind:unit @readonly @targets:twin @ac:AC-N2
  Scenario: P&C phones are set to get only news and event alerts
    Then the command "python3 tools/design_check.py --assert-alerts pnc=news_new,event_new,event_reminder,event_today,event_changed,event_cancelled" passes

  @kind:integration @readonly @targets:staging-host @ac:AC-N2 @ac:AC-N3
  Scenario: On staging, a P&C deal raises no P&C alert and WPCG items reach the ledger
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh notifications" passes

  @kind:integration @readonly @targets:staging-host @ac:AC-N3
  Scenario: On staging, every upstream function the leaf relies on exists
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh upstream" passes

  @kind:integration @readonly @targets:staging-host @ac:AC-N4
  Scenario: On staging, a decided submission mails only the allow-listed addresses
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh submission-mail" passes
