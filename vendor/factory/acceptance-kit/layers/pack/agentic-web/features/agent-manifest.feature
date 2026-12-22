# Kit criteria AGW-1 and AGW-2 (layers/pack/agentic-web/layer.yaml).
@cap:agentic-web @readonly
Feature: Agents on other sites can find this site's agents

  @kind:api @tier:lean @ac:AGW-1
  Scenario: The agent manifest is published
    Then the site publishes its agent manifest

  @kind:api @tier:lean @ac:AGW-2 @targets:live+staging
  Scenario: Other sites can read the agent manifest
    Then other sites can read the agent manifest
