# Criterion AC-M3 from specs/membership-and-portal/L1.md (PR #1).
@cap:membership @readonly
Feature: The member portal is for members only

  @kind:ui-journey @tier:smoke @ac:AC-M3
  Scenario: A visitor who opens the member portal is asked to sign in
    Given I open "/member-portal/"
    Then the page asks me to sign in
