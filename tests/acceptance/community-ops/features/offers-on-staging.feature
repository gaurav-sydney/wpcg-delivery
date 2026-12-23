# F-110 Offers on WPCG staging (#52, #53, #57): the shared approvals engine with the email and website doors.
@cap:offers-on-staging @tier:lean
Feature: An offer by email or website form reaches the committee, and is published once it is settled and approved

  @kind:unit @readonly @targets:twin @ac:AC-O3 @ac:AC-O4 @ac:AC-O5 @ac:AC-W7
  Scenario: The engine's rules and mail reader pass their checks without WordPress
    Then the command "php experiments/approvals/tests/unit.php" passes

  @kind:integration @readonly @targets:twin @ac:AC-W1 @ac:AC-W2 @ac:AC-W6 @ac:AC-O11
  Scenario: The committee's screen and the website form are walked at 390 px on the engine's own data
    Then the command "node experiments/approvals/tests/screens.mjs" passes

  @kind:integration @writes @twin:tidycal @targets:staging-host @ac:AC-W1 @ac:AC-W2 @ac:AC-W3 @ac:AC-W4 @ac:AC-W5 @ac:AC-W8
  Scenario: On staging, offers go in by both doors, are settled, voted on, booked and published, and leave nothing behind
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh offers" passes
