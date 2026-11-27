Feature: US5 — Show and filter labels
  As a DJ I want to see the labels of each suggestion, and limit suggestions to one or more labels.

  Scenario: Filter on multiple labels
    Given "Track D" is in a label playlist of "Staccato"
    And "Track E" is in a label playlist of "Flowing"
    And "Track G" is in a label playlist of "Lyrisch"
    And "Track F" is in no label playlist
    When I select the labels "Flowing" and "Lyrisch" in the filter
    Then the suggestions only contain tracks with "Flowing" or "Lyrisch"
    And tracks without a label are hidden
