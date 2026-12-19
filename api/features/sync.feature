Feature: US9 — Sync
  As a DJ I want changes I make in Spotify to come through by themselves, and to be able to refresh myself.

  Scenario: Refresh the source playlist on return
    Given I removed "Track D" from the source playlist in Spotify
    When I switch back to the app
    Then the app compares the playlist's snapshot id and tracks with Spotify
    And "Track D" is no longer in the source playlist
