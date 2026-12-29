<?php
// Checks that ezpSessionHandlerDB can start a brand new session.
// Needs a configured database: run it inside the test container, from the
// eZ root: php session-db-check.php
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

$fails = 0;
foreach ( $results as $name => $ok )
{
    echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
    $fails += $ok ? 0 : 1;
}
$script->shutdown( $fails ? 1 : 0 );
