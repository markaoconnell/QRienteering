<?php
require '../OMeetCommon/common_routines.php';
require '../OMeetCommon/validation_routines.php';
require '../OMeetMgmt/teams_common.php';

ck_testing();

echo get_web_page_header(true, false, false);

$output_string = "";
$error_string = "";

function relay_html($string) {
  return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}


/*
 * Validate uploaded relay teams CSV.
 *
 * CSV fields:
 *   class, team_number, team_name, leg, si_unit
 *
 * No header row is permitted.
 */
function validate_relay_teams_csv($filename) {

  $errors = array();
  $teams = array();
  $si_units = array();
  $class_leg_counts = array();
  $validated_rows = array();
  $header_row_detected = false;

  $handle = fopen($filename, "r");

  if ($handle === false) {
    return array(
      "errors" => array("Unable to open uploaded CSV file."),
      "rows" => array()
    );
  }

  $line_number = 0;

  while (($row = fgetcsv($handle)) !== false) {

    $line_number++;

    // Ignore completely blank lines.
    if ($row === array(null) || $row === false) {
      continue;
    }

    // Remove UTF-8 BOM if present.
    if ($line_number == 1 && isset($row[0])) {
      $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
    }

    $row = array_map('trim', $row);

    $row_is_valid = true;
    $row_errors = array();

    if (count($row) != 5) {

      $row_errors[] = "Expected 5 fields, found " . count($row) . ".";
      $row_is_valid = false;

    }
    else {

      $class = $row[0];
      $team_number = $row[1];
      $team_name = $row[2];
      $leg = $row[3];
      $si_unit = $row[4];

      if ($class == "") {

        $row_errors[] = "Class cannot be blank.";
        $row_is_valid = false;

      }
      else {

        $validation_result = validate_class($class);

        if ($validation_result != "") {
          $row_errors[] = $validation_result;
          $row_is_valid = false;
        }

      }

      if ($team_number == "") {

        $row_errors[] = "Team number cannot be blank.";
        $row_is_valid = false;

      }

      if (!preg_match('/^[1-9][0-9]*$/', $leg)) {

        $row_errors[] = "Leg must be a positive integer.";
        $row_is_valid = false;

      }

      if ($si_unit == "") {

        $row_errors[] = "SI unit cannot be blank.";
        $row_is_valid = false;

      }
      else {

        $validation_result = validate_stick($si_unit);

        if ($validation_result != "") {
          $row_errors[] = $validation_result;
          $row_is_valid = false;
        }

      }
    }

    if (!$row_is_valid) {

      if ($line_number != 1) {
        foreach ($row_errors as $error) {
          $errors[] = "Line {$line_number}: {$error}";
        }
      }
      else {
        $header_row_detected = true;
      }

      continue;
    }

    // All five fields have passed basic validation.
    $team_key = $class . "\0" . $team_number;

    if (!isset($teams[$team_key])) {

      $teams[$team_key] = array(
        "class" => $class,
        "team_number" => $team_number,
        "team_name" => $team_name,
        "legs" => array()
      );

    }
    else if ($teams[$team_key]["team_name"] !== $team_name) {

      $errors[] = "Line {$line_number}: Team name is inconsistent " .
                  "for {$class} team {$team_number}.";

      continue;
    }

    // No duplicate leg assignments.
    if (isset($teams[$team_key]["legs"][$leg])) {

      $errors[] = "Line {$line_number}: {$class} team {$team_number} " .
                  "has leg {$leg} assigned more than once.";

      continue;
    }

    // An SI unit can only be assigned once in the entire upload.
    if (isset($si_units[$si_unit])) {

      $errors[] = "Line {$line_number}: SI unit {$si_unit} is already " .
                  "assigned to {$si_units[$si_unit]}.";

      continue;
    }

    $si_units[$si_unit] = "{$class} team {$team_number}, leg {$leg}";

    $teams[$team_key]["legs"][$leg] = $si_unit;

    if (!isset($class_leg_counts[$class])) {

      $class_leg_counts[$class] = (int)$leg;

    }
    else {

      $class_leg_counts[$class] = max(
        $class_leg_counts[$class],
        (int)$leg
      );

    }

    $validated_rows[] = array(
      "class" => $class,
      "team_number" => $team_number,
      "team_name" => $team_name,
      "leg" => (int)$leg,
      "si_unit" => $si_unit
    );
  }

  fclose($handle);

  // Every team in a class must have the same number of legs.
  foreach ($teams as $team) {

    $class = $team["class"];
    $team_number = $team["team_number"];
    $expected_legs = $class_leg_counts[$class];

    for ($leg = 1; $leg <= $expected_legs; $leg++) {

      if (!isset($team["legs"][$leg])) {

        $errors[] = "{$class} team {$team_number}: Missing leg {$leg}.";

      }
    }

    if (count($team["legs"]) != $expected_legs) {

      $errors[] = "{$class} team {$team_number}: Incorrect number of legs.";

    }
  }

  return array(
    "errors" => $errors,
    "rows" => $validated_rows,
    "team_count" => count($teams),
    "si_count" => count($si_units),
    "class_leg_counts" => $class_leg_counts,
    "header_detected" => $header_row_detected
  );
}


// ------------------------------------------------------------
// Identify event
// ------------------------------------------------------------

if (isset($_GET["key"])) {
  $key = $_GET["key"];
}
else if (isset($_POST["key"])) {
  $key = $_POST["key"];
}
else {
  $key = "";
}

if (!key_is_valid($key)) {
  error_and_exit("No such access key, are you using an authorized link?\n");
}

if (!is_dir(get_base_path($key))) {
  error_and_exit("No directory found for events.\n");
}

if (isset($_GET["event"])) {
  $event = $_GET["event"];
}
else if (isset($_POST["event"])) {
  $event = $_POST["event"];
}
else {
  $event = "";
}

$event_path = get_event_path($event, $key, "..");

if (!is_dir($event_path)) {
  error_and_exit("No event directory found.\n");
}

if (isset($_GET["show_config"])) {
  $show_config = ($_GET["show_config"] != "");
}
else {
  $show_config = false;
}

// ------------------------------------------------------------
// Handle team configuration upload
// ------------------------------------------------------------

if (isset($_POST["upload_relay_teams"])) {

  if (!isset($_FILES["relay_teams_file"]) ||
      $_FILES["relay_teams_file"]["error"] != UPLOAD_ERR_OK) {

    $error_string .= "<p>There was an error uploading the CSV file.";
  }
  else {

    $validation = validate_relay_teams_csv(
      $_FILES["relay_teams_file"]["tmp_name"]
    );

    if (count($validation["errors"]) > 0) {
      $error_string .= "<p><strong>Team configuration was not saved. " .
                       "Please correct the following errors:</strong>";

      $error_string .= "<ul>";
      foreach ($validation["errors"] as $error) {
        $error_string .= "<li>" . relay_html($error) . "</li>";
      }

      $error_string .= "</ul>";
    }
    else if (count($validation["rows"]) == 0) {
      $error_string .= "<p>No team assignments were found in the CSV file.";
    }
    else {

      if ($validation["header_detected"]) {
        $error_string .= "<p>Header row detected in file and ignored.\n";
      }

      $team_file = "{$event_path}/relay_teams.csv";

      // Create temporary file in event directory.
      $temporary_file = tempnam($event_path, ".relay_teams_");

      if ($temporary_file === false) {
        $error_string .= "<p>Unable to create temporary team configuration file.";
      }
      else {
        $handle = fopen($temporary_file, "w");
        if ($handle === false) {
          unlink($temporary_file);
          $error_string .= "<p>Unable to open temporary team configuration file.";
        }
        else {
          // Write named fields, with no header row.
          // Each record is one line, matching event_management.php.

          foreach ($validation["rows"] as $row) {

            $entry_string =
              "class:{$row["class"]};" .
              "team_number:{$row["team_number"]};" .
              "team_name:{$row["team_name"]};" .
              "leg:{$row["leg"]};" .
              "si_unit:{$row["si_unit"]};";

            fwrite($handle, $entry_string . "\n");
          }

          fclose($handle);

          if (!rename($temporary_file, $team_file)) {
            unlink($temporary_file);
            $error_string .= "<p>Unable to save relay team configuration.";
          }
          else {
            $output_string .= "<p><strong>Relay team configuration successfully uploaded.</strong>";
            $output_string .= "<p>Teams: " . $validation["team_count"];
            $output_string .= "<p>Competitors: " . $validation["si_count"];
            $output_string .= "<p>Legs per class:";
            $output_string .= "<ul>";

            foreach ($validation["class_leg_counts"] as $class => $legs) {
              $output_string .= "<li>" . relay_html($class) .
                                ": {$legs} legs</li>";
            }

            $output_string .= "</ul>";

          }
        }
      }
    }
  }
}

function display_teams_config($team_file) {
  $config = read_relay_team_members($team_file);

  $teams_config_output = "";
  foreach ($config as $team_key => $team_info) {
    $teams_info_array = array();
    $teams_info_array[] = $team_info["class"];
    $teams_info_array[] = $team_info["team_number"];
    $teams_info_array[] = $team_info["team_name"];
    $this_team_info = implode(",", $teams_info_array);
    foreach ($team_info["members"] as $leg_num => $team_leg_runner) {
      $teams_config_output .= "<br>{$this_team_info},{$leg_num}," . $team_leg_runner["si_stick"] . "\n";
    }

  }
  return($teams_config_output);
}


// ------------------------------------------------------------
// Display team management page
// ------------------------------------------------------------

if ($output_string != "") {
  echo $output_string . "<hr>";
}

if ($error_string != "") {
  echo $error_string . "<hr>";
}

$team_file = "{$event_path}/relay_teams.csv";

if (file_exists($team_file)) {
  echo "<p>A <a href=\"./relay_team_management.php?show_config=1&key={$key}&event={$event}\">relay team configuration</a> currently exists.";
  if ($show_config) {
    $team_config_string = display_teams_config($team_file);
    echo "<hr>{$team_config_string}<hr>\n";
  }
}
else {
  echo "<p>No relay team configuration has been uploaded yet.";
}

$current_event_name = file_get_contents("{$event_path}/description");

echo "<p>Relay team management: <strong>" .
     relay_html($current_event_name) . "</strong>";

echo "<hr>";

echo "<p>Upload relay team configuration";

echo "<p>CSV format: comma-separated fields.";

echo "<p>Field order:";

echo "<ul>";
echo "<li>Class";
echo "<li>Team number";
echo "<li>Team name (optional)";
echo "<li>Leg";
echo "<li>SI unit";
echo "</ul>";

echo "<p>Example upload file:";

echo "<pre>";
echo "M21,1,Fast Runners,1,1234567\n";
echo "M21,1,Fast Runners,2,2345678\n";
echo "M21,1,Fast Runners,3,3456789\n";
echo "M21,2,The Navigators,1,4567890\n";
echo "M21,2,The Navigators,2,5678901\n";
echo "M21,2,The Navigators,3,6789012\n";
echo "</pre>";

echo "<form action=\"./relay_team_management.php\" method=\"post\" enctype=\"multipart/form-data\">";
echo "<input type=\"hidden\" name=\"key\" value=\"" .
     relay_html($key) . "\">";
echo "<input type=\"hidden\" name=\"event\" value=\"" .
     relay_html($event) . "\">";

echo "<p>File to upload: ";
echo "<input type=\"file\" name=\"relay_teams_file\" accept=\".csv\" required>";
echo "<p><input type=\"submit\" name=\"upload_relay_teams\" value=\"Upload relay teams\">";
echo "</form>";

echo get_web_page_footer();
?>
