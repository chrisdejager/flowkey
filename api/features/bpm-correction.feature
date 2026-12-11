Feature: US10 — Correct a BPM
  As a DJ I want to correct a BPM that is half or double the real one, so the app shows and matches the track at the
  tempo I dance to.

  Scenario: A corrected track becomes a match
    Given "Track A" is selected at 8A and 120 BPM
    And "Track P" is in 8A at 61 BPM, half its real tempo
    Then "Track P" is no match
    When I double the BPM of "Track P"
    Then "Track P" is a match at 122 BPM, marked as corrected
