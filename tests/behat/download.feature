@dataformat @dataformat_docx
Feature: Download table data as a Word document
  In order to edit or print a Moodle report in Word
  As a teacher or manager
  I need a Word option wherever Moodle offers table downloads

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | user1    | Ana       | Lopez    |
    And the following "core_reportbuilder > Reports" exist:
      | name         | source                                   |
      | Report users | core_user\reportbuilder\datasource\users |

  Scenario: The report download menu offers Word and returns a Word file
    When I am on the "Report users" "reportbuilder > View" page logged in as "admin"
    Then the "Download table data as" select box should contain "Microsoft Word (.docx)"
    And I set the field "Download table data as" to "Microsoft Word (.docx)"
    And I press "Download"

  Scenario: Administrators can see the format among the data formats
    When I log in as "admin"
    And I navigate to "Plugins > Data formats > Manage data formats" in site administration
    Then I should see "Microsoft Word (.docx)"
