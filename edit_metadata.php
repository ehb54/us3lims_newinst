<?php
/*
 * edit_metadata.php
 *
 * A place to edit/update/process the metadata table
 *
 */
include 'config.php';
include 'require_https.php';
include 'session.php';

// Are we authorized to view this page?
if ( ! isset($_SESSION['id']) )
{
  header('Location: index.php');
  exit();
} 

if ( ( $_SESSION['userlevel'] != 4 ) &&
     ( $_SESSION['userlevel'] != 5 ) )  // admin and superadmin only
{
  header('Location: index.php');
  exit();
}

include 'config.php';
include 'db.php';
include 'lib/utility.php';
global $link;

if (isset($_POST['update']))
{
  do_update();
  exit();
}

if ( isset( $_POST['create'] ) )
{
  $metadataID = $_POST['metadataID'];
  settype( $metadataID, 'int' );

  // We have to check if all the fields have data before going on.
  $query  = "SELECT institution, inst_abbrev, dbname, dbuser, dbpasswd, dbhost, limshost, " .
            "admin_fname, admin_lname, admin_email, admin_pw, " .
            "lab_name, lab_contact, location, " .
            "instrument_name, instrument_serial, " .
            "status " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query( $link, $query ) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  $row    = mysqli_fetch_array($result, MYSQLI_ASSOC);

  $message = '';  
  foreach ($row as $key => $value)
  {
    $value = html_entity_decode( stripslashes( nl2br($value) ), ENT_COMPAT | ENT_HTML401 );
    if ( empty( $value ) )
      $message .= "--$$key cannot be empty.<br />";
  }

  if ( ! empty( $message ) )
  {
    $_SESSION['message'] = $message;

    header("Location: $_SERVER[PHP_SELF]?edit=$metadataID");
    exit();
  }

  // Ok to go on
  $_SESSION['metadataID'] = $metadataID;

  header('Location: create_instance.php');
  exit();
}

if ( isset($_POST['email_login']) )
{
  // Get the record we need to edit
  if ( isset( $_POST['metadataID'] ) )
  {
    $metadataID = $_POST['metadataID'];
    email_login_info( $metadataID, $link );
    $redirect = "?ID=$metadataID";
    $_SESSION['message'] = 'The email has been sent';
  }

  else
  {
    // How did we get here?
    $_SESSION['message'] = 'There was a problem with the email request.';
    $redirect = "";
  }

  header("Location: {$_SERVER['PHP_SELF']}$redirect");
  exit();
}

// Start displaying page
$page_title = 'Process LIMS Instance Requests';
include 'header.php';
include 'lib/selectboxes.php';

?>
<!-- Begin page content -->
<div id='content'>

  <h1 class="title">Process LIMS Instance Requests</h1>
  <!-- Place page content here -->

<?php

if ( isset( $_SESSION['message'] ) )
{
  echo "<p class='message'>The following errors/conditions were noted:</p>\n";
  echo "<p class='message'>{$_SESSION['message']}</p>\n";
  unset( $_SESSION['message'] );
}

// Edit or display a record
if ( isset($_POST['edit']) || isset($_GET['edit']) )
  edit_record();

else if ( isset($_POST['login_info']) )
  login_info();

else
  display_record();

?>
</div>

<?php
include $common_dir . 'footer.php';
exit();

// Function to update the current record
function do_update()
{
  global $link;
  include 'get_meta_info.php';
  $metadataID   =                                     $_POST['metadataID'];
  $dbname       = addslashes( meta_value( $_POST['dbname'],    'db name',                30, $message ) );
  list( $dbuser, $dbpasswd ) = db_account( $metadataID, $message );
  $dbhost       = addslashes( meta_value( $_POST['dbhost'],    'db host',                30, $message ) );
  $limshost     = addslashes( meta_value( $_POST['limshost'],  'lims host',              30, $message ) );
  $admin_pw1    = addslashes( meta_value( $_POST['admin_pw1'], 'administrator password', 80, $message ) );
  $admin_pw2    = addslashes( htmlentities( trim( $_POST['admin_pw2'] ), ENT_COMPAT | ENT_HTML401 ) );
  $status       =                                     $_POST['status'];

  if ( empty( $dbname ) )
    $message .= "--db name cannot be empty.<br />";

  if ( empty( $dbuser ) )
    $message .= "--db user name cannot be empty.<br />";

  if ( empty( $dbpasswd ) )
    $message .= "--dbpassword cannot be empty.<br />";

  if ( empty( $dbhost ) )
    $message .= "--db host cannot be empty.<br />";

  if ( empty( $limshost ) )
    $message .= "--lims host cannot be empty.<br />";

  if ( $admin_pw1 != $admin_pw2 )
    $message .= "--administrator passwords do not match.<br />";

  // The database name reaches a CREATE DATABASE, a grant, and the generated
  // config files, so it has to hold the same shape the create path requires
  // (makeconfig.php). Editing an instance used to skip the check that creating
  // one applies.
  if ( ! empty( $dbname ) && ! preg_match( '/^uslims3_[A-Za-z0-9_]+$/', $dbname ) )
    $message .= "--db name must be uslims3_ followed by alphanumerics or"
              . " underscore.<br />";

  // Check $inst_abbrev, which needs to be unique
  $inst_abbrev = preg_replace( "/ /", "_", $inst_abbrev );
  // Limit characters to alphanumerics and underscore, as the create path does
  $inst_abbre1 = $inst_abbrev;
  $inst_abbrev = preg_replace( "/[^A-Za-z0-9_]/", "_", $inst_abbrev, -1, $rcount );
  if ( $rcount > 0 )
    $message .= "--abbreviation $inst_abbre1 changed to $inst_abbrev"
              . " (only alphanumeric and underscore allowed).<br/>";
  $query  = "SELECT COUNT(*) FROM metadata " .
            "WHERE inst_abbrev = '$inst_abbrev' " .
            "AND metadataID != $metadataID ";
  $result =  mysqli_query( $link, $query )
             or die("Query failed : $query<br />\n" . mysqli_error($link));
  list( $count ) = mysqli_fetch_array( $result );
  if ( $count > 0 )
    $message .= "--abbreviation $inst_abbrev is already in use.<br />";

  if ( empty( $message ) )
  {
    $admin_pw_text    = ( empty( $admin_pw1 ) ) 
                      ? "" : "admin_pw = '" . admin_pw_stored( $admin_pw1 ) . "', ";

    $query = "UPDATE metadata " .
             "SET institution  = '$institution', " .
             "inst_abbrev = '$inst_abbrev', " .
             "dbname  = '$dbname', " .
             "dbuser  = '$dbuser', " .
             "dbpasswd  = '$dbpasswd', " .
             "dbhost  = '$dbhost', " .
             "limshost  = '$limshost', " .
             "admin_fname  = '$admin_fname', " .
             "admin_lname  = '$admin_lname', " .
             "admin_email  = '$admin_email', " .
             $admin_pw_text .
             "lab_name  = '$lab_name', " .
             "lab_contact  = '$lab_contact', " .
             "location = '$location', " .
             "instrument_name  = '$instrument_name', " .
             "instrument_serial  = '$instrument_serial', " .
             "status  = '$status', " .
             "updateTime = NOW() " .
             "WHERE metadataID = $metadataID ";

    mysqli_query( $link, $query )
      or die("Query failed : $query<br />\n" . mysqli_error($link));

    header("Location: $_SERVER[PHP_SELF]?ID=$metadataID");
  }

  else
  {
    $_SESSION['message'] = $message;

    header("Location: $_SERVER[PHP_SELF]?edit=$metadataID");
  }

}

// The database user and password to store, SQL-escaped. The stored values reach GRANT ...
// IDENTIFIED BY '...' (login info here, create_instance.php and us3lims_dbutils), step 2's
// connect and makeconfig.php's config, so a new value may hold only characters that no
// encoding, escaping or decoding on the way changes: letters, digits and _ in the user, and
// printable ASCII except ' " \ & < > in the password, with no space at either end. Anything
// else is refused in $message. A value stored before these checks, resubmitted unchanged by
// the edit form, is kept as it is.
function db_account( $metadataID, &$message )
{
  global $link;
  $query  = "SELECT dbuser, dbpasswd FROM metadata WHERE metadataID = " . (int) $metadataID;
  $result = mysqli_query( $link, $query )
            or die("Query failed : $query<br />\n" . mysqli_error($link));
  $old    = mysqli_fetch_array( $result, MYSQLI_ASSOC );

  $user = (string) $_POST['dbuser'];
  if ( $old && $user === meta_text( $old['dbuser'] ) )
    $user = (string) $old['dbuser'];

  else
  {
    $user = trim( $user );
    if ( $user !== '' && ! preg_match( '/^[A-Za-z0-9_]{1,30}$/', $user ) )
      $message .= "--db user name can have at most 30 letters, digits or underscores.<br />";
  }

  $pw = (string) $_POST['dbpasswd'];
  if ( $old && $pw === meta_text( $old['dbpasswd'] ) )
    $pw = (string) $old['dbpasswd'];

  else if ( $pw !== '' )
  {
    if ( strlen( $pw ) > 30 )
      $message .= "--db password can have at most 30 characters.<br />";

    if ( ! preg_match( '/^[ !#-%(-;=?-\[\]-~]*$/', $pw ) )
      $message .= '--db password can have letters, digits, spaces and !#$%()*+,-./:;=?@[]^_`{|}~,'
                . ' but not &#039; &quot; \ &amp; &lt; &gt; or accented letters.<br />';

    else if ( $pw !== trim( $pw ) )
      $message .= "--db password cannot begin or end with a space.<br />";
  }

  return array( addslashes( $user ), addslashes( $pw ) );
}

// Function to display and navigate records
function display_record()
{
  global $link;
  // Find a record to display
  $metadataID = get_id();
  if ($metadataID === false)
    return;

  $query  = "SELECT institution, inst_abbrev, dbname, dbuser, dbpasswd, dbhost, limshost, " .
            "admin_fname, admin_lname, admin_email, " .
            "lab_name, lab_contact, location, " .
            "instrument_name, instrument_serial, " .
            "status " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query( $link, $query ) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  $row    = mysqli_fetch_array($result, MYSQLI_ASSOC);

  // Create local variables; make sure IE displays empty cells properly.
  // Escaped, so stored markup shows as text.
  foreach ($row as $key => $value)
  {
    $$key = (empty($value)) ? "&nbsp;" : nl2br( meta_html( $value ) );
  }

  global $request_status;               // From lib/selectboxes.php
  $status = $request_status[ $status ];

echo<<<HTML
  <form action="{$_SERVER['PHP_SELF']}" method='post'>
  <table cellspacing='0' cellpadding='10' class='style1'>
    <thead>
      <tr><th colspan='8'>Process LIMS Instance Requests</th></tr>
    </thead>
    <tfoot>
      <tr><td colspan='2'><input type='submit' name='edit' value='Edit' />
                          <input type='submit' name='create' value='Create Instance' />
                          <input type='submit' name='login_info' value='Display Login Info' />
                          <input type='submit' name='email_login' value='Email Login Info' />
                          <input type='hidden' name='metadataID' value='$metadataID' />
          </td></tr>
    </tfoot>
    <tbody>
      <tr><th colspan='2'>Information about the Database</th></tr>
      <tr><th>Institution:</th>
          <td>$institution</td></tr>
      <tr><th>Institution Abbreviation:</th>
          <td>$inst_abbrev</td></tr>
      <tr><th>Database Name:</th>
          <td>$dbname</td></tr>
      <tr><th>The LIMS Username:</th>
          <td>$dbuser</td></tr>
      <tr><th>The LIMS Password:</th>
          <td>$dbpasswd</td></tr>
      <tr><th>The DB Server Name:</th>
          <td>$dbhost</td></tr>
      <tr><th>The LIMS Server Name:</th>
          <td>$limshost</td></tr>
      <tr><th colspan='2'>Information about the Administrator</th></tr>
      <tr><th>First Name:</th>
          <td>$admin_fname</td></tr>
      <tr><th>Last Name:</th>
          <td>$admin_lname</td></tr>
      <tr><th>Email:</th>
          <td>$admin_email</td></tr>
      <tr><th colspan='2'>Information about the Facility</th></tr>
      <tr><th>The Facility Name:</th>
          <td>$lab_name</td></tr>
      <tr><th>Facility Contact Information:</th>
          <td>$lab_contact</td></tr>
      <tr><th>Brief location of the facility:</th>
          <td>$location</td></tr>
      <tr><th colspan='2'>Information about the AUC Instrument</th></tr>
      <tr><th>The name of the AUC Instrument:</th>
          <td>$instrument_name</td></tr>
      <tr><th>The Instrument Serial #:</th>
          <td>$instrument_serial</td></tr>
      <tr><th>Status:</th>
          <td>$status</td></tr>
    </tbody>
  </table>
  </form>

HTML;
}

// Function to figure out which record to display
function get_id()
{
  global $link;
  // See if we are being directed to a particular record
  if (isset($_GET['ID']))
    return( $_GET['ID'] );

  // We don't know which record, so just find the first one
  $query  = "SELECT metadataID FROM metadata " .
            "ORDER BY updateTime DESC " .
            "LIMIT 1 ";
  $result = mysqli_query( $link, $query )
      or die("Query failed : $query<br />\n" . mysqli_error($link));

  if (mysqli_num_rows($result) == 1)
  {
    list($metadataID) = mysqli_fetch_array($result);
    return( $metadataID );
  }

  // If we're here, there aren't any records
echo<<<HTML
  <form action='{$_SERVER[PHP_SELF]}' method='post'>
  <table cellspacing='0' cellpadding='10' class='style1'>
    <thead>
      <tr><th colspan='2'>Process LIMS Instance Requests</th></tr>
    </thead>
    <tfoot>
      <tr><td colspan='2'><input type='submit' name='new' value='New' />
          </td></tr>
    </tfoot>
    <tbody>
      <tr><th>Status:</th>
          <td>There are no records to display</td></tr>
    </tbody>
  </table>
  </form>

HTML;

  return( false );
}

// Function to edit a record
function edit_record()
{
  global $link;
  // Get the record we need to edit
  if ( isset( $_POST['edit'] ) )
    $metadataID = $_POST['metadataID'];

  else if ( isset( $_GET['edit'] ) )
    $metadataID = $_GET['edit'];

  else
  {
    // How did we get here?
    echo "<p>There was a problem with the edit request.</p>\n";
    return;
  }

  $query  = "SELECT institution, inst_abbrev, dbname, dbuser, dbpasswd, dbhost, limshost, " .
            "admin_fname, admin_lname, admin_email, " .
            "lab_name, lab_contact, location, " .
            "instrument_name, instrument_serial, " .
            "status " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query( $link, $query ) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  $row = mysqli_fetch_array($result);


  // Escaped for the single-quoted value='...', so ' " & < > resubmit as stored
  $institution         = meta_html( $row['institution'] );
  $inst_abbrev         = meta_html( $row['inst_abbrev'] );
  $dbname              = meta_html( $row['dbname'] );
  $dbuser              = meta_html( $row['dbuser'] );
  $dbpasswd            = meta_html( $row['dbpasswd'] );
  $dbhost              = meta_html( $row['dbhost'] );
  $limshost            = meta_html( $row['limshost'] );
  $admin_fname         = meta_html( $row['admin_fname'] );
  $admin_lname         = meta_html( $row['admin_lname'] );
  $admin_email         = meta_html( $row['admin_email'] );
  $lab_name            = meta_html( $row['lab_name'] );
  $lab_contact         = meta_html( $row['lab_contact'] );
  $location            = meta_html( $row['location'] );
  $instrument_name     = meta_html( $row['instrument_name'] );
  $instrument_serial   = meta_html( $row['instrument_serial'] );
  $status              =                                   $row['status'];


  $status      = $row['status'];
  $status_text = request_status_select( 'status', $status );

echo<<<HTML
  <form action="{$_SERVER['PHP_SELF']}" method="post">
  <table cellspacing='0' cellpadding='10' class='style1'>
    <thead>
      <tr><th colspan='8'>Process LIMS Instance Requests</th></tr>
    </thead>
    <tfoot>
      <tr><td colspan='2'><input type='submit' name='update' value='Update' />
                          <input type='hidden' name='metadataID' value='$metadataID' />
                          <input type='reset' /></td></tr>
    </tfoot>
    <tbody>

    <tr><th colspan='2'>Information about the Database</th></tr>
    <tr><th>Institution:</th>
        <td><input type='text' name='institution' size='40'
                   maxlength='255' value='$institution' /></td></tr>
    <tr><th>Short Abbreviation for the Institution (10 chars max):</th>
        <td><input type='text' name='inst_abbrev' size='40'
                   maxlength='10' value='$inst_abbrev' /></td></tr>
    <tr><th>Database Name:</th>
        <td><input type='text' name='dbname' size='40'
                   maxlength='30' value='$dbname' /></td></tr>
    <tr><th>The LIMS Username:</th>
        <td><input type='text' name='dbuser' size='40'
                   maxlength='30' value='$dbuser' /></td></tr>
    <tr><th>The LIMS Password:</th>
        <td><input type='text' name='dbpasswd' size='40'
                   maxlength='30' value='$dbpasswd' /></td></tr>
    <tr><th>The DB Server Name:</th>
        <td><input type='text' name='dbhost' size='40'
                   maxlength='30' value='$dbhost' /></td></tr>
    <tr><th>The LIMS Server Name:</th>
        <td><input type='text' name='limshost' size='40'
                   maxlength='30' value='$limshost' /></td></tr>
    <tr><th colspan='2'>Information about the Administrator</th></tr>
    <tr><th>First Name:</th>
        <td><input type='text' name='admin_fname' size='40'
                   maxlength='30' value='$admin_fname' /></td></tr>
    <tr><th>Last Name:</th>
        <td><input type='text' name='admin_lname' size='40'
                   maxlength='30' value='$admin_lname' /></td></tr>
    <tr><th>Email:</th>
        <td><input type='text' name='admin_email' size='40'
                   maxlength='63' value='$admin_email' /></td></tr>
    <tr><th>Password (for no change leave blank):</th>
        <td><input type='password' name='admin_pw1' size='40'
                   maxlength='80' /></td></tr>
    <tr><th>Password again (must match):</th>
        <td><input type='password' name='admin_pw2' size='40'
                   maxlength='80' /></td></tr>
    <tr><th colspan='2'>Information about the Lab</th></tr>
    <tr><th>Facility Name:</th>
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
    <tr><th>Status:</th>
        <td>$status_text</td></tr>


    </tbody>
  </table>
  </form>

HTML;
}

// Function to display the instance's login information
function login_info()
{
  global $link;
  // Get the record we need to edit
  if ( isset( $_POST['metadataID'] ) )
    $metadataID = $_POST['metadataID'];

  else
  {
    // How did we get here?
    echo "<p>There was a problem with the login info request.</p>\n";
    return;
  }

  $query  = "SELECT institution, inst_abbrev, dbname, dbuser, dbpasswd, dbhost, limshost, " .
            "admin_email, " .
            "secure_user, secure_pw " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query( $link, $query ) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  list( $institution,
        $inst_abbrev,
        $new_dbname,
        $new_dbuser,
        $new_dbpasswd,
        $new_dbhost,
        $new_limshost,
        $admin_email,
        $new_secureuser,
        $new_securepw )   = mysqli_fetch_array( $result );

  // Only in comment lines of the scripts below, so no line break
  $institution    = comment_text( $institution );
  $new_grantsfile = $new_dbname . '_grants.sql';

  global $sql_dir;

  // As create_instance.php: grants first, and any error stops the script.
  $script = <<<TEXT
#!/bin/bash
# A script to create the $institution database
set -e

echo "Enter the sql root password here";
read -s -p "Sql Root Password : " PASSW
LOGIN="-u root -p\${PASSW}"

mysql \${LOGIN} < $new_grantsfile
mysqladmin \${LOGIN} CREATE $new_dbname

pushd $sql_dir
mysql \${LOGIN} $new_dbname < us3.sql
mysql \${LOGIN} $new_dbname < us3_procedures.sql
mysql \${LOGIN} $new_dbname < us3_counter_reset.sql
mysql \${LOGIN} $new_dbname < us3_row_version_triggers.sql
popd
TEXT;

  $grants = <<<TEXT
--
-- $new_grantsfile
--
-- Establishes the grants needed for the $institution database
--

GRANT ALL ON $new_dbname.* TO '$new_dbuser'@'localhost' IDENTIFIED BY '$new_dbpasswd';
GRANT ALL ON $new_dbname.* TO '$new_dbuser'@'%' IDENTIFIED BY '$new_dbpasswd';
GRANT EXECUTE ON $new_dbname.* TO '$new_secureuser'@'%' IDENTIFIED BY '$new_securepw' REQUIRE SSL;
GRANT ALL ON $new_dbname.* TO 'us3php'@'localhost';
GRANT SELECT,INSERT,UPDATE on $new_dbname.* to 'gfac'@'localhost';

TEXT;

  $hints = <<<TEXT
Database Setup Information

DB Connection Name: $new_secureuser
DB Password:        $new_securepw
Database Name:      $new_dbname
Host Address:       $new_dbhost


Admin Investigator Setup Information
Investigator Email:    $admin_email
Investigator Password: the one entered in the request form

LIMS Setup
URL:                https://$new_limshost/$new_dbname
DB User:            $new_dbuser
DB Pw:              $new_dbpasswd
DB Name:            $new_dbname
DB Host:            $new_dbhost 
TEXT;

  global $full_path;
  $makeconfigfile = $full_path . 'makeconfig.php';
 
  $setupLIMS = <<<TEXT
#!/bin/bash
# A script to create the $institution LIMS

DIR=\$(pwd)
htmldir="/srv/www/htdocs\uslims3"

cd $htmldir
git checkout https://github.com/ehb54/us3lims_dbinst.git \$htmldir/$new_dbname
mkdir \$htmldir/$new_dbname/data
#sudo chgrp apache \$htmldir/$new_dbname/data
chmod g+w \$htmldir/$new_dbname/data

#Now make the config.php file
php $makeconfigfile $new_dbname
vi \$htmldir/$new_dbname/config.php

TEXT;

  echo <<<HTML

  <h3>Login hints</h3>
  <pre>$hints</pre>

  <h3>The database creation script</h3>
  <pre>$script</pre>

  <h3>The grants script</h3>
  <pre>$grants</pre>

  <h3>The LIMS setup script</h3>
  <pre>$setupLIMS</pre>

HTML;
}

?>
