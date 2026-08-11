<?php

require dirname( __DIR__ ) . '/vendor/autoload.php';

$connection = getenv( 'AZURE_STORAGE_CONNECTION_STRING' );
$container = getenv( 'WP_OBJECT_AZURE_CONTAINER' );
$run_id = preg_replace( '/[^A-Za-z0-9_-]/', '', getenv( 'GITHUB_RUN_ID' ) ?: 'local' );
if ( ! $connection || ! $container ) { throw new RuntimeException( 'Azure connection string and container are required.' ); }
$blob = AzureOss\Storage\Blob\BlobServiceClient::fromConnectionString( $connection )
	->getContainerClient( $container )
	->getBlobClient( 'ci-' . $run_id . '/probe.txt' );
try {
	$blob->upload( 'wp-object-azure smoke test', new AzureOss\Storage\Blob\Models\UploadBlobOptions( httpHeaders: new AzureOss\Storage\Blob\Models\BlobHttpHeaders( contentType: 'text/plain' ) ) );
	if ( ! $blob->exists() ) { throw new RuntimeException( 'Uploaded probe was not found.' ); }
} finally {
	$blob->deleteIfExists();
}
