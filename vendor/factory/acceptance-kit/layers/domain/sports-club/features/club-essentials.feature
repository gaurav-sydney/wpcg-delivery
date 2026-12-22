# Kit criterion SC-1 (layers/domain/sports-club/layer.yaml).
@cap:website @readonly
Feature: A visitor finds the club's essentials

  @kind:ui-journey @tier:smoke @ac:SC-1
  Scenario: Programs, timetable, fees, news and contact are each one click from the menu
    Given I open the programs page
    Then the page has a main heading
    When I open the timetable page
    Then the page has a main heading
    When I open the memberships page
    Then the page has a main heading
    When I open the news page
    Then the page has a main heading
    When I open the contact page
    Then the page has a main heading
