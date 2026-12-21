# The P&C site on pnc.<WPCG domain> (P-WPCG-11): the WPCG site with the P&C's name, logo, colours and items only.
# Criteria in experiments/pwa/PNC-SITE.md. Read only. Staging shows it after ?wpcg_brand=pnc (a cookie for that browser).
@cap:pnc-site @readonly
Feature: The P&C site is the WPCG site for the P&C's items

  @kind:smoke @tier:smoke @ac:AC-BS1 @targets:pnc-site-live
  Scenario: The P&C home page has the WPCG hero with the P&C's words
    Given I open the home page
    Then the page shows "Your P&C Hub"
    And the page shows "Powered by Wentworth Point Community Group"
    And the page shows "What’s on at our school"
    And the page shows "Latest from the P&C"
    And the page fits a 390 px wide screen

  @kind:smoke @tier:smoke @ac:AC-BS1 @targets:pnc-site-staging
  Scenario: The P&C home page shows on staging after the preview switch
    Given I open "?wpcg_brand=pnc"
    Then the page shows "Your P&C Hub"
    And the page shows "Latest from the P&C"

  @kind:content @tier:lean @ac:AC-BS2 @targets:pnc-site-live
  Scenario: The P&C's events and news show on its site
    Given I open the home page
    Then the page shows "WPPS Summer Fair 2026"
    And the page shows "Election Day BBQ"
    Given I open "community-news/"
    Then the page shows "Mother’s Day Breakfast at Wentworth Point Public School"

  @kind:api @tier:smoke @ac:AC-BS3 @targets:pnc-site-live
  Scenario: WPCG's own pages open on the WPCG site
    Then "join-wpcg/" redirects to "https://wentworthpointcommunitygroup.com.au/join-wpcg/"
    And "local-deals/" redirects to "https://wentworthpointcommunitygroup.com.au/local-deals/"

  @kind:api @tier:smoke @ac:AC-BS4 @targets:pnc-site-live
  Scenario: The P&C app lives at /app/ and the old root copy removes itself
    Then "app/" answers 200
    And "app/api/health" returns JSON with "rule"
    And "sw.js" answers 200

  @kind:agentic @tier:lean @ac:AC-BS5 @targets:pnc-site-live
  Scenario: The site assistant is the P&C's
    Given I open the home page
    Then the page shows "Ask the P&C"

  @kind:smoke @tier:smoke @ac:AC-BS6 @targets:wpcg-site-live
  Scenario: The WPCG home page is unchanged
    Given I open the home page
    Then the page shows "Wentworth Point Community Hub"
    And the page shows "Ask WPCG"
