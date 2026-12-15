Feature: US1 — Log in with Spotify
  As a DJ I want to log in with my Spotify account, so the app can read and change my playlists.

  Scenario: First login
    Given I am not logged in
    When I log in with Spotify and grant access
    Then I see my playlists
    And the initial indexing starts in the background
