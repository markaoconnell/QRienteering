<?php
/**
 * Read the named-field, semicolon-delimited relay_teams.csv format.
 * Each non-empty line describes one team member, for example:
 * class:M21;team_number:1;team_name:Fast Runners;leg:1;si_unit:1234567;
 */
function read_relay_team_members($filename) {
  $teams = array();
  $lines = file($filename, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

  foreach ($lines as $line_number => $line) {
    $fields = array();
    $parts = explode(";", trim($line));

    foreach ($parts as $part) {
      $part = trim($part);
      if ($part == "") {
        continue;
      }

      $colon = strpos($part, ":");
      if ($colon === false) {
        continue;
      }

      $field_name = trim(substr($part, 0, $colon));
      $field_value = trim(substr($part, $colon + 1));
      $fields[$field_name] = $field_value;
    }

    if (!isset($fields["class"]) || !isset($fields["team_number"]) ||
        !isset($fields["team_name"]) || !isset($fields["leg"]) ||
        !isset($fields["si_unit"])) {
      continue;
    }

    $class = $fields["class"];
    $team_number = $fields["team_number"];
    $leg_number = intval($fields["leg"]);
    $stick = trim($fields["si_unit"]);

    if ($leg_number <= 0 || $stick == "") {
      continue;
    }

    $team_key = $class . "::" . $team_number;
    if (!isset($teams[$team_key])) {
      $teams[$team_key] = array(
        "class" => $class,
        "team_number" => $team_number,
        "team_name" => $fields["team_name"],
        "members" => array()
      );
    }

    $teams[$team_key]["members"][$leg_number] = array(
      "si_stick" => $stick,
      "competitor_id" => "",
      "competitor_name" => "",
      "competitor_path" => "",
      "dnf" => false,
      "has_finish" => false,
      "start_time" => 0,
      "finish_time" => 0,
      "completed" => false,
      "leg_time" => null,
      "start_error" => ""
    );
  }

  foreach ($teams as &$team) {
    ksort($team["members"], SORT_NUMERIC);
  }
  unset($team);

  return $teams;
}
?>
