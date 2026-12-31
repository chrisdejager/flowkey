Feature: US13 — Move a track
  As a DJ I want to change the order of my set in Flowkey, with my other transitions intact.

  Scenario: Move a track
    Given the source playlist holds "Track A", "Track B" and "Track C" in that order
    When I move "Track C" to position 1
    Then the Spotify playlist holds "Track C", "Track A" and "Track B" in that order
    And the selected track is still selected

  Scenario: The playlist changed in Spotify meanwhile
    Given "Track B" was removed in Spotify after I opened the source playlist
    When I move "Track C" to position 1
    Then I see that the playlist changed and that I can try again
    And the source playlist in the app equals the Spotify playlist
