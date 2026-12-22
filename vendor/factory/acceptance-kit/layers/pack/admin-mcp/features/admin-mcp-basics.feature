# Generic checks for any delivery that serves admin tools over MCP. The delivery's suite names its servers.
@cap:admin-mcp @kind:api @readonly
Feature: An admin MCP server refuses strangers and previews before it saves

  @tier:smoke @ac:AMCP-1
  Scenario: Every MCP server refuses a caller with no key
    Then every MCP server refuses a caller with no key

  @tier:lean @ac:AMCP-2
  Scenario: Every write tool the first server lists has a confirm switch
    Given I am signed in to the first MCP server as its first admin role
    When I list the tools
    Then every write tool has a confirm input
