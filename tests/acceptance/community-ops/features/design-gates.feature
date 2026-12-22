# The design gates (#16): the design is checked by script before a line of server code. Run anywhere the repo is.
@cap:design-pack @kind:unit @readonly @tier:smoke @targets:twin
Feature: The design is complete and consistent before it is built

  @ac:AC-Y1 @ac:AC-Y2 @ac:AC-Y3 @ac:AC-Y4 @ac:AC-Y6
  Scenario: The design check finds nothing and the compiled contract is current
    Then the command "python3 tools/design_check.py --check-built" passes

  @ac:AC-Y5
  Scenario: The design check's must-fail examples still fail
    Then the command "python3 -m pytest -q tools/tests/test_design_check.py" passes
