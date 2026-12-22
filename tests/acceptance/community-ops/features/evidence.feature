# The Archify diagram and the evidence report (#23).
@cap:evidence @kind:unit @readonly @tier:lean @targets:twin
Feature: The end-to-end design is drawn and evidenced

  @ac:AC-E1
  Scenario: The Archify file passes its checks and draws every layer
    Then the command "python3 tools/archify_check.py design/community-ops/archify/community-ops.architecture.json" passes

  @ac:AC-E2
  Scenario: The evidence report has a verdict and a link for every principle and rule
    Then the command "python3 tools/evidence_check.py design/community-ops/EVIDENCE.md" passes
