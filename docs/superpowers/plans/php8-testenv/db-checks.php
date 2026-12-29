<?php
// Runtime checks that need the CMS database. Run them inside the test
// container, from the eZ root: php db-checks.php
// Nothing is printed before session_start(): output would stop the session.
require 'autoload.php';
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup();
$script->initialize();

$handler = new ezpSessionHandlerDB();
$handler->userHasCookie = false; // first visit: no session cookie yet
$results = array();
$results['read() of a missing session returns a string'] = is_string( $handler->read( 'php8check' . bin2hex( random_bytes( 8 ) ) ) );

$handler->setSaveHandler();
session_id( 'php8check' . bin2hex( random_bytes( 8 ) ) );
$results['session_start() with ezpSessionHandlerDB'] = @session_start() === true;
$_SESSION['php8check'] = 1;
session_write_close();

// eZContentClass::dataMap() must not append to a false DataMap (deprecated in 8.1)
$deprecations = array();
set_error_handler( function ( $no, $msg, $file, $line ) use ( &$deprecations ) {
    if ( $no === E_DEPRECATED ) $deprecations[] = "$msg ($file:$line)";
    return false;
} );
$class = eZContentClass::fetchByIdentifier( 'article' );
$class->DataMap = false; // as set by the constructor
$map = $class->dataMap();
restore_error_handler();
$results['eZContentClass::dataMap() returns the attributes'] = is_array( $map ) && count( $map ) > 0;
$results['eZContentClass::dataMap() no deprecation'] = count( $deprecations ) === 0;

$fails = 0;
foreach ( $results as $name => $ok )
{
    echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
    $fails += $ok ? 0 : 1;
}
$script->shutdown( $fails ? 1 : 0 );
