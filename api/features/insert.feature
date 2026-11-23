Feature: US8 — Insert and remove
  As a DJ I want to insert tracks into the source playlist and remove them, with every change in Spotify right away, so
  I can listen to the transition there immediately.

  Scenario: Insert below the selected track
    Given "Track A" is at position 5 and is selected
    And "Track D" is the candidate
    When I click the insert slot below "Track A"
    Then "Track D" is at position 6 in the Spotify playlist without a manual sync
    And "Track D" is the selected track
    And there is no candidate and no insert slot
    And I see suggestions for "Track D"

  Scenario: Spotify refuses a change
    Given Spotify refuses the change
    When I click an insert slot
    Then I see an error message
    And the source playlist in the app equals the Spotify playlist
