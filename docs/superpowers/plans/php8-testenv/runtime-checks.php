<?php
// Task 1 and Task 4 regression checks. Run from the kernel root.
error_reporting( -1 );
$fails = 0; $deprecations = array();
set_error_handler( function ( $no, $msg, $file, $line ) use ( &$deprecations ) {
    $deprecations[] = "$msg ($file:$line)"; return true;
} );
require 'autoload.php';
function check( $name, $ok ) { global $fails; echo ( $ok ? "PASS " : "FAIL " ) . "$name\n"; if ( !$ok ) $fails++; }

// 1. DFS: metadata must be reloaded after delete/fileMove/move
class StubBackend { public $fetches = 0;
    function _delete( $p ) {} function _rename( $a, $b ) {}
    function _fetchMetadata( $p ) { $this->fetches++; return false; } }
$stub = new StubBackend;
$rc = new ReflectionClass( 'eZDFSFileHandler' );
$prop = $rc->getProperty( 'dbbackend' ); $prop->setAccessible( true ); $prop->setValue( null, $stub );
foreach ( array( 'delete' => array(), 'fileMove' => array( 'var/a', 'var/b' ), 'move' => array( 'var/b' ) ) as $method => $args )
{
    unset( $GLOBALS['eZClusterInfo'] );
    $h = $rc->newInstanceWithoutConstructor();
    $h->filePath = 'var/test/file.txt';
    $mp = $rc->getProperty( '_metaData' ); $mp->setAccessible( true ); $mp->setValue( $h, array( 'mtime' => 1 ) );
    $before = $stub->fetches; $deprecations = array();
    call_user_func_array( array( $h, $method ), $args );
    $meta = $h->metaData;
    check( "dfs $method reloads metadata", $meta === false && $stub->fetches === $before + 1 );
    check( "dfs $method no deprecation", count( $deprecations ) === 0 );
}

// 2. template for: generated loop code unchanged and no deprecation at compile
$deprecations = array();
$src = file_get_contents( 'lib/eztemplate/classes/eztemplateforfunction.php' );
check( 'for: no ${var} interpolation', strpos( $src, '${' ) === false );

// 3. ezscript: no fputs with null report
$src = file_get_contents( 'kernel/classes/ezscript.php' );
check( 'ezscript: report checked before fputs', preg_match( '/is_string\(\s*\$report\s*\)/', $src ) === 1 );

// 4. eZURI::transformURI with null href: no deprecation, result '/'
$deprecations = array();
$href = null;
$ret = eZURI::transformURI( $href, false, 'relative', false );
check( 'ezuri null href gives /', $href === '/' );
check( 'ezuri null href no deprecation', count( $deprecations ) === 0 );
if ( $deprecations ) echo '  ' . implode( "\n  ", $deprecations ) . "\n";

// 5. eZSiteData declares its persistent fields
$deprecations = array();
$sd = new eZSiteData( array( 'name' => 'k', 'value' => 'v' ) );
check( 'ezsitedata attributes', $sd->attribute( 'name' ) === 'k' && $sd->attribute( 'value' ) === 'v' );
check( 'ezsitedata no deprecation', count( $deprecations ) === 0 );

// 6. eZPersistentObject subclasses with undeclared fields (kernel and extensions)
$deprecations = array();
$bf = new eZBinaryFile( array( 'contentobject_attribute_id' => 1, 'version' => 2, 'download_count' => 3 ) );
check( 'persistent undeclared fields readable', $bf->attribute( 'version' ) === 2 && $bf->attribute( 'download_count' ) === 3 );
check( 'persistent undeclared fields no deprecation', count( $deprecations ) === 0 );

// 7. htmlspecialchars keeps the PHP 7.4 output (D1): apostrophes are not encoded
$op = ( new ReflectionClass( 'eZTemplateStringOperator' ) )->newInstanceWithoutConstructor();
check( 'wash xhtml keeps apostrophe', $op->wash( 'l\'acqua "pura" & <b>', null, 'xhtml' ) === 'l\'acqua &quot;pura&quot; &amp; &lt;b&gt;' );

// 8. compiled templates: the code that |wash generates keeps the PHP 7.4 output too
$in = 'l\'acqua "pura" & <b>'; $want = 'l\'acqua &quot;pura&quot; &amp; &lt;b&gt;';
foreach ( array( 'xhtml', 'email' ) as $type )
{
    $params = array( array( array( eZTemplate::TYPE_VARIABLE, false, array( 'in' ) ) ), array( array( eZTemplate::TYPE_STRING, $type ) ) );
    $tpl = eZTemplate::factory();
    $nodes = $op->washTransformation( 'wash', false, $tpl, false, false, false, false, false, $params );
    $code = $nodes[0][1];
    $out = null;
    eval( str_replace( array( '%output%', '%1%' ), array( '$out', '$in' ), $code ) );
    check( "compiled wash $type keeps apostrophe", strpos( $out, "l'acqua &quot;pura&quot;" ) === 0 );
}

// 9. simpletags: the htmlspecialchars from template.ini keeps the PHP 7.4 output
$st = new eZSimpleTagsOperator();
$v = $in; $named = array( 'listname' => false );
$st->modify( $tpl, 'simpletags', array(), '', '', $v, $named, false );
check( 'simpletags keeps apostrophe', strpos( $v, "l'acqua &quot;pura&quot;" ) !== false );

echo $fails ? "FAILED $fails\n" : "ALL PASS\n";
exit( $fails ? 1 : 0 );
