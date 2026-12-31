Feature: US11 — Create a playlist
  As a DJ I want to start a new set in Flowkey, so I don't have to make the playlist in Spotify first.

  Scenario: Create an empty playlist
    When I create the playlist "Friday 9.1.2027"
    Then "Friday 9.1.2027" is an empty playlist in Spotify
    And it is open as the source playlist
    And I can pick a first track from my library

  Scenario: Pick the first track
    Given the source playlist is empty
    When I pick "Track A"
    Then "Track A" is at position 1 in the Spotify playlist
    And "Track A" is the selected track
