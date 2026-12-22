# Kit criteria BASE-1 and BASE-2 (layers/base/layer.yaml). Every delivery runs these.
@cap:site @readonly
Feature: The site is up and readable on a phone

  @kind:smoke @tier:smoke @ac:BASE-1
  Scenario: The home page opens with a heading
    Given I open the home page
    Then the page has a main heading

  @kind:visual @tier:smoke @ac:BASE-2
  Scenario: The home page fits a phone
    Given I open the home page
    Then the page fits a 390 px wide screen
