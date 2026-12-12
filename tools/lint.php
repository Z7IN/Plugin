<?php
$root = '/wordpress/wp-content/plugins/vendor-credential-desk';
$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$failed = 0;
$count = 0;
foreach ( $iterator as $file ) {
	if ( $file->getExtension() !== 'php' ) {
		continue;
	}
	$count++;
	$path = $file->getPathname();
	$contents = file_get_contents( $path );
	try {
		token_get_all( $contents, TOKEN_PARSE );
	} catch ( ParseError $error ) {
		$failed++;
		echo $path . ': ' . $error->getMessage() . ' on line ' . $error->getLine() . "\n";
	}
}
echo "Linted {$count} PHP files; failures={$failed}\n";
exit( $failed ? 1 : 0 );
