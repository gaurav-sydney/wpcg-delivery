# Broad checks of what a visitor reads, one scenario per feature. Criteria from the specs in PR #1.
@cap:website @readonly
Feature: A visitor's links all lead somewhere

  @kind:ui-journey @tier:lean @ac:AC-W3
  Scenario: Every card and link on the home page opens a working page
    Given I open the home page
    Then every link in the page's main content answers

  @kind:ui-journey @tier:lean @ac:AC-W4
  Scenario: The Local Guide links to working topic pages
    Given I open "/local-guide/"
    Then every link in the page's main content answers

  @kind:ui-journey @tier:lean @ac:AC-W6
  Scenario: The join page's routes all work
    Given I open the join page
    Then every link in the page's main content answers

  @kind:content @tier:lean @ac:AC-W5
  Scenario: The newsletters page opens
    Given I open "/newsletters/"
    Then the page has a main heading

  @kind:content @tier:lean @ac:AC-D5
  Scenario: Local Deals opens
    Given I open "/local-deals/"
    Then the page has a main heading
