# The P&C white-label app and the WPCG app on their own subdomains (P-WPCG-10). Criteria in
# experiments/pwa/BRAND-APPS.md. Read only: nothing here signs up, subscribes or posts.
@cap:brand-apps @readonly
Feature: The P&C app and the WPCG app each answer at their own address

  @kind:smoke @tier:smoke @ac:AC-BA1 @targets:pnc-live+pnc-staging
  Scenario: The P&C app opens with the P&C's name
    Given I open the home page
    Then the page shows "WPPS P&C"
    And the page has a main heading
    And the page fits a 390 px wide screen

  @kind:api @tier:smoke @ac:AC-BA2 @targets:pnc-live+pnc-staging
  Scenario: The P&C app's data is the P&C's cut of the WPCG data
    Then "api/health" returns JSON with "rule"
    And "api/health" returns JSON with "counts.events"
    And "api/index" returns JSON with "records.events"
    And "api/index" returns JSON with "home.events"

  @kind:api @tier:smoke @ac:AC-BA3 @targets:pnc-live+pnc-staging
  Scenario: The P&C app installs as its own app
    Then "manifest.webmanifest" returns JSON with "short_name"
    And "icon-192.png" answers 200
    And "icon-512.png" answers 200
    And "apple-touch-icon.png" answers 200
    And "sw.js" answers 200

  @kind:ui-journey @tier:lean @ac:AC-BA4 @targets:pnc-live+pnc-staging
  Scenario: The P&C app's tabs open
    Given I open "events"
    Then the page shows "Events"
    Given I open "ask"
    Then the page shows "Instant answers about P&C events and news"
    Given I open "more"
    Then the page shows "About the P&C"
    And the page shows "Powered by Wentworth Point Community Group"

  @kind:smoke @tier:smoke @ac:AC-BA5 @targets:app-live
  Scenario: The WPCG app opens at its own subdomain
    Given I open the home page
    Then the page shows "WPCG"
    And "api/health" returns JSON with "counts"
    And "manifest.webmanifest" returns JSON with "short_name"
    And "sw.js" answers 200

  @kind:smoke @tier:smoke @ac:AC-BA6 @targets:wpcg-live+wpcg-staging
  Scenario: The WPCG app at /app/ still works as before
    Given I open the home page
    Then the page shows "WPCG"
    And "api/health" returns JSON with "counts"
    And "api/index" returns JSON with "records.plans"

  @kind:api @tier:smoke @ac:AC-BA7 @targets:app-live+pnc-site-live
  Scenario: The website stays on the website's own address
    Then "wp-login.php" redirects to "https://wentworthpointcommunitygroup.com.au/wp-login.php"
    And "wp-admin/" redirects to "https://wentworthpointcommunitygroup.com.au/wp-admin/"
