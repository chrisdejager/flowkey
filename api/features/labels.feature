Feature: US2 — Define labels
  As a DJ I want to define my own labels and link playlists to them, so the app shows how I classify each track — for
  example my rhythms, which I keep in one playlist per rhythm per year.

  Scenario: Several playlists feed one label
    Given the label "Flowing" is linked to "Flowing 2025" and "Flowing 2026"
    And "Track K" is only in "Flowing 2025"
    Then "Track K" shows the label "Flowing"
