@local @local_darimaa @_file_upload
Feature: Admission form and applicant work
  In order to take repetitive admission work off staff
  As a visitor I send the admission form, and as admissions staff I find the applicant and record my call

  Background:
    Given the following "local_darimaa > majors" exist:
      | name             | shortname |
      | Invented Tourism | TOUR      |
    And the following config values are set as admin:
      | admissionsopen | 1    | local_darimaa |
      | admissionyear  | 2026 | local_darimaa |
    And the following "users" exist:
      | username | firstname | lastname |
      | staff1   | Saraa     | Staffova |
    And the following "role assigns" exist:
      | user   | role    | contextlevel | reference |
      | staff1 | manager | System       |           |

  Scenario: A visitor sends the form with a certificate, and staff add a note and mark the chance
    When I visit "/local/darimaa/apply.php"
    And I set the following fields to these values:
      | Last name  | Boldova          |
      | First name | Anu              |
      | Phone      | 0000 1111        |
      | Major      | Invented Tourism |
      | id_consent | 1                |
    And I attach the admission fixture "score.pdf"
    And I press "Send"
    Then I should see "Thank you. Your form was sent."
    And I should not see "Boldova"

    When I log in as "staff1"
    And I visit "/local/darimaa/applicants.php"
    And I set the field "Name or phone" to "Boldova"
    And I press "Filter"
    And I click on "Boldova Anu" "link"
    Then I should see "score.pdf"
    And I should see "0000 1111"
    When I set the field "Chance of enrolment" to "High"
    And I press "Save changes"
    Then I should see "Chance of enrolment: Not set → High"
    When I set the field "Result of the call" to "Reached"
    And I set the field "Note" to "Will bring the original certificate."
    And I press "Add the note"
    Then I should see "The note was added."
    And I should see "Will bring the original certificate."
    And I should see "Saraa Staffova"
