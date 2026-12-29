# F-110 Offers on WPCG staging (#52, #53, #57): the shared approvals engine with the email and website doors.
@cap:offers-on-staging @tier:lean
Feature: An offer by email or website form reaches the committee, and is published once it is settled and approved

  @kind:unit @readonly @targets:twin @ac:AC-O3 @ac:AC-O4 @ac:AC-O5 @ac:AC-W7 @ac:AC-V2 @ac:AC-V3 @ac:AC-V6 @ac:AC-V8 @ac:AC-L1 @ac:AC-J2 @ac:AC-J5 @ac:AC-K1 @ac:AC-K4 @ac:AC-K6 @ac:AC-F1 @ac:AC-F2 @ac:AC-F3 @ac:AC-F4 @ac:AC-F6 @ac:AC-F7
  Scenario: The engine's rules and mail reader pass their checks without WordPress
    Then the command "php experiments/approvals/tests/unit.php" passes

  @kind:integration @readonly @targets:twin @ac:AC-W1 @ac:AC-W2 @ac:AC-W6 @ac:AC-O11 @ac:AC-V1 @ac:AC-V2 @ac:AC-V3 @ac:AC-V4 @ac:AC-V5 @ac:AC-V6 @ac:AC-V7 @ac:AC-V8
  Scenario: The committee's screen and the website form are walked at 390 px on the engine's own data
    Then the command "node experiments/approvals/tests/screens.mjs" passes

  @kind:integration @writes @twin:tidycal @targets:staging-host @ac:AC-W1 @ac:AC-W2 @ac:AC-W3 @ac:AC-W4 @ac:AC-W5 @ac:AC-W8 @ac:AC-V2 @ac:AC-V4 @ac:AC-V5 @ac:AC-V6 @ac:AC-V7 @ac:AC-V8 @ac:AC-L2 @ac:AC-J1 @ac:AC-J3 @ac:AC-J4
  Scenario: On staging, offers go in by both doors, are settled, voted on, booked and published, and leave nothing behind
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh offers" passes

  @kind:unit @readonly @targets:twin @ac:AC-L3 @ac:AC-L4 @ac:AC-L5 @ac:AC-F10
  Scenario: The live deploy only looks unless told, needs the yes to that version, and undoes itself
    Then the command "sh experiments/approvals/tests/live-deploy.sh" passes

  @kind:integration @readonly @targets:twin @ac:AC-B1 @ac:AC-B2 @ac:AC-B3 @ac:AC-B4 @ac:AC-B5 @ac:AC-B6 @ac:AC-B7 @ac:AC-B8 @ac:AC-B9 @ac:AC-B10
  Scenario: On a real throwaway WordPress, something published is taken off the site with a reason, and put back
    Then the command "bash experiments/approvals/tests/wp/run.sh take-down scheduled" passes

  @kind:integration @readonly @targets:twin @ac:AC-J1 @ac:AC-J2 @ac:AC-J3 @ac:AC-J4 @ac:AC-J5 @ac:AC-J6
  Scenario: On a real throwaway WordPress, a class is on the website and TidyCal together, or on neither, whatever changes
    Then the command "bash experiments/approvals/tests/wp/run.sh together" passes

  @kind:integration @readonly @targets:twin @ac:AC-K2 @ac:AC-K3 @ac:AC-K4 @ac:AC-K5 @ac:AC-K6 @ac:AC-K7 @ac:AC-K8 @ac:AC-K9 @ac:AC-K10 @ac:AC-K11
  Scenario: On a real throwaway WordPress, what goes wrong in daily use is seen, said plainly and can be put right
    Then the command "bash experiments/approvals/tests/wp/run.sh production" passes

  @kind:integration @readonly @targets:twin @ac:AC-A19 @ac:AC-A20
  Scenario: On a real throwaway WordPress, a volunteer's role goes to the volunteer, whoever sent the offer in
    Then the command "bash experiments/approvals/tests/wp/run.sh volunteer" passes

  @kind:unit @readonly @targets:twin @ac:AC-F2 @ac:AC-F3
  Scenario: Every site's settings are right, and staging and live differ only where the schema says why
    Then the command "php experiments/approvals/config/check.php" passes

  @kind:integration @readonly @targets:twin @ac:AC-F1 @ac:AC-F4 @ac:AC-F5 @ac:AC-F6 @ac:AC-F7 @ac:AC-F8 @ac:AC-F9 @ac:AC-F11
  Scenario: On a real throwaway WordPress, the settings alone decide who approves, by what rule and what is open
    Then the command "bash experiments/approvals/tests/wp/run.sh config" passes

  @kind:integration @readonly @targets:twin @ac:AC-H1 @ac:AC-H2 @ac:AC-H3 @ac:AC-H4
  Scenario: On a real throwaway WordPress, everything approved is kept a private draft while the setting says draft
    Then the command "bash experiments/approvals/tests/wp/run.sh held" passes

  @kind:integration @readonly @targets:twin @ac:AC-B11 @ac:AC-B12 @ac:AC-B13 @ac:AC-B14
  Scenario: On a real throwaway WordPress, the named administrator undoes anything the committee approved, alone
    Then the command "bash experiments/approvals/tests/wp/run.sh undo" passes

  @kind:unit @readonly @targets:twin @ac:AC-L6
  Scenario: The look at what a visitor sees finds a change, and only a change
    Then the command "sh experiments/approvals/tests/visitor-view.sh" passes

  @kind:unit @readonly @targets:twin @ac:AC-L7
  Scenario: One release puts every part on live and one command takes all of it back
    Then the command "sh experiments/approvals/tests/live-parts.sh" passes

  @kind:unit @readonly @targets:twin @ac:AC-I3
  Scenario: Who may send from the app is a setting
    Then the command "php experiments/approvals/tests/sends.php" passes

  @kind:unit @readonly @targets:twin @ac:AC-I2
  Scenario: The send and vote screens are in the app that main serves
    Then the command "cd experiments/pwa/app && npm run evals -- approvals" passes

  @kind:unit @readonly @targets:twin @ac:AC-G7 @ac:AC-G8
  Scenario: On live the admin tools answer the named account only, and never publish while publishing is held
    Then the command "php capabilities/community-ops/tenant-admin-mcp/tests/live-rules.php" passes
