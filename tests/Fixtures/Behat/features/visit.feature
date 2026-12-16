Feature: Visit
  In order to be counted
  As a visitor
  I want each visit counted

  Background:
    Given grace has visited 1 time

  Scenario: Each visit is counted
    Given ada has visited 2 times
    When ada visits
    Then it is visit number 3
    And ada has 3 visits counted

  Scenario: Visits from a table
    Given these visits were counted:
      | name | times |
      | ada  | 2     |
      | alan | 1     |
    When alan visits
    Then it is visits number 2

  # a comment between scenarios
  @tagged
  Scenario: A visit with a note
    When "ada lovelace" visits, writing:
      """
      Hello
        there
      """
    Then ada lovelace has 1 visit counted

  Scenario Outline: The first visit is number 1
    When <name> visits
    Then it is visit number <number>

    Examples:
      | name  | number |
      | ada   | 1      |
      | grace | 2      |
