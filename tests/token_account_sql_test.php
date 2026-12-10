<?php

## The session token accounts a new instance gets from create_instance.php's token_account_sql(): the issuer
## is registered and creates a session, the consumer uses a token but cannot create one, and loading the
## SQL again is harmless. Never point it at a real server.
##
## env US3_SQL_DIR: us3_sql with the session procedures (us3_sessions.sql)
##     TOKEN_DB_PORT, TOKEN_ROOT_PW: the throwaway server on 127.0.0.1 (defaults 3306 and no password)
##     TOKEN_SKIP_SSL=1 for a mysql client that insists on TLS, as a Homebrew one does against these servers

require_once dirname( __DIR__ ) . '/lib/utility.php';

$sql_dir  = getenv( 'US3_SQL_DIR' );
$port     = (int) ( getenv( 'TOKEN_DB_PORT' ) ?: 3306 );
$rootpw   = (string) getenv( 'TOKEN_ROOT_PW' );
$failures = 0;

function check( $ok, $what ) {
    global $failures;
    echo ( $ok ? "ok   " : "FAIL " ) . $what . "\n";
    $failures += $ok ? 0 : 1;
}
function must( $h, $sql ) {
    $r = mysqli_query( $h, $sql );
    if ( !$r ) {
        echo "SETUP FAILED: " . substr( $sql, 0, 200 ) . ": " . mysqli_error( $h ) . "\n";
        exit( 2 );
    }
    return $r;
}
function sh( $cmd ) {
    exec( "( $cmd ) 2>&1", $out, $rc );
    if ( $rc !== 0 ) {
        echo "SETUP FAILED: $cmd\n" . implode( "\n", $out ) . "\n";
        exit( 2 );
    }
}
function errno_of( $h, $sql ) {
    try {
        $r = mysqli_query( $h, $sql );
        if ( $r instanceof mysqli_result ) {
            mysqli_free_result( $r );
        }
        while ( mysqli_more_results( $h ) && mysqli_next_result( $h ) ) {
            $x = mysqli_use_result( $h );
            if ( $x ) {
                mysqli_free_result( $x );
            }
        }
        return $r ? 0 : mysqli_errno( $h );
    } catch ( mysqli_sql_exception $e ) {
        return (int) $e->getCode();
    }
}
function status_of( $h, $sql ) {
    $r = mysqli_query( $h, $sql );
    $row = $r ? mysqli_fetch_row( $r ) : null;
    if ( $r ) {
        mysqli_free_result( $r );
        while ( mysqli_more_results( $h ) && mysqli_next_result( $h ) ) {
        }
    }
    return $row ? (int) $row[ 0 ] : null;
}

if ( !$sql_dir || !is_readable( "$sql_dir/us3_sessions.sql" ) ) {
    echo "skipped: US3_SQL_DIR must name us3_sql with us3_sessions.sql\n";
    exit( 0 );
}

$tag   = 'tokn' . getmypid();
$db    = "{$tag}_db";
$owner = "{$tag}_own";
$guid  = '11111111-2222-4333-8444-555555555555';
$root  = mysqli_connect( '127.0.0.1', 'root', $rootpw, '', $port );   // NOSONAR a throwaway test server's root
$home  = sys_get_temp_dir() . "/$tag-home";
register_shutdown_function( function () use ( $root, $db, $owner, $home ) {
    mysqli_query( $root, "DROP DATABASE IF EXISTS `$db`" );
    foreach ( [ $owner, "{$owner}_tokiss", "{$owner}_toksave" ] as $u ) {
        foreach ( [ 'localhost', '%' ] as $host ) {
            mysqli_query( $root, "DROP USER IF EXISTS '$u'@'$host'" );
        }
    }
    @unlink( "$home/.my.cnf" );
    @rmdir( $home );
} );

$env = 'MYSQL_PWD=' . escapeshellarg( $rootpw );
if ( getenv( 'TOKEN_SKIP_SSL' ) ) {
    @mkdir( $home );
    file_put_contents( "$home/.my.cnf", "[client]\nskip-ssl\n" );
    $env .= ' HOME=' . escapeshellarg( $home );
}
$mysql = "$env mysql -h127.0.0.1 -P$port -uroot";
must( $root, "DROP DATABASE IF EXISTS `$db`" );
must( $root, "CREATE DATABASE `$db`" );
## The order of create_instance.php's script
foreach ( [ 'us3.sql', 'us3_procedures.sql', 'us3_counter_reset.sql', 'us3_row_version_triggers.sql' ] as $file ) {
    sh( 'cd ' . escapeshellarg( $sql_dir ) . " && $mysql $db < $file" );
}
must( $root, "INSERT INTO `$db`.people ( personID, personGUID, email, password, activated, userlevel, gmpReviewerRole, userNamePAM, account_enabled )
              VALUES ( 2, '$guid', 'a@example.org', MD5( 'pw' ), 1, 4, 'NONE', 'a', 1 )" );

$sql  = token_account_sql( $db, $owner, 'owner-pw' );
$file = sys_get_temp_dir() . "/$tag-token.sql";
file_put_contents( $file, $sql );
$iss_pw = substr( hash_hmac( 'sha256', "us3-token-issuer:$db", 'owner-pw' ), 0, 32 );
$con_pw = substr( hash_hmac( 'sha256', "us3-token-consumer:$db", 'owner-pw' ), 0, 32 );
check( strpos( $sql, "IDENTIFIED BY '$iss_pw'" ) !== false && strpos( $sql, "IDENTIFIED BY '$con_pw'" ) !== false,
       'the passwords are the HMAC of the instance password' );
check( strpos( $sql, 'create_session_for' ) !== false && substr_count( $sql, 'create_session_for' ) === 2, 'only the issuer is granted create_session_for' );

foreach ( [ 'first load', 'second load' ] as $round ) {
    sh( "$mysql $db < " . escapeshellarg( $file ) );
    $reg = mysqli_fetch_all( must( $root, "SELECT dbUser FROM `$db`.authSessionIssuer" ), MYSQLI_NUM );
    check( $reg === [ [ "{$owner}_tokiss" ] ], "$round: only the issuer is registered" );
    $iss = @mysqli_connect( '127.0.0.1', "{$owner}_tokiss", $iss_pw, $db, $port );
    $con = @mysqli_connect( '127.0.0.1', "{$owner}_toksave", $con_pw, $db, $port );
    check( (bool) $iss && (bool) $con, "$round: both accounts connect" );
    if ( !$iss || !$con ) {
        continue;
    }
    $token = bin2hex( random_bytes( 32 ) );
    check( status_of( $iss, "CALL create_session_for( '$guid', '$token', 'oidc', 600 )" ) === 0, "$round: the issuer creates a session" );
    check( errno_of( $con, "CALL get_user_info( '$guid', '$token' )" ) === 0, "$round: the consumer uses the token" );
    check( errno_of( $con, "CALL get_person_info( '$guid', '$token', 2 )" ) === 0, "$round: the consumer reads the person's own record, as the save executable does" );
    check( errno_of( $con, "SELECT last_error()" ) === 0 && errno_of( $con, "SELECT last_errno()" ) === 0, "$round: the consumer reads the last error" );
    check( errno_of( $con, "SELECT last_debug()" ) === 1370, "$round: but no other function (1370)" );
    check( errno_of( $con, "CALL create_session_for( '$guid', '" . bin2hex( random_bytes( 32 ) ) . "', 'oidc', 600 )" ) === 1370,
           "$round: the consumer cannot call create_session_for (1370)" );
    check( errno_of( $con, "CALL create_session( '$guid', 'pw', '" . bin2hex( random_bytes( 32 ) ) . "', 600 )" ) === 1370,
           "$round: nor create_session (1370)" );
    check( errno_of( $con, "CALL end_session( '$guid', '$token' )" ) === 0, "$round: the consumer ends the session" );
}
@unlink( $file );

## The values written to the instance configuration are the accounts' real credentials
$cfg = token_config_values( $db, $owner, 'owner-pw' );
check( array_keys( $cfg ) === [ 'lims_token_issuer_user', 'lims_token_issuer_password', 'token_save_user', 'token_save_password' ],
       'the configuration gets the issuer and save account values' );
check( (bool) @mysqli_connect( '127.0.0.1', $cfg[ 'lims_token_issuer_user' ], $cfg[ 'lims_token_issuer_password' ], $db, $port ),
       'the configured issuer credentials connect' );
check( (bool) @mysqli_connect( '127.0.0.1', $cfg[ 'token_save_user' ], $cfg[ 'token_save_password' ], $db, $port ),
       'the configured save credentials connect' );
$wrong = true;
try {
    $wrong = (bool) @mysqli_connect( '127.0.0.1', $cfg[ 'token_save_user' ], $cfg[ 'lims_token_issuer_password' ], $db, $port );
} catch ( mysqli_sql_exception $e ) {
    $wrong = false;
}
check( !$wrong, 'the issuer password does not open the save account' );
check( strlen( $sql ) > 0 && strpos( $sql, $cfg[ 'token_save_password' ] ) !== false, 'the SQL and the configuration use the same passwords' );

## The same values are accepted by the dbinst loader's overlay check, when a dbinst checkout is named
$loader = ( getenv( 'DBINST_DIR' ) ?: '' ) . '/lib/dbinst_config_loader.php';
if ( is_readable( $loader ) ) {
    require_once $loader;
    $rej = '';
    try {
        us3_dbinst_config_validate_values( $cfg, [], us3_dbinst_config_overlay_optional_types(), 'overlay' );
    } catch ( Throwable $e ) {
        $rej = $e->getMessage();
    }
    check( $rej === '', 'the loader allows the configuration values', $rej );
} else {
    echo "skip the loader check: DBINST_DIR does not name a dbinst checkout\n";
}

echo $failures ? "\n$failures FAILED\n" : "\nall passed\n";
exit( $failures ? 1 : 0 );
