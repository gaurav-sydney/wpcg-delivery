# F-96 Tenancy and roles (#17). Two tenants in one install; role and tenant checked in every ability.
@cap:tenancy @kind:api @tier:lean @readonly
Feature: Each tenant's tools are reachable only by that tenant's roles

  @ac:AC-T4 @tier:smoke
  Scenario: A visitor is refused by the PNC server
    When I connect to the "pnc" MCP server as "visitor"
    Then the connection is refused with status 401

  @ac:AC-T4 @tier:smoke
  Scenario: A visitor is refused by the WPCG server
    When I connect to the "wpcg" MCP server as "visitor"
    Then the connection is refused with status 401

  @ac:AC-T2 @ac:AC-T1
  Scenario: A WPCG committee member gets no PNC tools
    Given I am signed in to the "pnc" MCP server as "wpcg_admin"
    When I list the tools
    Then the tools do not include "save-post, trash-post, list-posts"

  @ac:AC-T2
  Scenario: A PNC admin gets no WPCG tools
    Given I am signed in to the "wpcg" MCP server as "pnc_admin"
    When I list the tools
    Then the tools do not include "save-post, list-listings, save-deal, vote"

  @ac:AC-T2
  Scenario: An administrator holds both tenants' tools
    Given I am signed in to the "pnc" MCP server as "administrator"
    When I list the tools
    Then the tools include "save-post, trash-event"

  @ac:AC-T1
  Scenario: A WPCG tool called on the PNC server is refused
    Given I am signed in to the "pnc" MCP server as "administrator"
    When I call the tool "wpcg-admin-save-deal" by its full name with {"business": "X", "title": "Y", "discount": "Z"}
    Then the call is refused with "wrong_tenant"

  @ac:AC-T3
  Scenario: The PNC assistant's key opens only the PNC server
    Given I am signed in to the "pnc" MCP server as "pnc_assistant"
    Then my key is refused by the "wpcg" MCP server
    And my key is refused by the REST route "/wp-json/wp/v2/users/me"

  @ac:AC-T3
  Scenario: The WPCG assistant's key opens only the WPCG server
    Given I am signed in to the "wpcg" MCP server as "wpcg_assistant"
    Then my key is refused by the "pnc" MCP server
    And my key is refused by the REST route "/wp-json/wp/v2/users/me"

  @ac:AC-T5
  Scenario: A WPCG post that names the P&C is not the P&C's
    Given I am signed in to the "pnc" MCP server as "pnc_admin"
    When I call "list-posts" with {"search": "fun run"}
    Then the answer does not list "P&C fun run thanks"
