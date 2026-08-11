<?php

require dirname( __DIR__ ) . '/vendor/autoload.php';

$bucket = getenv( 'WP_OBJECT_AWS_BUCKET' );
$region = getenv( 'WP_OBJECT_AWS_REGION' ) ?: 'us-east-1';
$run_id = preg_replace( '/[^A-Za-z0-9_-]/', '', getenv( 'GITHUB_RUN_ID' ) ?: 'local' );
if ( ! $bucket ) { throw new RuntimeException( 'WP_OBJECT_AWS_BUCKET is required.' ); }
$key = 'ci-' . $run_id . '/probe.txt';
$client = new Aws\S3\S3Client( array( 'version' => 'latest', 'region' => $region ) );
try {
	$client->putObject( array( 'Bucket' => $bucket, 'Key' => $key, 'Body' => 'wp-object-aws smoke test', 'ContentType' => 'text/plain' ) );
	if ( ! $client->doesObjectExistV2( $bucket, $key, false ) ) { throw new RuntimeException( 'Uploaded probe was not found.' ); }
} finally {
	$client->deleteObject( array( 'Bucket' => $bucket, 'Key' => $key ) );
}
