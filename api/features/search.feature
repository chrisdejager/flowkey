Feature: US12 — Search my library
  As a DJ I want to find a track by its title or artist, also when it does not match by key or BPM.

  Scenario: Search ignores key and BPM
    Given the selected track is 8A at 110 BPM
    And "Track P" by "Nomad Choir" is in my library, in 3B at 90 BPM
    When I search my library for "nomad track"
    Then I see "Track P"
    And I can make it the candidate

  Scenario: A track that is in the source playlist already
    Given "Track B" is in the source playlist
    When I search my library for "Track B"
    Then "Track B" says it is in the source playlist
