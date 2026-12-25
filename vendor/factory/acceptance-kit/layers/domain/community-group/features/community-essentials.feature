# Kit criterion COM-1 (layers/domain/community-group/layer.yaml).
@cap:website @readonly
Feature: A visitor finds what's on and how to join

  @kind:ui-journey @tier:smoke @ac:COM-1
  Scenario: Events, news, join and contact each open with a heading
    Given I open the events page
    Then the page has a main heading
    When I open the news page
    Then the page has a main heading
    When I open the join page
    Then the page has a main heading
    When I open the contact page
    Then the page has a main heading
