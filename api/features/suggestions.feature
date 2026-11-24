Feature: US4 — Mode Suggestions
  As a DJ I want to see tracks from all my Liked songs that fit harmonically and in tempo, with key, BPM and labels,
  my most recent finds first.

  Scenario: Only matches within the limits
    Given the selected track is 8A at 110 BPM
    Then the suggestions only contain tracks in 8A, 7A, 9A or 8B
    And only tracks between 100 and 120 BPM

  Scenario: Newest finds first
    Given "Track L" was found on 3 March 2026 and "Track M" on 12 October 2026
    And both match the selected track
    Then "Track M" is above "Track L"
    And "Track M" shows the year 2026

  Scenario: A classic keeps the year it was found
    Given "Track N" was added to "Flowing 2023" in 2023 and to "Flowing 2026" in 2026
    Then "Track N" shows the year 2023
