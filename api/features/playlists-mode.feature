Feature: US6 — Mode Playlists
  As a DJ I want to see which playlists — mostly earlier sets — contain the selected track and what surrounded it, so I
  can reuse tracks that work well together.

  Scenario: Playlists of a track, alphabetically
    Given "Track A" is in "Perjantaitanssit 12.9.2025", "Flowing" and "Favourites"
    When I select "Track A" in mode "Playlists"
    Then I see 3 playlists in this order: "Favourites", "Flowing", "Perjantaitanssit 12.9.2025"
    And each shows the position of "Track A" and its track count

  Scenario: Take over a sequence from an earlier set
    Given "Perjantaitanssit 12.9.2025" is open around "Track A"
    And "Track E" and "Track F" follow "Track A" there
    When I insert "Track E" below "Track A"
    Then "Track E" is the selected track
    And "Perjantaitanssit 12.9.2025" stays open around "Track E"
    When I insert "Track F" below "Track E"
    Then the source playlist contains "Track A", "Track E", "Track F" in that order
