# Kit criterion ASTRO-1 (layers/stack/astro/layer.yaml).
@cap:platform @readonly
Feature: The static build publishes its index files

  @kind:api @tier:lean @ac:ASTRO-1
  Scenario: The sitemap index and robots.txt answer
    Then "/sitemap-index.xml" answers 200
    And "/robots.txt" answers 200
