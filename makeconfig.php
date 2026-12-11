<?php
/*
 * makeconfig.php
 *
 * Creates a config.php file
 *
 */
include 'session.php';

/*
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
*/

include 'config.php';
include 'db.php';
include_once __DIR__ . '/lib/utility.php';

// The legacy mode remains the default for existing operational callers.
$base_overlay_mode = $_SERVER['argc'] == 5 &&
                     $_SERVER['argv'][4] == '--base-overlay';

// Make sure there is a parameter
if ( $_SERVER['argc'] != 4 && !$base_overlay_mode )
{
  fwrite( STDERR, "Usage: php makeconfig.php <db_name> <orgsite> <ipaddress> [--base-overlay]\n" );
  exit( 1 );
}

$new_dbname     = $_SERVER['argv'][1];
$new_orgsite    = $_SERVER['argv'][2];
$new_ipaddress  = $_SERVER['argv'][3];

if ( $base_overlay_mode &&
     !preg_match( '/^uslims3_[A-Za-z0-9_]+$/', $new_dbname ) )
{
  fwrite( STDERR, "Invalid db_name for base-overlay configuration\n" );
  exit( 1 );
}


$query  = "SELECT institution, dbuser, dbpasswd, dbhost, " .
          "secure_user, secure_pw, " .
          "admin_fname, admin_lname, admin_email, lab_contact " .
          "FROM metadata " .
          "WHERE dbname = '$new_dbname' ";

$result = mysqli_query( $link, $query );
if ( ! $result )
{
  fwrite( STDERR, "Query failed: " . mysqli_error( $link ) . "\n" );
  exit( 1 );
}

if ( mysqli_num_rows( $result ) != 1 )
{
  fwrite( STDERR, "$new_dbname not found\n" );
  exit( 1 );
}

list( $institution,
      $new_dbuser,
      $new_dbpasswd,
      $new_dbhost,
      $secure_user,
      $secure_pw,
      $admin_fname,
      $admin_lname,
      $admin_email,
      $lab_contact )   = mysqli_fetch_array( $result );

$today  = date("Y\/m\/d");
$year   = date( "Y" );

#$lab_contact = preg_replace( "/\r|\n/", "<br />", $lab_contact );
$lab_contact = preg_replace( "/\r/", "<br />", $lab_contact );

if ( $base_overlay_mode )
{
  require_once __DIR__ . '/lib/dbinst_config_generator.php';

  $config_root = us3_home() . '/lims/etc/config';
  $dbinst_dir = rtrim( $dest_path, '/' ) . '/' . $new_dbname;
  us3_newinst_require_dbinst_loader( $dbinst_dir );

  // The instance takes ipaddr and ipa_ext from the base; $new_ipaddress is only the legacy generator's.
  $overlay_values = array(
    'org_site'       => "$new_orgsite/$new_dbname",
    'admin'          => "$admin_fname $admin_lname",
    'admin_phone'    => $lab_contact,
    'admin_email'    => $admin_email,
    'dbusername'     => $new_dbuser,
    'dbpasswd'       => $new_dbpasswd,
    'dbname'         => $new_dbname,
    // Preserve existing makeconfig.php behavior: dbinst web access is local.
    'dbhost'         => 'localhost',
    'secure_user'    => $secure_user,
    'secure_pw'      => $secure_pw,
    'last_update'    => $today,
    'copyright_date' => $year,
    // The pages connect as the restricted web account; dbusername and dbpasswd stay the instance owner's.
    'web_dbusername' => $new_dbuser . '_web',
    // Same derivation as us3_sql's tools/web_runtime_account.sh, dbutils' web_account_password() and the playbooks' overlay-web-account.php.
    'web_dbpasswd'   => substr( hash_hmac( 'sha256', "us3-web:$new_dbname", $new_dbpasswd ), 0, 32 ),
    // enable_GMP/enable_PAM deliberately NOT written here: they are
    // optional overlay keys (us3_dbinst_config_overlay_optional_types(),
    // dbinst's dbinst_config_loader.php) precisely so an instance can
    // inherit whatever the v1 base configures unless an operator chooses
    // to override it. A hardcoded `false` here would silently force every
    // new instance off on a GMP- or PAM-enabled base. newinst has no
    // creation-time choice for either (CONFIGURATION.md documents the
    // manual edit as the only way to turn one on for a single instance);
    // not writing the key at all is the only way to let an instance
    // inherit the base's real value. Unlike this path, the legacy
    // generator just below has no base to inherit from at all -- its own
    // hardcoded false is that format's only sensible default, not a
    // precedent to copy here.
  ) + token_config_values( $new_dbname, $new_dbuser, $new_dbpasswd );

  $written = us3_newinst_write_base_overlay(
    $new_dbname, $overlay_values, $config_root, $dbinst_dir );
  echo "Created " . $written[ 'overlay' ] . "\n";
  echo "Created " . $written[ 'shim' ] . "\n";
  exit();
}

// Each value is written as a PHP literal, so quotes in stored metadata cannot end the string
$v = array_map( function( $s ) { return var_export( (string) $s, true ); }, array(
  'org_site'       => "$new_orgsite/$new_dbname",
  'admin'          => "$admin_fname $admin_lname",
  'admin_phone'    => $lab_contact,
  'admin_email'    => $admin_email,
  'dbusername'     => $new_dbuser,
  'dbpasswd'       => $new_dbpasswd,
  'dbname'         => $new_dbname,
  'secure_user'    => $secure_user,
  'secure_pw'      => $secure_pw,
  'ipaddr'         => $new_ipaddress,
  'full_path'      => "$dest_path$new_dbname/",
  'data_dir'       => "$dest_path$new_dbname/data/",
  'last_update'    => $today,
  'copyright_date' => $year,
  'site_author'    => instance_site_author( isset( $site_author ) ? $site_author : '' ) )
  + token_config_values( $new_dbname, $new_dbuser, $new_dbpasswd ) );

// create config.php script
$text = <<<TEXT
<?php
/*  Database and other configuration information - Required!!  
 -- Configure the Variables Below --

*/

// No exec(): SELinux denies httpd_t a shell, which left \$cfgfile empty.
\$us3pwentry         = function_exists( 'posix_getpwnam' ) ? posix_getpwnam( 'us3' ) : false;
\$cfgfile            = ( \$us3pwentry ? \$us3pwentry['dir'] : '/home/us3' ) . '/lims/.us3lims-web.ini';
if ( ! is_readable( \$cfgfile ) )
  \$cfgfile         = ( \$us3pwentry ? \$us3pwentry['dir'] : '/home/us3' ) . '/lims/.us3lims.ini';
\$configs            = parse_ini_file( \$cfgfile, true );
\$org_name           = 'UltraScan3 LIMS portal';
\$org_site           = {$v['org_site']};
\$site_author        = {$v['site_author']};
\$site_keywords      = 'ultrascan analytical ultracentrifugation lims';
                      # The website keywords (meta tag)
\$site_desc          = 'Website for the UltraScan3 LIMS portal'; # Site description

\$admin              = {$v['admin']};
\$admin_phone        = {$v['admin_phone']}; #'Office: <br />Fax: ';
\$admin_email        = {$v['admin_email']};

\$dbusername         = {$v['dbusername']};  # the name of the MySQL user
\$dbpasswd           = {$v['dbpasswd']};  # the password for the MySQL user
\$dbname             = {$v['dbname']};  # the name of the database
\$dbhost             = 'localhost'; # the host on which MySQL runs, generally localhost

// Secure user credentials
\$secure_user        = {$v['secure_user']}; # the secure username that UltraScan3 uses
\$secure_pw          = {$v['secure_pw']};   # the secure password that UltraScan3 uses

// Session token accounts: the issuer and the save executable
\$lims_token_issuer_user     = {$v['lims_token_issuer_user']};
\$lims_token_issuer_password = {$v['lims_token_issuer_password']};
\$token_save_user            = {$v['token_save_user']};
\$token_save_password        = {$v['token_save_password']};

// Global DB
\$globaldbuser       = 'gfac';  # the name of the MySQL user
\$globaldbpasswd     = \$configs[ 'gfac' ][ 'password' ]; # the password for the MySQL user
\$globaldbname       = 'gfac';  # the name of the database
\$globaldbhost       = 'localhost'; # the host on which MySQL runs, generally localhost

\$ipaddr             = {$v['ipaddr']}; # the primary IP address of the host machine
\$ipa_ext            = {$v['ipaddr']}; # the external IP address of the host machine
\$udpport            = 12233; # the port to send udp messages to

\$top_image          = '#';  # name of the logo to use
\$top_banner         = 'images/#';  # name of the banner at the top

\$full_path          = {$v['full_path']};  # Location of the system code
\$data_dir           = {$v['data_dir']}; # Full path
\$submit_dir         = '/srv/www/htdocs/uslims3/uslims3_data/'; # Full path
\$class_dir          = '/srv/www/htdocs/common/class/';       # Production class path
//\$class_dir          = '/srv/www/htdocs/common/class_devel/'; # Development class path
//\$class_dir          = '/srv/www/htdocs/common/class_local/'; # Local class path
\$common_dir         = '/srv/www/htdocs/common/';             # Shared header/footer/topmenu partials
\$disclaimer_file    = ''; # the name of a text file with disclaimer info

// Dates
date_default_timezone_set( 'America/Chicago' );
\$last_update        = {$v['last_update']}; # the date the website was last updated
\$copyright_date     = {$v['copyright_date']}; # copyright date
\$current_year       = date( 'Y' );

\$enable_GMP         = false;
  
// Important - if \$enable_PAM is changed, make sure to run
  // from directory ~us3/lims/database/utilities
  // 1. php uslims_permissions.php --grant-integrity uslims3_Demo --all-users --grant-integrity-fix
  // 2. php uslims_permissions.php --grant-integrity uslims3_Demo --grant-integrity-fix
\$enable_PAM         = false;

//////////// End of user specific configuration

// ensure a trailing slash
if ( \$data_dir[strlen(\$data_dir) - 1] != '/' )
  \$data_dir .= '/';

if ( \$submit_dir[strlen(\$submit_dir) - 1] != '/' )
  \$submit_dir .= '/';

if ( \$class_dir[strlen(\$class_dir) - 1] != '/' )
  \$class_dir .= '/';

if ( \$common_dir[strlen(\$common_dir) - 1] != '/' )
  \$common_dir .= '/';

/* Define our file paths */
if ( ! defined('HOME_DIR') ) 
{
  define('HOME_DIR', \$full_path );
}

if ( ! defined('DEBUG') ) 
{
  define('DEBUG', false );
}

\$is_cli = php_sapi_name() == 'cli';

include_once "elog.php";

TEXT;

if ( file_exists( $dest_path . $new_dbname ) )
  file_put_contents( $dest_path . "$new_dbname/config.php", $text );

else
{
  global $data_dir;

  file_put_contents( $data_dir . 'config.php', $text );
}
