Feature: US7 — Play and control
  As a DJ I want to play any track from the lists and control it from the app, with the sound going through my usual
  setup.

  Scenario: Play a track from the source playlist
    Given Spotify is active on my laptop
    And "Track A" is in my source playlist
    When I click play on "Track A" in the source playlist
    Then "Track A" plays in Spotify on my laptop
    And it plays as part of the source playlist, so my transitions follow

  Scenario: No active Spotify device
    Given Spotify is not open on any of my devices
    When I click play on "Track D"
    Then I see a message to open Spotify
    And Spotify played nothing

  Scenario: Back from Spotify, the bar shows what plays
    Given Spotify is active on my laptop
    And "Track A" is in my source playlist
    And "Track A" has been playing in Spotify for a minute
    When I come back to Flowkey
    Then the player bar shows "Track A" playing, a minute in

  Scenario: Play on another device
    Given Spotify is active on my laptop
    And "Track A" is in my source playlist
    And "Track A" has been playing in Spotify for a minute
    When I open the device list
    Then it lists "Fake laptop" as the one it plays on, "Fake phone", and "Fake TV" that takes no commands
    When I choose "Fake phone"
    And I come back to Flowkey
    Then the player bar shows "Track A" playing on "Fake phone", a minute in
