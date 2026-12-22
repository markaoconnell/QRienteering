<?php

function validate_name($string) {
  if (!preg_match("/^[-a-zA-Z '\".]+$/", $string)) {
    return ("Name field may only contain alphabetic characters, apostrophe, quote, space, hyphen, and period");
  }
  return("");
}

function validate_course($string) {
  if (!preg_match("/^[a-zA-Z0-9_-]+$/", $string)) {
    return ("Course field may only contain alphabetic characters and numbers");
  }
  return("");
}

function validate_start_time($string) {
  if (!preg_match("/^\d{1,2}[:.]\d{2}([:.]\d{2})?$/", $string)) {
    return ("Incorrectly formatted start time, must be hh:mm (or hh.mm), hours (hh) from 0 to 24 and minutes (mm) 0 to 59 (minutes must be two digits).");
  }
  return("");
}

function validate_stick($string) {
  if (!preg_match("/^[0-9]+$/", $string)) {
    return ("SI unit field may only contain numbers");
  }
  return("");
}

function validate_cell_phone($string) {
  if (!preg_match("/^\+?[0-9 -]+$/", $string)) {
    return ("Cell phone field looks malformatted, should be like +1-508-123-4567 (no parens)");
  }
  return("");
}

function validate_email($string) {
  if (!preg_match("/^[a-zA-Z0-9_.-]+@[a-zA-Z0-9_.-]+$/", $string)) {
    return ("Email field looks malformatted, should be like foo.bill@bar.gmail");
  }
  return("");
}

function validate_waiver($string) {
  $lowered_string = strtolower($string);
  if (!(($lowered_string == "yes") || ($lowered_string == "y") || ($lowered_string == "ok"))) {
    return ("Waiver field should be \"yes\" or blank");
  }
  return("");
}

function validate_birth_year($string) {
  if (!preg_match("/^\d\d\d\d$/", $string)) {
    return ("Birth year must be 4 digits");
  }
  return("");
}

function validate_gender($string) {
  if (!preg_match("/^[mfoMFO]$/", $string)) {
    return ("Gender must be m, f, or o (lower case)");
  }
  return("");
}

/*
 * General class validation.
 *
 * Used by preregistration and relay team management.
 * Class must begin with a letter or number and may contain
 * letters, numbers, spaces, plus, minus and underscore.
 */
function validate_class($string) {
  if (!preg_match("/^[0-9A-Za-z][0-9 A-Za-z+-_]*$/", $string)) {
    return ("Class can only contain letters, numbers, space, +, -, and _, must begin with a letter or number");
  }
  return("");
}

function validate_award_eligibility($string) {
  $testing_string = strtolower($string);
  if (!(($testing_string == "y") || ($testing_string == "n") || ($testing_string == "yes") || ($testing_string == "no"))) {
    return("Award eligibility must be either \"y\" or \"n\"");
  }
  return("");
}

?>
