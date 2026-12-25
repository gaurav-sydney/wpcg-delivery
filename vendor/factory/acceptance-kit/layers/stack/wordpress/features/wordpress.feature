# Kit criteria WP-1 and WP-2 (layers/stack/wordpress/layer.yaml).
@cap:platform @readonly
Feature: WordPress answers the way the factory expects

  @kind:api @tier:smoke @ac:WP-1
  Scenario: The REST API answers
    Then the WordPress REST API answers

  @kind:api @tier:lean @ac:WP-2
  Scenario: The sitemap index answers
    Then "/wp-sitemap.xml" answers 200
