<?php
require '../OMeetCommon/common_routines.php';
require '../OMeetCommon/nre_routines.php';
require '../OMeetCommon/time_routines.php';
require '../OMeetWithMemberList/preregistration_routines.php';

ck_testing();

set_page_title("Orienteering Event Managment Main Page");

function is_event_open($filename) {
  global $base_path;
  return ((substr($filename, 0, 6) == "event-") && is_dir("{$base_path}/{$filename}") && !file_exists("{$base_path}/{$filename}/done"));
}

function is_event_recently_closed($filename) {
  global $base_path, $recent_event_cutoff;
  return ((substr($filename, 0, 6) == "event-") && is_dir("{$base_path}/{$filename}") && file_exists("{$base_path}/{$filename}/done") &&
          (stat("{$base_path}/{$filename}/done")["mtime"] > $recent_event_cutoff));
}

function name_to_registration_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  if (preregistrations_allowed($event_id, $key)) {
    $preregistration_checkin_link = "<li><a href=\"{$base_path_for_links}/OMeetWithMemberList/checkin_preregistered.php?key={$key}&event={$event_id}\">Preregistered competitor checkin</a>";
  }
  else {
    $preregistration_checkin_link = "";
  }
  return ("<li>{$event_fullname}<ul><li><a href={$base_path_for_links}/OMeetRegistration/register.php?event={$event_id}&key={$key}>BYOM Registration</a>" .
                                   "<li><a href={$base_path_for_links}/OMeetWithMemberList/competition_register.php?key={$key}&event={$event_id}&member=1>Member meet Registration</a>" .
				   "<li><a href={$base_path_for_links}/OMeetWithMemberList/competition_register.php?key={$key}&event={$event_id}>Non-member meet Registration</a>{$preregistration_checkin_link}</ul>\n");
}

function name_to_results_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  $has_teams_file = is_file("${base_path}/{$event_id}/relay_teams.csv");
  $teams_link = $has_teams_file ? "<li><a href={$base_path_for_links}/OMeetMgmt/team_results.php?event={$event_id}&key={$key}>Team results</a>\n" : "";
  return ("<li><a href={$base_path_for_links}/OMeet/view_results.php?event={$event_id}&key={$key}>Results for {$event_fullname}</a>" . 
          "<ul><li><a href={$base_path_for_links}/OMeet/on_course.php?event={$event_id}&key={$key}>Still on course</a>" . 
              "<li><a href={$base_path_for_links}/OMeetMgmt/competitor_info.php?event={$event_id}&key={$key}>" .  "Meet Director view of competitors</a>" .
              $teams_link . 
	      "<li><a href={$base_path_for_links}/OMeetRegistration/self_report_1.php?event={$event_id}&key={$key}>Self report a result</a>\n" .
	      "<li><a href={$base_path_for_links}/OMeetMgmt/result_cycler.php?event={$event_id}&key={$key}&initial_run=1>Display results (continuous refresh)</a></ul>\n");
}

function name_to_add_course_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li><a href={$base_path_for_links}/OMeetMgmt/add_course_to_event.php?event={$event_id}&key={$key}>Add new course to {$event_fullname}</a> -- (" . 
          "<a href={$base_path_for_links}/OMeetMgmt/create_event.php?clone_event={$event_id}&key={$key}>create a copy of this event</a>)");
}

function name_to_manage_event_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li>{$event_fullname}: <a href={$base_path_for_links}/OMeetMgmt/event_management.php?event={$event_id}&key={$key}>Preregistrations & NRE support</a> / " .
                                 "<a href={$base_path_for_links}/OMeetMgmt/relay_team_management.php?event={$event_id}&key={$key}>Relay teams</a> / " .
                                 "<a href={$base_path_for_links}/OMeetMgmt/control_xlations.php?event={$event_id}&key={$key}>Control translations</a> / " .
                                 "<a href={$base_path_for_links}/OMeetMgmt/untimed_controls.php?event={$event_id}&key={$key}>Untimed control management</a>\n");
}

function name_to_remove_course_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li><a href={$base_path_for_links}/OMeetMgmt/remove_course_from_event.php?event={$event_id}&key={$key}>Remove course from {$event_fullname} (or undo prior removal)</a>\n");
}

function name_to_registration_mgmt_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li><a href={$base_path_for_links}/OMeetMgmt/manage_course_registration.php?event={$event_id}&key={$key}>Manage course registration status for {$event_fullname}</a>\n");
}

function name_to_clone_course_link($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li><a href={$base_path_for_links}/OMeetMgmt/create_event.php?clone_event={$event_id}&key={$key}> Create a copy of {$event_fullname}</a>");
}

function name_to_download_links($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  if (event_is_using_nre_classes($event_id, $key)) {
    $ousa_results_download_link = "<a href=\"{$base_path_for_links}/OMeetMgmt/download_ousa_collect_length_and_climb.php?event={$event_id}&key={$key}\"> OUSA NRE results </a> / ";
  }
  else {
    $ousa_results_download_link = "";
  }

  return ("<li>Download <a href={$base_path_for_links}/OMeetMgmt/download_results_csv.php?event={$event_id}&key={$key}> winsplits </a> / " .
	  $ousa_results_download_link . 
          "<a href={$base_path_for_links}/OMeetMgmt/download_results_iofxml.php?event={$event_id}&key={$key}> IOF XML 3.0 </a> results for {$event_fullname}");
}

function name_to_stats_links($event_id) {
  global $base_path, $key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li>Get stats for <a href={$base_path_for_links}/OMeetMgmt/meet_statistics.php?event={$event_id}&key={$key}> {$event_fullname} </a>");
}

function name_to_get_qrcodes_link($event_id) {
  global $base_path, $key, $orig_key, $base_path_for_links;
  $event_fullname = file_get_contents("{$base_path}/{$event_id}/description");
  return ("<li><a href={$base_path_for_links}/OMeetMgmt/get_event_qr_codes.php?event={$event_id}&key={$key}&orig_key={$orig_key}> Get QR codes for {$event_fullname}</a>");
}

$orig_key = isset($_GET["key"]) ? $_GET["key"] : "";
$key = translate_key($orig_key);
if (!key_is_valid($key)) {
  error_and_exit("No such access key \"$key\", are you using an authorized link?\n");
}

$base_path = get_base_path($key, "..");
if (!is_dir($base_path)) {
  // Note: This will not create the full directory path, only the bottom directory if it does not exist
  // Not sure if I want to change this or not, I'll leave it alone for the moment
  mkdir($base_path);
  #error_and_exit("No event directory found, please contact administrator to create \"{$base_path}\"");
}


if (isset($_GET["server-path-override"])) {
  // Use this override if testing with a server that doesn't work with the normal base_path
  $base_path_for_links = $_GET["server-path-override"];
}
else {
  if (isset($_SERVER["HTTPS"])) {
    $proto = "https://";
    $port = get_secure_http_port_spec();
  }
  else {
    $proto = "http://";
    $port = get_http_port_spec();
  }
  // Make sure that the base path doesn't end in a /, this makes life easier when crafting the links
  $base_path_for_links = $proto . $_SERVER["SERVER_NAME"] . $port . dirname(dirname($_SERVER["REQUEST_URI"]));
  if (substr($base_path_for_links, -1) == "/") {
    $base_path_for_links = substr($base_path_for_links, 0, -1);
  }
}

if (isset($_GET["recent_event_timeout"])) {
  $recent_event_timeout = time_limit_to_seconds($_GET["recent_event_timeout"]);
}
else {
  $recent_event_timeout = 86400 * 30;  // One month cutoff
}

$recent_event_cutoff = time() - $recent_event_timeout;

$event_list = scandir($base_path);
$open_event_list = array_filter($event_list, "is_event_open");
$closed_event_list = array_filter($event_list, "is_event_recently_closed");
$open_event_links = array_map("name_to_registration_link", $open_event_list);
$add_course_links = array_map("name_to_add_course_link", $open_event_list);
$add_course_links2 = array_map("name_to_clone_course_link", $closed_event_list);
$manage_event_links = array_map("name_to_manage_event_link", $open_event_list);
$remove_course_links = array_map("name_to_remove_course_link", $open_event_list);
$registration_mgmt_links = array_map("name_to_registration_mgmt_link", $open_event_list);
$open_event_result_links = array_map("name_to_results_link", $open_event_list);
$qrcode_links = array_map("name_to_get_qrcodes_link", $open_event_list);
$closed_event_result_links = array_map("name_to_results_link", $closed_event_list);
$closed_event_download_links = array_map("name_to_download_links", $closed_event_list);
$open_event_download_links = array_map("name_to_download_links", $open_event_list);
$closed_event_stats_links = array_map("name_to_stats_links", $closed_event_list);
$open_event_stats_links = array_map("name_to_stats_links", $open_event_list);


echo get_web_page_header(true, false, false);

// Make the event list easier to parse
echo "\n<!--\n";
echo implode("\n", array_map(function ($elt) use ($base_path, $key)
                             { return ("####,OPEN_EVENT,{$elt}," . base64_encode(file_get_contents("{$base_path}/{$elt}/description")) .
                                                 "," . (preregistrations_allowed($elt, $key) ? "Preregistration" : "no")); },
                             $open_event_list));
echo "\n";
echo implode("\n", array_map(function ($elt) use ($base_path, $key)
                             { return ("####,CLOSED_EVENT,{$elt}," . base64_encode(file_get_contents("{$base_path}/{$elt}/description")) .
                                                 "," . (preregistrations_allowed($elt, $key) ? "Preregistration" : "no")); },
                             $closed_event_list));
echo "\n####,XLATED_KEY,{$key}\n";
echo "\n-->\n";
?>
<br>
<p>Orienteering Event Management
<p>
<ol>
<li> <a href=<?php echo "./create_event.php?key={$key}&orig_key={$orig_key}"; ?>>Create a new event</a>
<li> Manipulate existing events
<?php
  if (count($open_event_list) > 0) {
    echo "<ul>" .  implode("\n", $add_course_links) . "</ul>\n";
  }
  if (count($closed_event_list) > 0) {
    echo "<ul>" .  implode("\n", $add_course_links2) . "</ul>\n";
  }
  if (count($open_event_list) > 0) {
    echo "<ul><li>Remove courses\n<ul>\n" .  implode("\n", $remove_course_links) . "</ul></ul>\n";
  }
  if (count($open_event_list) > 0) {
    echo "<ul><li>Registration management\n<ul>\n" .  implode("\n", $registration_mgmt_links) . "</ul></ul>\n";
  }
?>

<li> Get a registration link: 
<ul>
<?php echo implode("\n", $open_event_links); ?>
</ul>

<li> Enable/Manage preregistration
<ul>
<?php echo implode("\n", $manage_event_links); ?>
</ul>

<li> Get QR codes
<ul>
<?php echo implode("\n", $qrcode_links); ?>
</ul>

<li> <a href=<?php echo "./mass_start.php?key={$key}"; ?>>Mass start an event</a>

<li> View recent results: 
  <ul>
    <li> Current events
      <ul>
      <?php echo implode("\n", $open_event_result_links); ?>
      </ul>
    <li> Recently closed events
      <ul>
      <?php echo implode("\n", $closed_event_result_links); ?>
      </ul>
    <li> Download results
      <ul>
      <?php echo implode("\n", $closed_event_download_links); ?>
      <?php echo implode("\n", $open_event_download_links); ?>
      </ul>
    <li> Statistics
      <ul>
      <?php echo implode("\n", $closed_event_stats_links); ?>
      <?php echo implode("\n", $open_event_stats_links); ?>
      </ul>
  </ul>

<li> <a href=<?php echo "./combine_results.php?key={$key}" ?>>Finish time predictions (useful for awards)</a>
<li> <a href=<?php echo "./combine_event_courses.php?key={$key}" ?>>Chase start times (especially for multi-course events)</a>
<li> <a href=<?php echo "./finish_event.php?key={$key}" ?>>Close / Reopen an event</a>
</ol>

<?php
echo get_web_page_footer();
?>
