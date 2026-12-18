<?php
/*
 * request_new_instance.php
 *
 * A place to request a new LIMS instance
 *
 */
include 'config.php';
include 'require_https.php';
include 'session.php';

include 'config.php';
include 'db.php';
global $link;

// Start displaying page
$page_title = 'Request a New LIMS Instance';
//$js = 'js/request_new_instance.js';
include 'header.php';
include 'lib/utility.php';

// Let's keep track of these fields
$fields = array( 'institution',
                 'inst_abbrev',
                 'admin_fname',
                 'admin_lname',
                 'admin_email',
                 'req_admin_email',
                 'lab_name',
                 'lab_contact',
                 'location',
                 'instrument_name',
                 'instrument_serial' );
foreach ( $fields as $field )
  if ( ! isset( $$field ) )
    $$field = '';

?>
<!-- Begin page content -->
<div id='content'>

  <h1 class="title">Request a New LIMS Instance</h1>
  <!-- Place page content here -->

<?php

// Are we being directed to save the data? Only after the captcha was
// solved in this session.
if ( isset( $_POST['create'] ) )
{
  if ( empty( $_SESSION['captcha_solved'] ) )
    do_captcha( "Please enter the code shown in the image first." );

  else
    do_create();
}

// No, so are we being directed to enter the data?
else if ( isset( $_POST['enter_request'] ) )
{
  // Check if they match. Each captcha gets one attempt, and a missing or
  // empty captcha never matches.
  $captcha = $_SESSION['captcha'] ?? '';
  unset( $_SESSION['captcha'] );

  if ( $captcha !== '' && hash_equals( $captcha, (string) ( $_POST['captcha'] ?? '' ) ) )
  {
    $_SESSION['captcha_solved'] = true;
    enter_record();
  }

  else
    do_captcha( "Entered text doesn&rsquo;t match." );
}

else                  // No, just display the captcha
  do_captcha();

?>
</div>

<?php
include $common_dir . 'footer.php';
exit();

// Function to create the new record
function do_create()
{
  global $link;
  global $org_site;
  include 'get_meta_info.php';
  $req_admin_email = $admin_email;
  include 'config.php';
  $admin_pw1    = addslashes( meta_value( $_POST['admin_pw1'], 'administrator password', 80, $message ) );
  $admin_pw2    = addslashes( htmlentities( trim( $_POST['admin_pw2'] ), ENT_COMPAT | ENT_HTML401 ) );

  if ( empty( $admin_pw1 ) )
    $message .= "--administrator password cannot be empty.<br />";

  if ( $admin_pw1 != $admin_pw2 )
    $message .= "--administrator passwords do not match.<br />";

  // Check $inst_abbrev, which needs to be unique
  $inst_abbrev = preg_replace( "/ /", "_", $inst_abbrev );
  // Limit characters to alphanumerics and underscore
  $inst_abbre1 = $inst_abbrev;
  $inst_abbrev = preg_replace( "/[^A-Za-z0-9_]/", "_", $inst_abbrev, -1, $rcount );
  if ( $rcount > 0 )
    $message .= "--abbreviation $inst_abbre1 changed to $inst_abbrev"
              . " (only alphanumeric and underscore allowed).<br/>";
  $query  = "SELECT COUNT(*) FROM metadata " .
            "WHERE inst_abbrev = '$inst_abbrev' ";
  $result =  mysqli_query( $link, $query )
             or die("Query failed : $query<br />\n" . mysqli_error($link));
  list( $count ) = mysqli_fetch_array( $result );
  if ( $count > 0 )
    $message .= "--abbreviation $inst_abbrev is already in use.<br />";

  // Keep track of these in session variables
  global $fields;
  foreach( $fields as $field )
    $_SESSION[ $field ] = $$field;

  // Default php usernames and such
  $dbname   = $inst_abbrev ;   // 10 chars max
  $dbuser   = $dbname . '_user';
  $dbname   = "uslims3_$dbname";
  $dbpasswd = makeRandomPassword();
  $dbhost   = dirname( $org_site );
  if ( preg_match( "/\/uslims3/", $dbhost ) )
     $dbhost    = dirname( $dbhost );
  $limshost = $dbhost;

  if ( empty( $message ) )
  {
    // One solved captcha allows one request
    unset( $_SESSION['captcha_solved'] );

    $query = "INSERT INTO metadata " .
             "SET institution  = '$institution', " .
             "inst_abbrev = '$inst_abbrev', " .
             "dbname = '$dbname', " .
             "dbuser = '$dbuser', " .
             "dbpasswd = '$dbpasswd', " .
             "dbhost = '$dbhost', " .
             "limshost = '$limshost', " .
             "admin_fname  = '$admin_fname', " .
             "admin_lname  = '$admin_lname', " .
             "admin_email  = '$req_admin_email', " .
             "admin_pw  = '$admin_pw1', " .
             "lab_name  = '$lab_name', " .
             "lab_contact  = '$lab_contact', " .
             "location = '$location', " .
             "instrument_name  = '$instrument_name', " .
             "instrument_serial  = '$instrument_serial', " .
             "status = 'pending', " .
             "updateTime = NOW() ";

    mysqli_query( $link, $query )
      or die("Query failed : $query<br />\n" . mysqli_error($link));

    email_admin( $institution, $admin_fname, $admin_lname );
    show_record();
  }

  else
  {
    echo "<p class='message'>The following errors were noted:</p>\n";
    echo "<p class='message'>$message</p>\n";
    enter_record();
  }
}

// Function to show what we just entered
function show_record()
{
  global $fields;
  foreach ( $fields as $field )
  {
    $$field = meta_html( $_SESSION[ $field ] );   // as typed, markup shown as text
    unset( $_SESSION[ $field ] );
  }

echo<<<HTML
  <table cellspacing='0' cellpadding='10' class='style1'>
    <thead>
      <tr><th colspan='8'>New LIMS Instance Information Saved</th></tr>
    </thead>
    <tbody>
      <tr><th colspan='2'>Information about the Institution</th></tr>
      <tr><th>Institution:</th>
          <td>$institution</td></tr>
      <tr><th>Institution Abbreviation:</th>
          <td>$inst_abbrev</td></tr>
      <tr><th>First Name:</th>
          <td>$admin_fname</td></tr>
      <tr><th>Last Name:</th>
          <td>$admin_lname</td></tr>
      <tr><th>Email:</th>
          <td>$req_admin_email</td></tr>
      <tr><th colspan='2'>Information about the Facility</th></tr>
      <tr><th>The Facility Name:</th>
          <td>$lab_name</td></tr>
      <tr><th>Contact information for the facility:</th>
          <td>$lab_contact</td></tr>
      <tr><th>Brief location of the facility:</th>
          <td>$location</td></tr>
      <tr><th colspan='2'>Information about the AUC Instrument</th></tr>
      <tr><th>The name of the AUC Instrument:</th>
          <td>$instrument_name</td></tr>
      <tr><th>The Instrument Serial #:</th>
          <td>$instrument_serial</td></tr>
    </tbody>
  </table>

HTML;
}

// Function to enter a new record
function enter_record()
{
  global $fields;
  foreach ( $fields as $field )
  {
    // After a refused request, what was typed, escaped for the single-quoted value='...'
    $$field = meta_html( isset( $_SESSION[ $field ] ) ? $_SESSION[ $field ] : '' );
    unset( $_SESSION[ $field ] );
  }

echo<<<HTML
  <form action="{$_SERVER['PHP_SELF']}" method="post">
  <table cellspacing='0' cellpadding='10' class='style1'>
    <thead>
      <tr><th colspan='8'>Request a New LIMS Instance</th></tr>
    </thead>
    <tfoot>
      <tr><td colspan='2'><input type='submit' name='create' value='Create' />
                          <input type='reset' /></td></tr>
    </tfoot>
    <tbody>

    <tr><th colspan='2'>Information about the Institution</th></tr>
    <tr><th>Name of the Institution:</th>
        <td><input type='text' name='institution' size='40'
                   maxlength='255' value='$institution' /></td></tr>
    <tr><th>Short Abbreviation for the Institution (10 chars max):</th>
        <td><input type='text' name='inst_abbrev' size='40'
                   maxlength='10' value='$inst_abbrev' /></td></tr>
    <tr><th colspan='2'>Information about the Facility Administrator</th></tr>
    <tr><th>First Name:</th>
        <td><input type='text' name='admin_fname' size='40'
                   maxlength='30' value='$admin_fname' /></td></tr>
    <tr><th>Last Name:</th>
        <td><input type='text' name='admin_lname' size='40'
                   maxlength='30' value='$admin_lname' /></td></tr>
    <tr><th>Email:</th>
        <td><input type='text' name='admin_email' size='40'
                   maxlength='63' value='$req_admin_email' /></td></tr>
    <tr><th>Administrator&rsquo;s LIMS Password:</th>
        <td><input type='password' name='admin_pw1' size='40'
                   maxlength='80' /></td></tr>
    <tr><th>LIMS Password again (must match):</th>
        <td><input type='password' name='admin_pw2' size='40'
                   maxlength='80' /></td></tr>
    <tr><th colspan='2'>Information about the Facility</th></tr>
    <tr><th>The Facility Name:</th>
        <td><input type='text' name='lab_name' size='40' 
                   maxlength='80' value='$lab_name' /></td></tr>
    <tr><th>Facility Contact Information:</th>
        <td><textarea name='lab_contact' rows='6' cols='65' 
                      wrap='virtual'>$lab_contact</textarea></td></tr>
    <tr><th>Brief location info (for a listing):</th>
        <td><input type='text' name='location' size='40' 
                   maxlength='255' value='$location' /></td></tr>
    <tr><th colspan='2'>Information about the AUC Instrument</th></tr>
    <tr><th>The name of the AUC Instrument:</th>
        <td><input type='text' name='instrument_name' size='40' 
                   maxlength='80' value='$instrument_name' /></td></tr>
    <tr><th>The Instrument Serial #:</th>
        <td><input type='text' name='instrument_serial' size='40' 
                   maxlength='80' value='$instrument_serial' /></td></tr>
    </tbody>
  </table>
  </form>

HTML;
}

// Function to display a captcha and request human input
function do_captcha( $msg = "" )
{
  $message = ( empty( $msg ) ) ? "" : "<p class='text-red'>$msg</p>";

  // Let's just use the random password function we already have
  $pw = makeRandomPassword();
  $_SESSION['captcha'] = $pw;

echo<<<HTML
  <div id='captcha'>

  $message

  <img src='create_captcha.php' alt='Captcha image' />

  <form action="{$_SERVER['PHP_SELF']}" method="post">
    <h3><label for="instance-request-code">Please enter the code above to proceed to new instance request</label></h3>

    <p><input type='text' name='captcha' id='instance-request-code' size='40' maxlength='10' /></p>

    <p><input type='submit' name='enter_request' value='Enter Request' />
       <input type='reset' /></p>

  </form>

  </div>

HTML;
}

function email_admin( $institution, $requester_fname = '', $requester_lname = '' )
{
  // Mail the admin that a new instance has been requested

  global $org_name, $admin, $admin_email;

  // Only config.php, never get_meta_info.php: that file's unconditional
  // $admin_email = $_POST['admin_email'] would silently replace the site's
  // own admin_email (just set above) with whatever address the requester
  // typed into the form -- the exact bug this fix exists to close.
  include 'config.php';

  // A plain-text mail: the values as typed, not HTML-encoded and SQL-escaped
  $institution     = meta_text( $institution );
  $requester_fname = meta_text( $requester_fname );
  $requester_lname = meta_text( $requester_lname );

  $email = $admin_email;

  // $admin_email isn't guaranteed to be a real address -- us3lims-roles'
  // own role default is the literal string "N/A" on a site that hasn't set
  // it. mail() just returns false and nothing is ever told; log it instead
  // of failing completely silently.
  if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) )
  {
    error_log( "newinst request_new_instance.php: admin_email '$email' does not look like a"
             . " valid address -- the new-instance request for '$institution' was not mailed" );
    return;
  }

  $now = time();
  $subject = "A new UltraScan III instance has been requested - $now";

  // us3lims-roles' own role default for $admin (the recipient's name, not
  // $admin_email, already validated above) is the literal string "N/A" on
  // a site that has set a real admin_email but never set a real admin
  // name -- greeting the mail "Dear N/A," instead of something that
  // actually reads as a greeting.
  $greeting = ( $admin === '' || strcasecmp( $admin, 'N/A' ) === 0 ) ? 'Administrator' : $admin;

  // $requester_fname/$requester_lname: the two function parameters this
  // fix added. Before, this referenced $admin_fname/$admin_lname as bare
  // globals -- which get_meta_info.php does set in the caller's own scope
  // to the requester's own posted name, but a function never sees a
  // caller's locals without an explicit parameter or `global`, and
  // config.php (included just above) doesn't set them either. The mail
  // went out with both silently blank.
  $message = "Dear $greeting,
  $institution has requested a new UltraScan III instance. Please go to
  $org_site and set it up.

  Please save this message for your reference.
  Thanks!
  The $org_name Admins
  at $org_site
  by $requester_fname $requester_lname .

  This is an automated email, do not reply!";

  $headers = "From: $org_name Admin<$admin_email>"     . "\n";

  // Set the reply address
  $headers .= "Reply-To: $org_name<$admin_email>"      . "\n";
  $headers .= "Return-Path: $org_name<$admin_email>"   . "\n";

  // Try to avoid spam filters
  $headers .= "Message-ID: <" . $now . "info@" . $_SERVER['SERVER_NAME'] . ">\n";
  $headers .= "X-Mailer: PHP v" . phpversion()         . "\n";
  $headers .= "MIME-Version: 1.0"                      . "\n";
  $headers .= "Content-Type: text/plain; charset=UTF-8" . "\n";
  $headers .= "Content-Transfer-Encoding: 8bit"        . "\n";

  mail($email, $subject, $message, $headers);

}

?>
