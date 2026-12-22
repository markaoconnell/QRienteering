<?php
require '../OMeetCommon/common_routines.php';
require '../OMeetCommon/nre_routines.php';
require '../OMeetCommon/validation_routines.php';
require '../OMeetWithMemberList/preregistration_routines.php';

ck_testing();

$output_string = "";

echo get_web_page_header(true, false, false);

$verbose = isset($_GET["verbose"]);

$found_error = false;
$error_string = "";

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
  error_and_exit("No such access key \"$key\", are you using an authorized link?\n");
}

if (!is_dir(get_base_path($key))) {
  error_and_exit("No directory found for events, is your key \"{$key}\" valid?\n");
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
  error_and_exit("No event directory found, is \"{$event}\" from a valid link?\n");
}

if (isset($_GET["remove_preregistrations"]) && ($_GET["remove_preregistrations"] != "")) {
  disable_preregistration($event, $key);

  if (preregistrations_allowed($event, $key)) {
    $error_string .= "<p>Error disabling preregistrations, ask the site administrator to handle.\n";
  }
  else {
    $output_string .= "<p>Preregistrations successfully disabled.";
  }
}

$header_line_detected = false;
$is_first_entry = true;

if (isset($_POST["upload_preregistrants"])) {

  $good_entries = array();

  if ($_FILES["prereg_file"]["size"] > 0) {

    $prereg_file = file($_FILES["prereg_file"]["tmp_name"], FILE_IGNORE_NEW_LINES);

    $prereg_entries = array_map(function ($elt) {
      return (explode(",", $elt));
    }, $prereg_file);

    $validators = array(
      array("offset" => 0, "field_name" => "first_name", "validator" => "validate_name", "optional" => false),
      array("offset" => 1, "field_name" => "last_name", "validator" => "validate_name", "optional" => false),
      array("offset" => 2, "field_name" => "course", "validator" => "validate_course", "optional" => true),
      array("offset" => 3, "field_name" => "start_time", "validator" => "validate_start_time", "optional" => true, "colon_xlate" => "."),
      array("offset" => 4, "field_name" => "stick", "validator" => "validate_stick", "optional" => true),
      array("offset" => 5, "field_name" => "cell_phone", "validator" => "validate_cell_phone", "optional" => true),
      array("offset" => 6, "field_name" => "email_address", "validator" => "validate_email", "optional" => true),
      array("offset" => 7, "field_name" => "club_name", "validator" => "validate_name", "optional" => true),
      array("offset" => 8, "field_name" => "waiver_signed", "validator" => "validate_waiver", "optional" => true),
      array("offset" => 9, "field_name" => "birth_year", "validator" => "validate_birth_year", "optional" => true),
      array("offset" => 10, "field_name" => "gender", "validator" => "validate_gender", "optional" => true),
      array("offset" => 11, "field_name" => "class", "validator" => "validate_class", "optional" => true),
      array("offset" => 12, "field_name" => "award_eligibility", "validator" => "validate_award_eligibility", "optional" => true)
    );

    foreach ($prereg_entries as $this_entry) {

      $entry_is_ok = true;
      $entry_string = "";

      foreach ($validators as $field_validator) {

        $current_field = trim($this_entry[$field_validator["offset"]]);

        if ($current_field != "") {

          $validation_result = $field_validator["validator"]($current_field);

          if ($validation_result != "") {

            $error_string .= "<p>Error: Field validation error - \"" . join(",", $this_entry) .
              "\", name: \"" . $field_validator["field_name"] .
              "\" (field_number: " . ($field_validator["offset"] + 1) . "): {$validation_result}\n";

            $entry_is_ok = false;
            break;
          }

          if (isset($field_validator["colon_xlate"])) {

            $xlate_colon_to = $field_validator["colon_xlate"];

            $entry_string .= $field_validator["field_name"] . ":" .
              str_replace(":", $xlate_colon_to, $current_field) . ";";

          }
          else {

            $entry_string .= $field_validator["field_name"] . ":{$current_field};";

          }
        }
        else {

          if (!$field_validator["optional"]) {

            $error_string .= "<p>Error: Field cannot be blank - \"" . join(",", $this_entry) .
              "\", name: \"" . $field_validator["field_name"] .
              "\" (field_number: " . ($field_validator["offset"] + 1) . ")\n";

            $entry_is_ok = false;
            break;
          }

          $entry_string .= $field_validator["field_name"] . ":{$current_field};";
        }
      }

      if ($entry_is_ok) {

        $good_entries[] = $entry_string;

      }
      else {

        if ($is_first_entry) {

          // Special case: ignore validation errors on the first line,
          // assuming it is a header line.
          $error_string = "";
          $header_line_detected = true;

        }
      }

      $is_first_entry = false;
    }
  }

  if (count($good_entries) > 0) {

    enable_preregistration($event, $key);

    if ($_POST["handle_current"] == "replace") {

      file_put_contents(
        get_preregistration_file($event, $key),
        implode("\n", $good_entries)
      );

    }
    else if ($_POST["handle_current"] == "append") {

      file_put_contents(
        get_preregistration_file($event, $key),
        "\n" . implode("\n", $good_entries),
        FILE_APPEND
      );

    }
    else {

      error_and_exit("<p>Incorrect value for \"handle_current\", should never happen");

    }

    $output_string .= "<p>Successfully added " . count($good_entries) . " preregistrants.\n";

    // Check for duplicate users of a single stick.
    $users_by_stick = array();

    $prereg_info = read_preregistrations($event, $key);
    $prereg_list = $prereg_info["members_hash"];

    foreach ($prereg_list as $prereg_entry) {

      $entrant_info = $prereg_entry["entrant_info"];

      if ($entrant_info["stick"] != "") {

        $full_name = "{$entrant_info["first_name"]} {$entrant_info["last_name"]}";

        if (!isset($users_by_stick[$entrant_info["stick"]])) {
          $users_by_stick[$entrant_info["stick"]] = array($full_name);
        }
        else {
          $users_by_stick[$entrant_info["stick"]][] = $full_name;
        }
      }
    }

    $duplicate_sticks = array_filter(
      $users_by_stick,
      function ($elt) {
        return (count($elt) > 1);
      }
    );

    foreach ($duplicate_sticks as $stick => $names) {
      $error_string .= "<p>Stick {$stick} has multiple users: " .
                        implode(", ", $names);
    }
  }

  if (isset($_POST["nre_classes"]) && ($_POST["nre_classes"] == "use_nre_classes")) {

    enable_event_nre_classes($event, $key);

    $output_string .= "<p>NRE classifications successfully enabled.";
  }
}

if ($output_string != "") {
  $output_string .= "<hr>\n";
}

if ($header_line_detected) {
  $output_string .= "First line of preregistration file detected as header line and ignored, please readjust file if this is incorrect.\n<hr>\n";
}

if (($error_string != "") && ($error_string != "<p>")) {
  $output_string .= "{$error_string}\n<hr>\n";
}

$preregistration_currently_allowed = preregistrations_allowed($event, $key);

if ($preregistration_currently_allowed) {

  $output_string .= "<p>Preregistration currently <u>enabled</u>\n";

  $output_string .= "<p><a href=\"./view_preregistrations.php?key={$key}&event={$event}\">View currently pregistered participants</a>\n";

  $output_string .= "<p><form action=\"./event_management.php\">\n";

  $output_string .= "<input type=hidden name=\"key\" value=\"{$key}\">\n";
  $output_string .= "<input type=hidden name=\"event\" value=\"{$event}\">\n";
  $output_string .= "<input type=hidden name=\"remove_preregistrations\" value=\"1\">\n";

  $output_string .= "<p>Click here to disable preregistration for this event and to remove all currently preregistered entrants<p>\n";

  $output_string .= "<input type=submit value=\"Disable preregistration\">\n</form>\n";

  $output_string .= "<hr>";

}
else {

  $output_string .= "<p>No currently preregistered entrants.\n";

}

$output_string .= "<p><p>Upload new preregistration file";

$output_string .= ($preregistration_currently_allowed) ?
  "\n" : " and enable preregistrations\n";

$output_string .= "<form action=\"./event_management.php\" method=post enctype=\"multipart/form-data\">\n";

$output_string .= "<input type=hidden name=\"key\" value=\"{$key}\">\n";
$output_string .= "<input type=hidden name=\"event\" value=\"{$event}\">\n";

$output_string .= "<p>File format is .csv (comma separated fields), first name and last name are required, all other fields may be blank.\n";

$output_string .= "<p>Field order is:\n";

$output_string .= "<ul><li>First name<li>Last name<li>Course<li>Start Time (HH:MM)<li>E punch id (si unit)<li>cell phone<li>email address\n";
$output_string .= "<li>orienteering club name<li>presigned waiver (yes or leave blank)<li>year of birth (4 digits)\n";
$output_string .= "<li>gender (m or f)<li>class (e.g. M55+, F-18, etc)<li>Eligible For Award (y/n)</ul>\n";

$output_string .= "<p>Acceptable examples:<ul>\n";

$output_string .= "<li>John,Public<li>John,Public,Green,,2108369<li>John,Public,Green,,2108369,,,,,,<li>John,Public,Red,10:25,2108369,508-555-1212,jp@gmail.com,NEOC,yes,1990,m,M55+,y\n";

$output_string .= "<li>John,Public,Orange,,2108369,508-555-1212,jp@gmail.com,NEOC,,,,,y</ul>\n";

$output_string .= "<p>File to upload: \n";

$output_string .= "<input type=file name=\"prereg_file\" accept=\".csv\">\n";

if ($preregistration_currently_allowed) {

  $output_string .= "<p><input type=radio name=\"handle_current\" value=\"replace\" checked>Replace all current preregistered entrants\n";

  $output_string .= "<p><input type=radio name=\"handle_current\" value=\"append\">Current preregistered entrants remain and file contains additional entrants\n";

}
else {

  $output_string .= "<input type=\"hidden\" name=\"handle_current\" value=\"replace\">\n";

}

if (!event_is_using_nre_classes($event, $key) &&
    file_exists(get_default_nre_classification_file($key))) {

  $output_string .= "<p><input type=checkbox name=\"nre_classes\" value=\"use_nre_classes\">Enable results per age/gender class\n";

}

$output_string .= "<p><p><input type=submit name=\"upload_preregistrants\" value=\"Update event\">\n";

$output_string .= "</form>";

$current_event_name = file_get_contents("{$event_path}/description");

echo "<p>Event management: <strong>{$current_event_name}</strong>\n";

echo $output_string;

echo get_web_page_footer();
?>
