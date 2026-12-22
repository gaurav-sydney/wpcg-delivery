@cap:website @readonly
Feature: Example delivery checks

  @kind:api @tier:smoke @ac:AC-1
  Scenario: The privacy page answers
    Then "/privacy/" answers 200

  @kind:api @tier:lean @ac:AC-2
  Scenario: Old author links go home
    Then "/?author=1" redirects to "/"

  @kind:content @tier:full @ac:AC-2
  Scenario: Only in a full run
    Then "/privacy/" answers 200

  @kind:integration @tier:lean @ac:AC-1 @writes @twin:sendfox
  Scenario: A writing check
    Then "/privacy/" answers 200
