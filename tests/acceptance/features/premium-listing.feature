# Premium business listing page (F-33, P-WPCG-10). Criteria AC-D9 to AC-D16 in specs/directory-and-offers/L1.md.
# Staging only: the premium page is not on live. Little Rainbow Makers is the demo listing, with demo mode on.
# Plugin-level checks (schema, FAQs, hidden sections, phone format) are unit tests in
# capabilities/directory/premium-listing/tests/unit.php and the staging check tests/staging-check.php.
@cap:directory @readonly @targets:staging
Feature: A premium business listing page

  Background:
    Given I open "/directory/business/little-rainbow-makers/"

  @kind:ui-journey @tier:lean @ac:AC-D9
  Scenario: The listing opens as a premium page with its real contact details
    Then the page has a main heading
    And the page shows "Little Rainbow Makers"
    And the page shows "Art and Craft Classes in Wentworth Point"
    And the page shows "0480 147 972"
    And the page shows "thelittlerainbowmakers@gmail.com"
    And the page links to "https://www.instagram.com/thelittlerainbowmakers/"
    And the page shows "Get directions"

  @kind:content @tier:lean @ac:AC-D4 @ac:AC-D11
  Scenario: A service-area listing shows its suburb, not a street
    Then the page shows "Wentworth Point NSW 2127"

  @kind:content @tier:lean @ac:AC-D10
  Scenario: In demo mode the sections with no details yet are labelled as samples
    Then the page shows "Sample: opening hours"
    And the page shows "Sample: photo gallery"
    And the page shows "Sample: Google reviews"

  @kind:content @tier:lean @ac:AC-D12
  Scenario: The questions answered on the page come from the listing
    Then the page shows "Where is Little Rainbow Makers based?"
    And the page shows "How do I contact Little Rainbow Makers?"

  @kind:content @tier:lean @ac:AC-D14
  Scenario: A description the business has not approved is shown only as a labelled draft
    Then the page shows "Draft description, waiting for Little Rainbow Makers to approve it"

  @kind:content @tier:lean @ac:AC-D13 @ac:AC-D17
  Scenario: The page offers a QR code and shows the business's community events
    Then the page shows "Scan to open this page"
    And the page shows "Download QR code"
    And the page links to "/event/little-rainbow-makers-art-classes/"

  @kind:visual @tier:lean @ac:AC-D15
  Scenario: The premium page fits a phone and its links all work
    Then the page fits a 390 px wide screen
    And every link in the page's main content answers
