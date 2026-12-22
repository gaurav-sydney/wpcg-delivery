# Kit criteria BLOG-1 and BLOG-2 (layers/domain/publication/layer.yaml).
@cap:content @readonly
Feature: A reader finds the posts

  @kind:ui-journey @tier:smoke @ac:BLOG-1
  Scenario: The home page leads to a post and to About
    Given I open the home page
    Then the page links to a post
    When I open the about page
    Then the page has a main heading

  @kind:content @tier:lean @ac:BLOG-2
  Scenario: The feed lists the posts
    Then "/rss.xml" is a feed with at least 1 item
