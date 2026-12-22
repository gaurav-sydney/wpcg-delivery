# Kit criterion NL-1 (layers/pack/newsletter/layer.yaml).
@cap:newsletter @readonly
Feature: A reader can find the newsletter sign-up

  @kind:ui-journey @tier:lean @ac:NL-1
  Scenario: The sign-up form is on the page
    Given I open the signup page
    Then the page offers a newsletter sign-up
