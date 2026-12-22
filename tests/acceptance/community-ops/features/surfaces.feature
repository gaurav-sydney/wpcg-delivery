# F-101 The app's Manage screen and the site chatbot on the same abilities (#22).
@cap:surfaces @tier:lean
Feature: Every surface uses the same tools, per tenant and role

  @kind:ui-journey @readonly @targets:twin @ac:AC-U1
  Scenario: A P&C admin's Manage screen lists P&C items and previews a change
    Given I open "app/manage/?tenant=pnc&as=pnc_admin"
    Then the page does not show "Bay Run clean-up day thanks"
    And the page shows "P&C Christmas raffle winners"
    When I press "Preview" on "P&C Christmas raffle winners"
    Then the page shows "Nothing is saved until you confirm"

  @kind:visual @readonly @targets:twin @ac:AC-U3
  Scenario: The Manage screen holds at phone and desktop widths
    Given I open "app/manage/?tenant=wpcg&as=wpcg_admin"
    Then the page fits a 390 px wide screen
    And the page fits a 1280 px wide screen

  @kind:integration @readonly @targets:staging-host @ac:AC-U1 @ac:AC-U2
  Scenario: On staging, the Manage screen and both apps answer for their tenant
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh surfaces" passes

  @kind:integration @readonly @targets:staging-host @ac:AC-X1 @ac:AC-X2
  Scenario: On staging, each site assistant answers from its own tenant's items and has no write tools
    Then the command "sh tests/acceptance/community-ops/staging/run-check.sh chatbot" passes
