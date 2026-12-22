<?php
require '../OMeetCommon/common_routines.php';
require '../OMeetCommon/time_routines.php';
require '../OMeetCommon/nre_routines.php';
require '../OMeetCommon/results_routines.php';
require '../OMeetCommon/course_properties.php';

ck_testing();

set_page_title("Relay Team Results");

$key = isset($_GET["key"]) ? $_GET["key"] : "";
if (!key_is_valid($key)) {
  error_and_exit("No such access key, are you using an authorized link?\n");
}

$event = isset($_GET["event"]) ? $_GET["event"] : "";
if ($event == "") {
  error_and_exit("No event specified.\n");
}

$event_path = get_event_path($event, $key);
$courses_path = get_courses_path($event, $key);
$relay_teams_file = "{$event_path}/relay_teams.csv";

if (!file_exists($relay_teams_file)) {
  error_and_exit("No relay team configuration file was found for this event.\n");
}

/**
 * Escape text before including it in HTML.
 */
function team_results_html($value) {
  return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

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

/**
 * Read an integer number of seconds from a timing file.
 */
function read_team_time_file($filename) {
  if (!file_exists($filename)) {
    return null;
  }

  $contents = trim(file_get_contents($filename));
  if ($contents === "" || !is_numeric($contents)) {
    return null;
  }

  return intval($contents);
}

$teams = read_relay_team_members($relay_teams_file);
if (count($teams) == 0) {
  error_and_exit("No valid relay team entries were found in relay_teams.csv.\n");
}

/*
 * Index configured team members by SI stick so that the course results can
 * be matched to the team configuration.
 */
$team_for_stick = array();
foreach ($teams as $team_key => $team) {
  foreach ($team["members"] as $leg_number => $member) {
    $stick = $member["si_stick"];
    if (isset($team_for_stick[$stick])) {
      // A stick should identify only one relay-team member.
      continue;
    }
    $team_for_stick[$stick] = array($team_key, $leg_number);
  }
}

/*
 * Gather results from every active course. Combo courses and courses with a
 * "removed" marker are skipped. Score-O courses are included and their
 * points are passed through to the standard results routine.
 */
$results_by_stick = array();
$course_list = is_dir($courses_path) ? scandir($courses_path) : array();

foreach ($course_list as $one_course) {
  if ($one_course == "." || $one_course == ".." || !is_dir("{$courses_path}/{$one_course}")) {
    continue;
  }

  if (file_exists("{$courses_path}/{$one_course}/removed")) {
    continue;
  }

  $course_properties = get_course_properties("{$courses_path}/{$one_course}");
  if (isset($course_properties[$TYPE_FIELD]) &&
      $course_properties[$TYPE_FIELD] == $COMBO_COURSE) {
    continue;
  }

  $score_course = (isset($course_properties[$TYPE_FIELD]) &&
                   $course_properties[$TYPE_FIELD] == $SCORE_O_COURSE);
  $max_score = 0;
  if ($score_course && isset($course_properties[$MAX_SCORE_FIELD])) {
    $max_score = $course_properties[$MAX_SCORE_FIELD];
  }

  $course_results = get_course_results_as_array(
    $event, $key, $one_course, $score_course, $max_score, array()
  );

  foreach ($course_results as $result) {
    if (!isset($result["si_stick"])) {
      continue;
    }

    $stick = trim($result["si_stick"]);
    if (!isset($team_for_stick[$stick])) {
      continue;
    }

    list($team_key, $leg_number) = $team_for_stick[$stick];

    // Keep the first matching result for this team member.
    if ($teams[$team_key]["members"][$leg_number]["competitor_id"] == "") {
      $competitor_id = $result["competitor_id"];
      $competitor_path = get_competitor_path($competitor_id, $event, $key);

      $teams[$team_key]["members"][$leg_number]["competitor_id"] = $competitor_id;
      $teams[$team_key]["members"][$leg_number]["competitor_name"] = $result["competitor_name"];
      $teams[$team_key]["members"][$leg_number]["competitor_path"] = $competitor_path;
      $teams[$team_key]["members"][$leg_number]["dnf"] = (bool)$result["dnf"];
    }
  }
}

/*
 * Read each member's start/finish controls. If a later leg has a start time
 * of zero, use the previous leg's finish time. The first leg cannot use this
 * fallback, so report an error if its start time is zero.
 */
$errors = array();

foreach ($teams as $team_key => &$team) {
  $previous_finish_time = null;

  foreach ($team["members"] as $leg_number => &$member) {
    if ($member["competitor_id"] == "") {
      $member["start_error"] = "No matching event result for SI unit " . $member["si_stick"];
      $previous_finish_time = null;
      continue;
    }

    $controls_path = $member["competitor_path"] . "/controls_found";
    $start_value = read_team_time_file("{$controls_path}/start");
    $finish_value = read_team_time_file("{$controls_path}/finish");

    $member["has_finish"] = ($finish_value !== null);
    $member["finish_time"] = ($finish_value === null) ? 0 : $finish_value;
    $member["start_time"] = ($start_value === null) ? 0 : $start_value;

    if ($member["start_time"] == 0) {
      if ($leg_number == 1) {
        $member["start_error"] = "First leg start time needs to be established.";
        $errors[] = "Team " . $team["team_name"] . " (" . $team["class"] .
                    "), leg 1: start time needs to be established.";
      }
      else if ($previous_finish_time !== null) {
        $member["start_time"] = $previous_finish_time;
      }
      else {
        $member["start_error"] = "Start time is zero and the previous leg has no finish time.";
        $errors[] = "Team " . $team["team_name"] . " (" . $team["class"] .
                    "), leg " . $leg_number .
                    ": cannot infer start time because the previous leg has no finish time.";
      }
    }

    $member["completed"] = (
      $member["has_finish"] &&
      !$member["dnf"] &&
      $member["start_time"] > 0
    );

    if ($member["completed"]) {
      $member["leg_time"] = $member["finish_time"] - $member["start_time"];
    }

    // The next leg's fallback start is based on this leg's finish file,
    // whether or not the leg has a valid result.
    $previous_finish_time = $member["has_finish"] ? $member["finish_time"] : null;
  }
  unset($member);
}
unset($team);

/*
 * Calculate team summaries. Any member marked DNF makes the whole team DNF.
 * The elapsed team time spans the earliest effective start to the latest
 * available finish among non-DNF members.
 */
foreach ($teams as &$team) {
  $completed_legs = 0;
  $team_dnf = false;
  $earliest_start = null;
  $latest_finish = null;
  $max_leg = 0;

  foreach ($team["members"] as $leg_number => $member) {
    $max_leg = max($max_leg, $leg_number);

    if ($member["dnf"]) {
      $team_dnf = true;
    }

    if ($member["completed"]) {
      $completed_legs++;
    }

    if ($member["start_time"] > 0) {
      if ($earliest_start === null || $member["start_time"] < $earliest_start) {
        $earliest_start = $member["start_time"];
      }
    }

    if ($member["has_finish"]) {
      if ($latest_finish === null || $member["finish_time"] > $latest_finish) {
        $latest_finish = $member["finish_time"];
      }
    }
  }

  $team["completed_legs"] = $completed_legs;
  $team["dnf"] = $team_dnf;
  $team["max_leg"] = $max_leg;
  $team["total_time"] = null;

  if (!$team_dnf && $earliest_start !== null && $latest_finish !== null) {
    $team["total_time"] = $latest_finish - $earliest_start;
  }
}
unset($team);

/*
 * Group by class and sort: most completed legs first, then fastest elapsed
 * time. DNF teams are placed after non-DNF teams with the same leg count.
 */
$teams_by_class = array();
foreach ($teams as $team) {
  $class = $team["class"];
  if (!isset($teams_by_class[$class])) {
    $teams_by_class[$class] = array();
  }
  $teams_by_class[$class][] = $team;
}

ksort($teams_by_class, SORT_NATURAL | SORT_FLAG_CASE);

foreach ($teams_by_class as &$class_teams) {
  usort($class_teams, function ($a, $b) {
    if ($a["completed_legs"] != $b["completed_legs"]) {
      return (($b["completed_legs"] < $a["completed_legs"]) ? -1 : 1);
    }

    if ($a["dnf"] != $b["dnf"]) {
      return ($a["dnf"] ? 1 : -1);
    }

    if ($a["total_time"] === null && $b["total_time"] !== null) {
      return 1;
    }
    if ($a["total_time"] !== null && $b["total_time"] === null) {
      return -1;
    }
    if ($a["total_time"] !== null && $b["total_time"] !== null &&
        $a["total_time"] != $b["total_time"]) {
      return (($a["total_time"] < $b["total_time"]) ? -1 : 1);
    }

    return strnatcasecmp($a["team_name"], $b["team_name"]);
  });
}
unset($class_teams);

/*
 * Display the results.
 */
echo get_web_page_header(true, true, false);

echo "<h2>Relay Team Results</h2>\n";
if (file_exists("{$event_path}/description")) {
  echo "<p>" . team_results_html(file_get_contents("{$event_path}/description")) . "</p>\n";
}

if (count($errors) > 0) {
  echo "<div style=\"border:1px solid #cc3300; padding:8px; margin:8px 0;\">\n";
  echo "<strong>Timing/configuration errors</strong><ul>\n";
  foreach (array_unique($errors) as $error) {
    echo "<li>" . team_results_html($error) . "</li>\n";
  }
  echo "</ul></div>\n";
}

foreach ($teams_by_class as $class => $class_teams) {
  $max_leg = 0;
  foreach ($class_teams as $team) {
    $max_leg = max($max_leg, $team["max_leg"]);
  }

  echo "<h3>Class: " . team_results_html($class) . "</h3>\n";
  echo "<table border=\"1\" style=\"border-collapse:collapse;\">\n";
  echo "<tr><th>Place</th><th>Team</th><th>Total time</th><th>Legs completed</th>";
  for ($leg = 1; $leg <= $max_leg; $leg++) {
    echo "<th>Leg {$leg}</th>";
  }
  echo "</tr>\n";

  $place = 0;
  foreach ($class_teams as $team) {
    $place++;
    $place_text = $team["dnf"] ? "DNF" : $place;
    $total_time_text = ($team["dnf"] ? "DNF" :
      (($team["total_time"] === null) ? "-" : formatted_time($team["total_time"])));

    echo "<tr>";
    echo "<td>" . team_results_html($place_text) . "</td>";
    echo "<td>" . team_results_html($team["team_name"]) . "</td>";
    echo "<td>" . team_results_html($total_time_text) . "</td>";
    echo "<td>" . team_results_html($team["completed_legs"]) . "</td>";

    for ($leg = 1; $leg <= $max_leg; $leg++) {
      if (!isset($team["members"][$leg])) {
        echo "<td>-</td>";
        continue;
      }

      $member = $team["members"][$leg];
      $cell = team_results_html($member["competitor_name"]);

      if ($member["completed"]) {
        $cell .= "<br>" . team_results_html(formatted_time($member["leg_time"]));
      }
      else if ($member["dnf"]) {
        $cell .= "<br>DNF";
      }
      else if ($member["start_error"] != "") {
        $cell .= "<br>" . team_results_html($member["start_error"]);
      }
      else if (!$member["has_finish"]) {
        $cell .= "<br>Not finished";
      }

      echo "<td>{$cell}</td>";
    }

    echo "</tr>\n";
  }

  echo "</table>\n";
}

echo get_web_page_footer();
?>
