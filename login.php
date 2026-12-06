<?php
// Room Scheduling Tracker — login.php
//
// The app has no login.php of its own: the login page lives at the
// /login route, which index.php handles. This file exists so the login
// can be opened by file name, e.g.:
//   http://localhost/room-scheduling-tracker/login.php
// It just redirects to the real login page, in whatever folder the
// project lives in (the folder name is detected, not hard-coded).

$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
header('Location: ' . $base . '/login');
exit;
