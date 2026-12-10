<?php
/*
 * create_instance.php
 *
 * Use the information in the metadata table to set up a new db instance
 *
 */
include 'session.php';

// Are we authorized to view this page?
if ( ! isset($_SESSION['id']) )
{
  header('Location: index.php');
  exit();
} 

if ( ($_SESSION['userlevel'] != 4) &&
     ($_SESSION['userlevel'] != 5) )    // admin and super admin only
{
  header('Location: index.php');
  exit();
} 

include 'config.php';
include 'db.php';
include 'lib/utility.php';
global $link, $configs;

// Start displaying page
$page_title = "Create DB Instance";
include 'header.php';
?>
<!-- Begin page content -->
<div id='content'>

  <h1 class="title">Create DB Instance</h1>
  <!-- Place page content here -->

<?php
  if ( isset( $_POST['step_2'] ) )
    do_step2();

  else if ( isset( $_SESSION['metadataID'] ) )
    do_step1();

  else
    echo "<p>Error: you need to execute this program from " .
         "<a href='view_metadata.php'>here</a>.</p>\n";

?>
</div>

<?php
include $common_dir . 'footer.php';
exit();

function do_step1()
{
  global $link;
  // First time here
  $metadataID = $_SESSION['metadataID'];
  unset( $_SESSION['metadataID'] );

echo "MetadataID = $metadataID<br />";
  // Double check if this has been done before
  $query  = "SELECT status FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query($link,$query) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  if ( mysqli_num_rows( $result ) != 1 ) 
  {
    error( "Error: metadata record not found." );
    return;
  }

  $status = '';
  list( $status ) = mysqli_fetch_array( $result );
  if ( $status == 'completed' )
  {
    error( "Error: this database has already been set up." );
    return;
  }
echo "Metadata status = $status<br />";

  $query  = "SELECT institution, inst_abbrev, dbname, dbuser, dbpasswd, dbhost, limshost, " .
            "admin_email, admin_pw " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query($link,$query) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  list( $institution,
        $inst_abbrev,
        $new_dbname,
        $new_dbuser,
        $new_dbpasswd,
        $new_dbhost,
        $new_limshost,
        $admin_email,
        $admin_pw )   = mysqli_fetch_array( $result );

  // The institution goes into comment lines of the scripts, so no line break; the hints file
  // is plain text, so the password as typed (as step 2 hashes it), not HTML-encoded
  $institution    = comment_text( $institution );
  $admin_pw       = meta_text( $admin_pw );
  $new_secureuser = $inst_abbrev . '_sec';
  $new_securepw   = makeRandomPassword();
  $new_scriptfile = $new_dbname . '.sh';
  $new_grantsfile = $new_dbname . '_grants.sql';
  $new_hintsfile  = $new_dbname . '.txt';
  $new_tokenfile  = $new_dbname . '_token_accounts.sql';

  // Update the database right away with the secure user info
  $query  = "UPDATE metadata SET " .
            "secure_user = '$new_secureuser', " .
            "secure_pw = '$new_securepw' " .
            "WHERE metadataID = $metadataID ";
  mysqli_query($link,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link));

  global $sql_dir;
  $webuser_arg = escapeshellarg( $new_dbuser );
  $webpw_arg   = escapeshellarg( $new_dbpasswd );

  // The grants come first and any error stops the script, so a grant the server refuses
  // leaves no half-made database behind (a database-level grant needs no database yet).
  $script = <<<TEXT
#!/bin/bash
# A script to create the $institution database
set -e

echo "Use the root DB password here";
read -s -p "Password: " DBPW

mysql -u root -p\$DBPW < $new_grantsfile
mysqladmin -u root -p\$DBPW CREATE $new_dbname

pushd $sql_dir
mysql -u root -p\$DBPW $new_dbname < us3.sql
mysql -u root -p\$DBPW $new_dbname < us3_procedures.sql
mysql -u root -p\$DBPW $new_dbname < us3_counter_reset.sql
mysql -u root -p\$DBPW $new_dbname < us3_row_version_triggers.sql

# The account the web pages connect as: DML on the instance's tables except the account authority columns,
# which only the account procedures change. It is named {$new_dbuser}_web and its password is derived from
# the instance account's, so makeconfig.php computes the same one.
if [ -x tools/web_runtime_account.sh ]; then
  ( set -o pipefail; MYSQL="mysql -u root -p\$DBPW" tools/web_runtime_account.sh $new_dbname $webuser_arg $webpw_arg | mysql -u root -p\$DBPW )
else
  echo "WARNING: $sql_dir/tools/web_runtime_account.sh is missing, so no restricted web account was made." >&2
  echo "Use a 4.3 us3_sql checkout, then rerun this script, or this instance's pages will not connect." >&2
  exit 1
fi
popd

# The session token accounts and the issuer's registration; the file holds their passwords, so it is mode 0600.
mysql -u root -p\$DBPW $new_dbname < $new_tokenfile

TEXT;

  // Hosts the server matches under skip-name-resolve only: MariaDB 10.11 refuses a grant
  // to an account at the server's host name, which it ignores in that mode.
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
Investigator Email: $admin_email
Investigator Password: $admin_pw

LIMS URL:              https://$new_limshost/$new_dbname
TEXT;

  global $output_dir;
  $current_dir = getcwd();
  chdir( $output_dir );

  // Let's make sure the instance directory is there
  if ( ! file_exists( $new_dbname ) )
    mkdir( $new_dbname, 0755 );

  $instance_dir = $output_dir . $new_dbname . '/';
  file_put_contents( $instance_dir . $new_scriptfile, $script );
  file_put_contents( $instance_dir . $new_hintsfile,  $hints  );
  file_put_contents( $instance_dir . $new_grantsfile, $grants );
  file_put_contents( $instance_dir . $new_tokenfile, token_account_sql( $new_dbname, $new_dbuser, $new_dbpasswd ) );
  chmod( $instance_dir . $new_tokenfile, 0600 );
  chmod( $instance_dir . $new_scriptfile, 0755 );

  echo <<<HTML
  <p>Step 1</p>

  <p>Creating a database for $institution includes the following steps:</p>
  <ul><li>Enable the LIMS user</li>
      <li>Create the database</li>
      <li>Load the database definition</li>
      <li>Load the stored procedures</li>
  </ul>

  <p>Two script files called $new_scriptfile and $new_grantsfile have been 
     created for you in the us3 user&rsquo;s $instance_dir directory that
     do all of this. As the us3 user, execute the shell script $new_scriptfile 
     from there, as it depends on having the UltraScanIII sql script files 
     in a particular place relative to this directory. The grant file will 
     be included automatically. You will need to use the root password for 
     mysql each time a password is requested. Then click Next--&gt;</p>

  <form action={$_SERVER['PHP_SELF']} method='post' >
    <input type='submit' name='step_2' value='Next--&gt;' />
    <input type='hidden' name='metadataID' value='$metadataID' />
  </form>

HTML;
}

function do_step2()
{
  global $link, $globaldbuser, $globaldbpasswd, $globaldbname, $globaldbhost;
  $metadataID = $_POST['metadataID'];

  setup_DB( $metadataID );

  $query  = "SELECT institution, dbname, dbuser, dbpasswd, dbhost " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query($link,$query) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  if ( mysqli_num_rows( $result ) != 1 ) return;

  list( $institution,
        $new_dbname,
        $new_dbuser,
        $new_dbpasswd,
        $new_dbhost )    = mysqli_fetch_array( $result );

  // Into a comment line of the script below, so no line break
  $institution = comment_text( $institution );

  global $full_path;
  $makeconfigfile = $full_path . 'makeconfig.php';
 
  $cnfpath = us3_home() . '/lims/database/utils/db_config.php';

  $instances_dir = us3_home() . '/lims/etc/config/instances';
  $setupLIMS = <<<TEXT
#!/bin/bash
# A script to create the $institution LIMS

DIR=\$(pwd)
htmldir="/srv/www/htdocs/uslims3"

# All or nothing: a step that fails removes what this run made, so rerunning
# this script as printed starts clean. The checks come before anything is made.
made=""
fail() {
  echo "\$1" >&2
  if [ -n "\$made" ]; then
    echo "removing what this run made, so this script can be rerun: \$made" >&2
    rm -rf \$made
  fi
  exit 1
}

# The host's dbinst base comes with instances/, from the roles or uslims_upgrade.php --apply.
test -w $instances_dir || {
  echo "$instances_dir is missing or unwritable: this host has no dbinst base yet." >&2
  echo "Run php ~us3/lims/database/utils/uslims_upgrade.php --apply as root, then rerun this script." >&2
  exit 1
}
# The dbinst ref comes from db_config.php: unreadable, it would silently clone dbinst's default branch.
[ ! -e $cnfpath ] || [ -r $cnfpath ] || {
  echo "$cnfpath can't be read by \$(id -un), so this script can't tell which dbinst to clone; make it readable by that account, then rerun this script." >&2
  exit 1
}
for path in \$htmldir/$new_dbname $instances_dir/$new_dbname.php; do
  test -e \$path && {
    echo "\$path already exists and this script did not make it; move it aside, then rerun this script." >&2
    exit 1
  }
done

made="\$htmldir/$new_dbname"
git clone https://github.com/ehb54/us3lims_dbinst.git \$htmldir/$new_dbname ||
  fail "git clone of us3lims_dbinst into \$htmldir/$new_dbname failed"
# The dbinst ref is read when this script runs, so a corrected db_config.php entry takes effect on a rerun.
# A missing, empty or unrendered "SET-" entry names no ref: the clone stays on dbinst's default branch.
fix_ref="set the dbinst entry in $cnfpath's \\\$repo_branches to a branch or tag published at https://github.com/ehb54/us3lims_dbinst.git that has lib/dbinst_config_loader.php, then rerun this script"
ref=\$(php -r '@include \$argv[1]; \$r = trim( (string) ( \$repo_branches["https://github.com/ehb54/us3lims_dbinst.git"] ?? "" ) ); echo strpos( \$r, "SET-" ) === 0 ? "" : \$r;' $cnfpath)
if [ -n "\$ref" ]; then
  ( cd \$htmldir/$new_dbname && git checkout "\$ref" ) ||
    fail "could not check out dbinst '\$ref' in \$htmldir/$new_dbname: \$fix_ref"
fi
test -f \$htmldir/$new_dbname/lib/dbinst_config_loader.php ||
  fail "dbinst '\${ref:-default branch}' has no config loader: \$fix_ref"
mkdir \$htmldir/$new_dbname/data || fail "could not make \$htmldir/$new_dbname/data"
#sudo chgrp apache \$htmldir/$new_dbname/data
chmod g+w \$htmldir/$new_dbname/data || fail "could not make \$htmldir/$new_dbname/data group-writable"

new_orgsite=$(hostname)
new_ipaddress=$(resolveip -s `hostname`)

# Create the validated instance overlay and the small compatibility config.php.
made="\$made $instances_dir/$new_dbname.php"
php $makeconfigfile $new_dbname "\$new_orgsite" "\$new_ipaddress" --base-overlay ||
  fail "makeconfig.php could not write the instance's configuration (its message is above)"
made=""

echo "setting default cluster authorizations"
echo php ~us3/lims/bin/set_cluster_authorizations.php $new_dbname updatepeople
php ~us3/lims/bin/set_cluster_authorizations.php $new_dbname updatepeople

echo "restarting services for enabling of autoflow"
echo php ~us3/lims/bin/services.php restart
php ~us3/lims/bin/services.php restart
TEXT;

  global $output_dir;
  $instance_dir = $output_dir . $new_dbname . '/';
  $new_LIMSfile = $new_dbname . 'LIMS.sh';
  file_put_contents( $instance_dir . $new_LIMSfile, $setupLIMS );
  chmod( $instance_dir . $new_LIMSfile, 0755 );

  echo <<<HTML
  <p>Step 2</p>

  <p>Setting up the LIMS code involves the following steps:</p>

  <ul><li>Check out LIMS code for $institution</li>
      <li>Create the LIMS data directory</li>
      <li>Create the config.php file</li>
  </ul>

  <p>A script file called $new_LIMSfile has been created for you in the us3 
     user&rsquo;s $instance_dir directory that does all of this. As the us3 
     user, execute the script. It creates the instance overlay and
     config.php and stops if anything fails. Check its output against
     this information:</p>

  <table cellspacing='0' cellpadding='3' class='text-left'>
    <tr><th>Database name:</th><td>$new_dbname</td></tr>
    <tr><th>Database user:</th><td>$new_dbuser</td></tr>
    <tr><th>DB User Password:</th><td>$new_dbpasswd</td></tr>
    <tr><th>Server name:</th><td>$new_dbhost</td></tr>
    <tr><th>Global DB User:</th><td>$globaldbuser</td></tr>
    <tr><th>Global DB password:</th><td>$globaldbpasswd</td></tr>
    <tr><th>Global DB name:</th><td>$globaldbname</td></tr>
    <tr><th>Global DB host:</th><td>$globaldbhost</td></tr>
  </table>

  <p>The database instance has been created.</p>

HTML;

  // Mail the administrator automatically
  email_login_info( $metadataID, $link );
}

function setup_DB( $metadataID )
{
  global $link;
  // Let's just get everything we're going to need
  $query  = "SELECT institution, dbname AS new_dbname, dbuser AS new_dbuser, " .
            "dbpasswd AS new_dbpasswd, dbhost AS new_dbhost, " .
            "admin_fname, admin_lname, admin_email, admin_pw, " .
            "lab_name, lab_contact, " .
            "instrument_name, instrument_serial, " .
            "status " .
            "FROM metadata " .
            "WHERE metadataID = $metadataID ";
  $result = mysqli_query($link,$query) 
            or die("Query failed : $query<br />\n" . mysqli_error($link));

  $row    = mysqli_fetch_array($result, MYSQLI_ASSOC);

  // Create local variables
  foreach ($row as $key => $value)
  {
    $$key = (empty($value)) ? "" : html_entity_decode( stripslashes( nl2br($value) ), ENT_COMPAT | ENT_HTML401 );
  }

  $admin_pw_hash = MD5( $admin_pw );

  // Now switch databases
  $link2 = mysqli_connect( $new_dbhost, $new_dbuser, $new_dbpasswd, $new_dbname )
           or die("Could not connect to database server or select $new_dbname. ");


  // The dispatch scheduler tables come with us3.sql (us3_dispatch.sql); without them the
  // instance cannot record a pool submission.
  $missing = array();
  foreach ( array( 'dispatch_request', 'dispatch_attempt', 'dispatch_event' ) as $table ) {
    $res = mysqli_query( $link2, "SHOW TABLES LIKE '$table'" );
    if ( !$res || mysqli_num_rows( $res ) == 0 )
      $missing[] = $table;
  }
  if ( $missing )
    die( "Error: $new_dbname has no " . implode( ', ', $missing ) . " table; load it with us3.sql from a 4.3.0"
       . " us3_sql checkout (\$sql_dir in config.php)" );

  // Row versions: the sequence and table us3.sql loads, and both triggers on every table with the
  // row-version columns, which the script loads last
  $res = mysqli_query( $link2, "SELECT ( SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
                             . " AND TABLE_NAME IN ( 'us3_row_version_seq', 'operationRecord' ) ),"
                             . " ( SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = DATABASE()"
                             . " AND c.COLUMN_NAME = 'rowVersion' AND ( SELECT COUNT(*) FROM information_schema.TRIGGERS t"
                             . " WHERE t.TRIGGER_SCHEMA = DATABASE() AND t.EVENT_OBJECT_TABLE = c.TABLE_NAME"
                             . " AND t.TRIGGER_NAME IN ( CONCAT( c.TABLE_NAME, '_bi_version' ), CONCAT( c.TABLE_NAME, '_bu_version' ) ) ) < 2 ),"
                             . " ( SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'rowVersion' )" );
  $row = $res ? mysqli_fetch_row( $res ) : array( 0, 1, 0 );
  if ( $row[0] < 2 || $row[1] > 0 || $row[2] == 0 )
    die( "Error: $new_dbname has no row-version sequence or triggers; run the whole script from step 1, with"
       . " us3_sql from a 4.3.0 checkout (\$sql_dir in config.php)" );

  // These rows are made by newinst, for no person of the new instance
  $client = 'lims/newinst ' . trim( (string) @file_get_contents( __DIR__ . '/VERSION' ) );
  mysqli_query( $link2, "SET @US3_ACTING_ID = 0, @US3_ID = NULL, @US3_CLIENT = '"
                      . mysqli_real_escape_string( $link2, substr( trim( $client ), 0, 64 ) ) . "'" )
        or die( "Query failed : could not set the writer for $new_dbname<br />\n" . mysqli_error( $link2 ) );

  // The decoded values below go into SQL strings: an apostrophe (King's College) would
  // otherwise fail the insert after the database has been made
  foreach ( array( 'institution', 'admin_fname', 'admin_lname', 'admin_email',
                   'lab_name', 'lab_contact', 'instrument_name', 'instrument_serial' ) as $key )
    $$key = mysqli_real_escape_string( $link2, $$key );

  // Administrator record
  $guid = uuid();
  $query  = "INSERT INTO people SET " .
            "personGUID = '$guid', " .
            "fname = '$admin_fname', " .
            "lname = '$admin_lname', " .
            "email = '$admin_email', " .
            "password = '$admin_pw_hash', " .
            "organization = '$institution', " .
            "activated = true, " .
            "userlevel = 0, " .
            "userNamePAM = '$admin_email' ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));
  $admin_id = mysqli_insert_id($link2);

  // The institution's lab
  // One is already created in the sql scripts
  $query  = "UPDATE lab SET " .
            "name = '$lab_name', " .
            "building = '$lab_contact', " .
            "dateUpdated = NOW() " .
            "WHERE labID = 1 ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));
  $lab_id = 1;

  // The instrument in the lab
  $query  = "INSERT INTO instrument SET " .
            "name = '$instrument_name', " .
            "labID = '$lab_id', " .
            "serialNumber = '$instrument_serial', " .
            "dateUpdated = NOW() ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));
  $instrument_id = mysqli_insert_id($link2);

  // Set permits for these users to use the instrument
  $query  = "INSERT INTO permits SET " .
            "personID = $admin_id, " .
            "instrumentID = $instrument_id ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));

  // Create a couple of abstract channels
  $query  = "INSERT INTO abstractChannel SET " .
            "abstractChannelID   = 1, " .
            "channelType         = 'sample', " .
            "channelShape        = 'sector', " .
            "abstractChannelGUID = 'fa703797-caff-1c44-3d0d-4f89149c0fe0', " .
            "name                = 'UTHSCSA Abstract Channel #1', " .
            "number              = 101, " .
            "radialBegin         = 0.0, " .
            "radialEnd           = 0.0, " .
            "degreesWide         = 0.0, " .
            "degreesOffset       = 0.0, " .
            "radialBandTop       = 0.0, " .
            "radialBandBottom    = 0.0, " .
            "radialMeniscusPos   = 0.0, " .
            "dateUpdated         = NOW()";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));

  $query  = "INSERT INTO abstractChannel SET " .
            "abstractChannelID   = 2, " .
            "channelType         = 'sample', " .
            "channelShape        = 'sector', " .
            "abstractChannelGUID = 'dfb2aa83-a0c1-b724-59d4-4ddbd1e41cc2', " .
            "name                = 'UTHSCSA Abstract Channel #2', " .
            "number              = 102, " .
            "radialBegin         = 0.0, " .
            "radialEnd           = 0.0, " .
            "degreesWide         = 0.0, " .
            "degreesOffset       = 0.0, " .
            "radialBandTop       = 0.0, " .
            "radialBandBottom    = 0.0, " .
            "radialMeniscusPos   = 0.0, " .
            "dateUpdated         = NOW()";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));

  // Create a couple of channels to be used
  // For now just choose abstract channels to base them on
  $guid = uuid();
  $query  = "INSERT INTO channel SET " .
            "abstractChannelID = 1, " .
            "channelGUID = '$guid', " .
            "comments = 'Record generated automatically by newlims program.' , " .
            "dateUpdated = NOW() ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));

  $guid = uuid();
  $query  = "INSERT INTO channel SET " .
            "abstractChannelID = 2, " .
            "channelGUID = '$guid', " .
            "comments = 'Record generated automatically by newlims program.' , " .
            "dateUpdated = NOW() ";
  mysqli_query($link2,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link2));

  // Add the us3 admins to this database, unless this site has opted out.
  // True by default, so existing behavior is unchanged until a site admin
  // sets it explicitly.
  global $seed_developer_accounts;
  if ( ! isset( $seed_developer_accounts ) || $seed_developer_accounts )
    add_admins( $link2 );

  // Update status in metadata DB
  global $link, $dbhost, $dbusername, $dbpasswd, $dbname;
  $link = mysqli_connect( $dbhost, $dbusername, $dbpasswd, $dbname ) 
          or die("Could not connect to database server or select $dbname. ");
  $query  = "UPDATE metadata SET " .
            "status = 'completed' " .
            "WHERE metadataID = $metadataID ";
  mysqli_query($link,$query) 
        or die("Query failed : $query<br />\n" . mysqli_error($link));

}

// Function to add the us3 admins to the current database
function add_admins( $link2 )
{
  global $configs;
  // Start queries
  $md5_super  = $configs[ 'superuser' ][ 'md5' ];
  $email_list = array();
  $query  = "SELECT email FROM people ";
  $result = mysqli_query( $link2, $query );
  while ( list( $email ) = mysqli_fetch_array( $result ) )
    $email_list[] = $email;

  // Guard against possibility that one of us is the one requesting
  if ( in_array( 'demeler@gmail.com', $email_list ) )
  {
    $query  = "UPDATE people SET ";
    $where  = "WHERE email   = 'demeler@gmail.com' ";
  }

  else
  {
    $guid   = uuid();
    $query  = "INSERT INTO people SET " .
              "personGUID    = '$guid', " .
              "email = 'demeler@gmail.com', ";
    $where  = "";
  }

  $query   .= "fname         = 'Borries', " .
              "lname         = 'Demeler', " .
              "address       = '32 Campus Drive', " .
              "city          = 'Missoula', " .
              "state         = 'MT', " .
              "zip           = '59812', " .
              "country       = 'US', " .
              "phone         = '406-285-1935', " .
              "password      = '$md5_super', " .
              "organization  = 'University of Montana', " .
              "username      = 'us3demeler', " .
              "activated     = 1, " .
              "userlevel     = 4, " .
              "userNamePAM   = 'demeler@gmail.com' " .
              $where ;
  $result   = mysqli_query( $link2, $query );
  if ( ! $result )
    echo "Query failed : $query\n" . mysqli_error($link2);

  if ( in_array( 'alexsav.science@gmail.com', $email_list ) )
  {
    $query  = "UPDATE people SET ";
    $where  = "WHERE email   = 'alexsav.science@gmail.com' ";
  }

  else
  {
    $guid   = uuid();
    $query  = "INSERT INTO people SET " .
              "personGUID    = '$guid', " .
              "email = 'alexsav.science@gmail.com', ";
    $where  = "";
  }

  $query   .= "fname         = 'Alexey', " .
              "lname         = 'Savelyev', " .
              "address       = '32 Campus Drive', " .
              "city          = 'Missoula', " .
              "state         = 'MT', " .
              "zip           = '59812', " .
              "country       = 'US', " .
              "phone         = '555-555-5555', " .
              "password      = '$md5_super', " .
              "organization  = 'University of Montana', " .
              "username      = 'us3savelyev', " .
              "activated     = 1, " .
              "userlevel     = 5, " .
              "userNamePAM   = 'alexsav.science@gmail.com' " .
              $where ;
  $result = mysqli_query( $link2, $query );
  if ( ! $result )
    echo "Query failed : $query\n" . mysqli_error($link2);

  if ( in_array( 'emre.brookes@umontana.edu', $email_list ) )
  {
    $query  = "UPDATE people SET ";
    $where  = "WHERE email   = 'emre.brookes@umontana.edu' ";
  }

  else
  {
    $guid   = uuid();
    $query  = "INSERT INTO people SET " .
              "personGUID    = '$guid', " .
              "email = 'emre.brookes@umontana.edu', ";
    $where  = "";
  }

  $query   .= "fname         = 'Emre', " .
              "lname         = 'Brookes', " .
              "address       = '32 Campus Drive', " .
              "city          = 'Missoula', " .
              "state         = 'MT', " .
              "zip           = '59812', " .
              "country       = 'US', " .
              "phone         = '406-203-0055', " .
              "password      = '$md5_super', "  .
              "organization  = 'University of Montana', " .
              "username      = 'us3brookes', " .
              "activated     = 1, " .
              "userlevel     = 4, " .
              "userNamePAM   = 'emre.brookes@umontana.edu' " .
              $where ;
  $result   = mysqli_query( $link2, $query );
  if ( ! $result )
    echo "Query failed : $query\n" . mysqli_error($link2);
}
