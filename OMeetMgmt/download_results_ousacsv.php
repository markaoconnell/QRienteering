<?php
require '../OMeetCommon/common_routines.php';
require '../OMeetCommon/time_routines.php';
require '../OMeetCommon/nre_routines.php';
require '../OMeetCommon/results_routines.php';
require '../OMeetCommon/course_properties.php';
require '../OMeetCommon/generate_splits_output.php';

ck_testing();

// Get the submitted info
// echo "<p>\n";
$event = isset($_POST["event"]) ? $_POST["event"] : "";
$key = isset($_POST["key"]) ? $_POST["key"] : "";
$download_csv = !isset($_POST["show_as_html"]);

if ($event == "") {
  error_and_exit("<p>ERROR: Event not specified, no results can be shown.\n");
}

$courses_path = get_courses_path($event, $key, "..");
if (!file_exists($courses_path)) {
  error_and_exit("<p>ERROR: No such event found {$event} (or bad location key {$key}).\n");
}

$course_info = array();
if (isset($_POST["course_info"])) {
  $raw_info = array_map(function ($elt) { return (explode(",", $elt)); }, explode("\n", $_POST["course_info"]));
  array_map(function($elt) use (&$course_info) { $course_info[trim($elt[0])] = $elt; }, $raw_info);
}

set_timezone($key);

// Do the header line
$output = "Surname,First name,YB,S,Block,NC,Start,Finish,Time,Classifier,City,Long,Course,km (len),m (climb),Course controls,Place\n";

$course_list = scandir($courses_path);
$course_list = array_diff($course_list, array(".", ".."));

foreach ($course_list as $one_course) {
  $readable_course_name = ltrim($one_course, "0..9-");
  $course_properties = get_course_properties("{$courses_path}/{$one_course}");
  if (isset($course_properties[$TYPE_FIELD]) && ($course_properties[$TYPE_FIELD] == $COMBO_COURSE)) {
    // Combination courses are artificial and aren't reported on
    continue;
  }

  $controls_on_course = read_controls("{$courses_path}/{$one_course}/controls.txt");
  $number_controls = count($controls_on_course);
  $score_course = (isset($course_properties[$TYPE_FIELD]) && ($course_properties[$TYPE_FIELD] == $SCORE_O_COURSE));
  $max_score = 0;
  if ($score_course) {
    $max_score = $course_properties[$MAX_SCORE_FIELD];
  }
  
  $results_array = get_course_results_as_array($event, $key, $one_course, $score_course, $max_score, array(), "..");
  $one_course_info = isset($course_info[ltrim($one_course, "0..9-")]) ? $course_info[ltrim($one_course, "0..9-")] : array();
  $one_course_length = isset($one_course_info[1]) ? trim($one_course_info[1]) : "";
  $one_course_climb = isset($one_course_info[2]) ? trim($one_course_info[2]): "";
  $place = 1;
  foreach ($results_array as $this_result) {
    // If the splits array is empty, there is an error - most likely a self reported result with
    // no splits available, so just skip it.
    $splits_array = get_splits_for_download($this_result["competitor_id"], $event, $key);
    if (count($splits_array) == 0) {
      continue;
    }

    // For OUSA, don't report results for recreational runners (i.e. those without an
    // assigned OUSA competitive course)
    if ($this_result["competitive_class"] == "") {
      continue;
    }

    $first_space_pos = strpos($this_result["competitor_name"], " ");
    if ($first_space_pos !== false) {
      $first_name = substr($this_result["competitor_name"], 0, $first_space_pos);
      $last_name = substr($this_result["competitor_name"], $first_space_pos + 1);
    }
    else {
      $first_name = "no-first-name";
      $last_name = $this_result["competitor_name"];
    }

    $competitor_path = get_competitor_path($this_result["competitor_id"], $event, $key);
    $start_time = file_get_contents("{$competitor_path}/controls_found/start");
    $finish_time = file_get_contents("{$competitor_path}/controls_found/finish");

    // Attempt to distinguish between a DNF and MSP - apply a few heuristics
    if ($this_result["dnf"]) {
      $splits_array = get_splits_for_download($this_result["competitor_id"], $event, $key);
      $number_controls_visited = 0;
      foreach ($splits_array["controls"] as $control_visited) {
        if (!isset($control_visited["missed"])) {
          $number_controls_visited++;
	}
      }

      // Not perfect, but if the competitor visited at least the correct number of controls, then assume one or more of the punches
      // was incorrect (MSP).
      // If the competitor visited fewer controls than the course has, then assume they gave up partway (DNF)
      if ($number_controls_visited >= $number_controls) {
        $status_on_course = 3;  // MSP
      }
      else {
        $status_on_course = 2;  // DNF
      }
    }
    else {
      $status_on_course = 0;
    }

    $csv_array = array();
    $csv_array[] = "\"{$last_name}\"";  // Surname
    $csv_array[] = "\"{$first_name}\"";  // First name
    $csv_array[] = $this_result["birth_year"]; // Year of Birth
    $csv_array[] = $this_result["gender"]; // S (gender)
    $csv_array[] = ""; // Block
    $csv_array[] = ($this_result["competitive_class"] != "") ? "0" : "1"; // NC
    $csv_array[] = formatted_time_compact($start_time);
    $csv_array[] = formatted_time_compact($finish_time);
    $csv_array[] = formatted_time_compact($this_result["raw_time"]);
    $csv_array[] = $status_on_course;
    $csv_array[] = isset($this_result["club_name"]) ? $this_result["club_name"] : "";  // Club Name, in city column
    $csv_array[] = $this_result["competitive_class"];  // OUSA class, in Long column
    $csv_array[] = $readable_course_name; // Short course name
    $csv_array[] = $one_course_length;  // km - length
    $csv_array[] = $one_course_climb;  // m - climb
    $csv_array[] = $number_controls;
    $csv_array[] = $place;
    $winsplits_csv_line = implode(",", $csv_array);
    $output .= "{$winsplits_csv_line}\n";

    $place++;
  }
}

if ($download_csv) {
  header('Content-disposition: attachment; filename=splits.csv');
  header('Content-type: application/octet-stream');
}
else {
  echo get_web_page_header(true, true, false);
  echo "<pre>\n";
}

echo $output;

if (!$download_csv) {
  echo "</pre>\n";
  echo get_web_page_footer();
}

?>
