<?php
/**
 * WordPress integration.
 *
 * @package WpObjectIbmCloud
 */

namespace WpObjectIbmCloud;

use Throwable;

defined( 'ABSPATH' ) || exit;

class Plugin {
	public const PROVIDER = 'ibm-cloud';
	public const META_KEY = '_wp_object_ibm-cloud_manifest';
	public const OPTION_KEY = 'wp_object_ibm-cloud_settings';
	private const MANIFEST_VERSION = 1;
	private static ?self $instance = null;
	private ?Provider $provider = null;

	public static function activate(): void {
		add_option( self::OPTION_KEY, array( 'region' => 'us-standard', 'endpoint' => 'https://s3.us.cloud-object-storage.appdomain.cloud', 'prefix' => '', 'cdn_url' => '', 'delivery_mode' => 'disabled', 'signed_url_ttl' => 3600 ) );
	}

	public static function boot(): void {
		self::$instance ??= new self();
		self::$instance->register();
	}

	private function register(): void {
		add_filter( 'wp_update_attachment_metadata', array( $this, 'sync_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( $this, 'delete_attachment' ) );
		add_filter( 'wp_get_attachment_url', array( $this, 'filter_attachment_url' ), 20, 2 );
		add_filter( 'image_downsize', array( $this, 'filter_image_downsize' ), 20, 3 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_srcset' ), 20, 5 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'filter_attachment_response' ), 20, 3 );
		add_filter( 'get_attached_file', array( $this, 'restore_missing_source' ), 20, 2 );
		add_filter( 'wp_get_original_image_path', array( $this, 'restore_missing_source' ), 20, 2 );
		add_action( 'switch_blog', array( $this, 'switch_blog' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_post_wp_object_ibm-cloud_test', array( $this, 'handle_connection_test' ) );
		add_filter( 'site_status_tests', array( $this, 'register_site_health' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::register( $this );
		}
	}

	public function is_active(): bool {
		return defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) && self::PROVIDER === WP_OBJECT_ACTIVE_PROVIDER;
	}

	public function config(): array {
		$options = get_option( self::OPTION_KEY, array() );
		$config  = array(
			'bucket'         => defined( 'WP_OBJECT_IBM_CLOUD_BUCKET' ) ? WP_OBJECT_IBM_CLOUD_BUCKET : ( $options['bucket'] ?? '' ),
			'access_key'     => defined( 'WP_OBJECT_IBM_CLOUD_ACCESS_KEY_ID' ) ? WP_OBJECT_IBM_CLOUD_ACCESS_KEY_ID : ( getenv( 'WP_OBJECT_IBM_CLOUD_ACCESS_KEY_ID' ) ?: '' ),
			'secret_key'     => defined( 'WP_OBJECT_IBM_CLOUD_SECRET_ACCESS_KEY' ) ? WP_OBJECT_IBM_CLOUD_SECRET_ACCESS_KEY : ( getenv( 'WP_OBJECT_IBM_CLOUD_SECRET_ACCESS_KEY' ) ?: '' ),
			'region'         => defined( 'WP_OBJECT_IBM_CLOUD_REGION' ) ? WP_OBJECT_IBM_CLOUD_REGION : ( $options['region'] ?? 'us-standard' ),
			'endpoint'       => defined( 'WP_OBJECT_IBM_CLOUD_ENDPOINT' ) ? WP_OBJECT_IBM_CLOUD_ENDPOINT : ( $options['endpoint'] ?? 'https://s3.us.cloud-object-storage.appdomain.cloud' ),
			'prefix'         => defined( 'WP_OBJECT_IBM_CLOUD_PREFIX' ) ? WP_OBJECT_IBM_CLOUD_PREFIX : ( $options['prefix'] ?? '' ),
			'cdn_url'        => defined( 'WP_OBJECT_IBM_CLOUD_CDN_URL' ) ? WP_OBJECT_IBM_CLOUD_CDN_URL : ( $options['cdn_url'] ?? '' ),
			'delivery_mode'  => defined( 'WP_OBJECT_IBM_CLOUD_DELIVERY_MODE' ) ? WP_OBJECT_IBM_CLOUD_DELIVERY_MODE : ( $options['delivery_mode'] ?? 'disabled' ),
			'signed_url_ttl' => defined( 'WP_OBJECT_IBM_CLOUD_SIGNED_URL_TTL' ) ? WP_OBJECT_IBM_CLOUD_SIGNED_URL_TTL : ( $options['signed_url_ttl'] ?? 3600 ),
		);
		return apply_filters( 'wp_object_provider_config', $config, self::PROVIDER );
	}

	public function provider(): Provider {
		return $this->provider ??= new Provider( $this->config() );
	}
	public function switch_blog( int $new_blog_id = 0, int $previous_blog_id = 0 ): void { $this->provider = null; }

	public function sync_metadata( $metadata, int $attachment_id ) {
		if ( ! $this->is_active() || ( ! wp_attachment_is_image( $attachment_id ) && ! get_attached_file( $attachment_id ) ) ) {
			return $metadata;
		}
		$this->offload( $attachment_id, is_array( $metadata ) ? $metadata : array() );
		return $metadata;
	}

	public function offload( int $attachment_id, ?array $metadata = null ): bool {
		$metadata ??= wp_get_attachment_metadata( $attachment_id );
		$files      = $this->attachment_files( $attachment_id, is_array( $metadata ) ? $metadata : array() );
		if ( empty( $files ) ) {
			return false;
		}
		$previous    = $this->manifest( $attachment_id );
		$old_objects = is_array( $previous['objects'] ?? null ) ? $previous['objects'] : array();
		$stale       = is_array( $previous['stale_objects'] ?? null ) ? $previous['stale_objects'] : array();
		$manifest    = array( 'version' => self::MANIFEST_VERSION, 'provider' => self::PROVIDER, 'status' => 'pending', 'objects' => array(), 'stale_objects' => $stale, 'updated_at' => gmdate( 'c' ) );
		$current_key = '';
		try {
			$provider = $this->provider();
			foreach ( $files as $relative => $path ) {
				if ( ! is_readable( $path ) ) {
					$existing = $old_objects[ $relative ] ?? null;
					if ( is_array( $existing ) && ! empty( $existing['key'] ) ) { $manifest['objects'][ $relative ] = $existing; }
					continue;
				}
				$key         = $this->object_key( $relative, $attachment_id );
				$current_key = $key;
				$result = $provider->put( $path, $key, (string) ( wp_check_filetype( $path )['type'] ?: 'application/octet-stream' ) );
				$manifest['objects'][ $relative ] = array( 'key' => $key, 'size' => filesize( $path ), 'content_type' => (string) ( wp_check_filetype( $path )['type'] ?: 'application/octet-stream' ), 'etag' => $result['etag'], 'checksum' => $result['checksum'], 'status' => 'uploaded' );
				$old_object = $old_objects[ $relative ] ?? null;
				if ( is_array( $old_object ) && ! empty( $old_object['key'] ) && $old_object['key'] !== $key ) {
					$stale[] = $old_object;
				}
			}
			if ( empty( $manifest['objects'] ) ) { return false; }
			foreach ( array_diff_key( $old_objects, $manifest['objects'] ) as $old_object ) {
				$stale[] = $old_object;
			}
			$active_keys = array_column( $manifest['objects'], 'key' );
			$this->retry_deletion_ledger( $active_keys );
			$remaining   = array();
			foreach ( $stale as $stale_object ) {
				if ( ! is_array( $stale_object ) || empty( $stale_object['key'] ) || in_array( $stale_object['key'], $active_keys, true ) ) {
					continue;
				}
					try {
						$provider->delete( $stale_object['key'] );
						DeletionLedger::forget( self::PROVIDER, $stale_object['key'] );
						do_action( 'wp_object_deleted', $attachment_id, $stale_object['key'], self::PROVIDER );
					} catch ( Throwable $error ) {
						DeletionLedger::record( self::PROVIDER, $stale_object['key'] );
					$remaining[] = $stale_object;
					do_action( 'wp_object_offload_failed', $attachment_id, $stale_object['key'], 'delete_failed', self::PROVIDER, $error );
				}
			}
			$manifest['stale_objects'] = $remaining;
			$manifest['status']        = empty( $remaining ) ? 'complete' : 'cleanup_failed';
			update_post_meta( $attachment_id, self::META_KEY, $manifest );
			foreach ( $manifest['objects'] as $object ) {
				do_action( 'wp_object_offloaded', $attachment_id, $object['key'], $object, self::PROVIDER );
			}
			return 'complete' === $manifest['status'];
		} catch ( Throwable $error ) {
			if ( '' !== $current_key ) {
				$stale[] = array( 'key' => $current_key );
			}
			$manifest['objects']       = array_replace( $old_objects, $manifest['objects'] );
			$manifest['stale_objects'] = $stale;
			$manifest['status']     = 'failed';
			$manifest['error_code'] = 'upload_failed';
			update_post_meta( $attachment_id, self::META_KEY, $manifest );
			do_action( 'wp_object_offload_failed', $attachment_id, $current_key, 'upload_failed', self::PROVIDER, $error );
			return false;
		}
	}

	public function verify( int $attachment_id ): bool {
		$manifest = $this->manifest( $attachment_id );
		if ( ! $this->is_complete_manifest( $manifest ) ) {
			return false;
		}
		try {
			$provider = $this->provider();
			foreach ( $manifest['objects'] as $object ) {
				if ( ! $provider->matches( $object['key'], (int) $object['size'], (string) $object['checksum'] ) ) {
					return false;
				}
			}
			return true;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	public function cleanup_local( int $attachment_id, bool $execute = false ): array {
		if ( ! $this->verify( $attachment_id ) ) {
			return array();
		}
		$files = array_values( $this->attachment_files( $attachment_id, (array) wp_get_attachment_metadata( $attachment_id ) ) );
		if ( $execute ) {
			foreach ( $files as $path ) {
				if ( is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
			update_post_meta( $attachment_id, '_wp_object_local_cleanup', self::PROVIDER );
		}
		return $files;
	}

	public function restore( int $attachment_id ): bool {
		$manifest = $this->manifest( $attachment_id );
		if ( ! $this->is_complete_manifest( $manifest ) ) {
			return false;
		}
		try {
			$uploads  = wp_get_upload_dir();
			foreach ( $manifest['objects'] ?? array() as $relative => $object ) {
				$path = $this->safe_local_path( $uploads['basedir'], $relative );
				if ( ! is_file( $path ) && ! $this->restore_object( $path, $object, $attachment_id ) ) {
					return false;
				}
			}
			delete_post_meta( $attachment_id, '_wp_object_local_cleanup' );
			return ! empty( $manifest['objects'] );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	public function delete_attachment( int $attachment_id ): void {
		$this->retry_deletions();
		$manifest = $this->manifest( $attachment_id );
		$candidates = array_merge( $manifest['objects'] ?? array(), $manifest['stale_objects'] ?? array() );
		if ( self::PROVIDER !== ( $manifest['provider'] ?? '' ) || empty( $candidates ) ) { return; }
		foreach ( $candidates as $object ) {
			if ( empty( $object['key'] ) ) { continue; }
			try { $this->provider()->delete( $object['key'] ); DeletionLedger::forget( self::PROVIDER, $object['key'] ); do_action( 'wp_object_deleted', $attachment_id, $object['key'], self::PROVIDER ); }
			catch ( Throwable $error ) { DeletionLedger::record( self::PROVIDER, $object['key'] ); do_action( 'wp_object_offload_failed', $attachment_id, $object['key'], 'delete_failed', self::PROVIDER, $error ); }
		}
		delete_post_meta( $attachment_id, self::META_KEY );
	}
	public function retry_deletions(): array {
		$active = array();
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => -1 ) ) as $attachment_id ) {
			foreach ( (array) ( $this->manifest( (int) $attachment_id )['objects'] ?? array() ) as $object ) { if ( is_array( $object ) && ! empty( $object['key'] ) ) { $active[] = (string) $object['key']; } }
		}
		return $this->retry_deletion_ledger( array_values( array_unique( $active ) ) );
	}
	private function retry_deletion_ledger( array $active_keys ): array {
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => -1 ) ) as $attachment_id ) { foreach ( (array) ( $this->manifest( (int) $attachment_id )['objects'] ?? array() ) as $object ) { if ( is_array( $object ) && ! empty( $object['key'] ) ) { $active_keys[] = (string) $object['key']; } } }
		return DeletionLedger::retry( self::PROVIDER, function ( string $key ): void { $this->provider()->delete( $key ); }, array_values( array_unique( $active_keys ) ) );
	}
	public function restore_missing_source( mixed $file, int $attachment_id ): mixed {
		if ( ! is_string( $file ) || '' === $file || is_file( $file ) || ! $this->should_restore_source( $file, $attachment_id ) ) { return $file; }
		$base = trailingslashit( wp_normalize_path( (string) wp_get_upload_dir()['basedir'] ) ); $path = wp_normalize_path( $file );
		$relative = str_starts_with( $path, $base ) ? ltrim( substr( $path, strlen( $base ) ), '/' ) : '';
		if ( '' === $relative ) { return $file; }
		$manifest = $this->manifest( $attachment_id ); $object = $this->is_complete_manifest( $manifest ) ? ( $manifest['objects'][ $relative ] ?? null ) : null;
		if ( ! is_array( $object ) || empty( $object['key'] ) ) { return $file; }
		$this->restore_object( $file, $object, $attachment_id ); return $file;
	}

	public function filter_attachment_url( string $url, int $attachment_id ): string {
		$relative = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		return $this->remote_url( $attachment_id, $relative, $url );
	}

	public function filter_image_downsize( $downsize, int $attachment_id, $size ) {
		if ( false !== $downsize || ! $this->is_active() ) {
			return $downsize;
		}
		$attached = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( '' === $attached || ! is_array( $metadata ) ) {
			return $downsize;
		}
		$is_full = 'full' === $size;
		$image   = $is_full ? $metadata : image_get_intermediate_size( $attachment_id, $size );
		if ( ! is_array( $image ) || ( ! $is_full && empty( $image['file'] ) ) ) {
			return $downsize;
		}
		$relative  = $is_full ? $attached : ltrim( dirname( $attached ) . '/' . wp_basename( $image['file'] ), './' );
		$uploads   = wp_get_upload_dir();
		$local_url = trailingslashit( $uploads['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
		$remote    = $this->remote_url( $attachment_id, $relative, $local_url );
		return array( $remote, (int) ( $image['width'] ?? 0 ), (int) ( $image['height'] ?? 0 ), ! $is_full );
	}

	public function filter_srcset( array $sources, array $size_array, string $image_src, array $image_meta, int $attachment_id ): array {
		foreach ( $sources as &$source ) {
			$path          = wp_parse_url( $source['url'], PHP_URL_PATH );
			$relative      = $this->relative_from_url_path( (string) $path );
			$source['url'] = $this->remote_url( $attachment_id, $relative, $source['url'] );
		}
		return $sources;
	}

	public function filter_attachment_response( array $response, object $attachment, array $meta ): array {
		$response['url'] = $this->filter_attachment_url( $response['url'], (int) $attachment->ID );
		foreach ( $response['sizes'] ?? array() as &$size ) {
			$relative    = $this->relative_from_url_path( (string) wp_parse_url( $size['url'], PHP_URL_PATH ) );
			$size['url'] = $this->remote_url( (int) $attachment->ID, $relative, $size['url'] );
		}
		return $response;
	}

	private function remote_url( int $attachment_id, string $relative, string $local_url ): string {
		if ( ! $this->is_active() ) {
			return $local_url;
		}
		$manifest = $this->manifest( $attachment_id );
		$object   = $manifest['objects'][ ltrim( $relative, '/' ) ] ?? null;
		if ( ! $this->is_complete_manifest( $manifest ) || empty( $object['key'] ) || 'uploaded' !== ( $object['status'] ?? '' ) ) {
			return $local_url;
		}
		try {
			$url = $this->provider()->delivery_url( $object['key'] );
			return apply_filters( 'wp_object_delivery_url', $url, $object['key'], $attachment_id, self::PROVIDER );
		} catch ( Throwable $error ) {
			return $local_url;
		}
	}

	private function attachment_files( int $attachment_id, array $metadata ): array {
		$main = get_attached_file( $attachment_id );
		if ( ! is_string( $main ) || '' === $main ) {
			return array();
		}
		$uploads = wp_get_upload_dir();
		$files   = array();
		$candidates = array( $main );
		$directory  = dirname( $main );
		foreach ( $metadata['sizes'] ?? array() as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$candidates[] = $directory . '/' . wp_basename( $size['file'] );
			}
		}
		foreach ( array( 'original_image' ) as $field ) {
			if ( ! empty( $metadata[ $field ] ) ) {
				$candidates[] = $directory . '/' . wp_basename( $metadata[ $field ] );
			}
		}
		$backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
		foreach ( is_array( $backup_sizes ) ? $backup_sizes : array() as $backup ) {
			if ( ! empty( $backup['file'] ) ) {
				$candidates[] = $directory . '/' . wp_basename( $backup['file'] );
			}
		}
		foreach ( $candidates as $path ) {
			$relative           = ltrim( str_replace( wp_normalize_path( $uploads['basedir'] ), '', wp_normalize_path( $path ) ), '/' );
			$files[ $relative ] = $path;
		}
		return $files;
	}

	private function object_key( string $relative, int $attachment_id ): string {
		$config = $this->config();
		$site   = is_multisite() ? 'sites/' . get_current_blog_id() : 'site';
		$key    = trim( (string) $config['prefix'], '/' ) . '/' . $site . '/attachments/' . $attachment_id . '/' . ltrim( $relative, '/' );
		$key    = ltrim( $key, '/' );
		return apply_filters( 'wp_object_object_key', $key, $relative, $attachment_id, self::PROVIDER );
	}

	private function manifest( int $attachment_id ): array {
		$value = get_post_meta( $attachment_id, self::META_KEY, true );
		return is_array( $value ) ? $value : array();
	}

	private function is_complete_manifest( array $manifest ): bool {
		if ( self::MANIFEST_VERSION !== ( $manifest['version'] ?? 0 ) || self::PROVIDER !== ( $manifest['provider'] ?? '' ) || 'complete' !== ( $manifest['status'] ?? '' ) || empty( $manifest['objects'] ) ) {
			return false;
		}
		foreach ( $manifest['objects'] as $object ) {
			if ( 'uploaded' !== ( $object['status'] ?? '' ) || empty( $object['key'] ) || empty( $object['checksum'] ) || ! isset( $object['size'] ) ) {
				return false;
			}
		}
		return true;
	}

	private function relative_from_url_path( string $path ): string {
		$uploads = wp_get_upload_dir();
		$base    = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
		return ltrim( str_starts_with( $path, $base ) ? substr( $path, strlen( $base ) ) : $path, '/' );
	}

	private function safe_local_path( string $base, string $relative ): string {
		$relative = ltrim( wp_normalize_path( $relative ), '/' );
		if ( str_contains( $relative, '../' ) ) {
			throw new \RuntimeException( 'Unsafe object path.' );
		}
		return trailingslashit( $base ) . $relative;
	}

	private function should_restore_source( string $file, int $attachment_id ): bool {
		if ( (bool) apply_filters( 'wp_object_restore_missing_local_source', false, $attachment_id, $file, self::PROVIDER ) ) {
			return true;
		}
		if ( self::PROVIDER !== get_post_meta( $attachment_id, '_wp_object_local_cleanup', true ) ) {
			return false;
		}
		if ( ! wp_doing_ajax() || ! current_user_can( 'upload_files' ) ) {
			return false;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
		return in_array( $action, array( 'image-editor', 'regeneratethumbnail' ), true );
	}

	/** @param array<string,mixed> $object */
	private function restore_object( string $destination, array $object, int $attachment_id ): bool {
		$directory = dirname( $destination );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			return false;
		}
		$temporary = tempnam( $directory, '.wp-object-restore-' );
		if ( false === $temporary ) {
			return false;
		}
		try {
			$this->provider()->download( (string) $object['key'], $temporary );
			$size     = filesize( $temporary );
			$checksum = hash_file( 'sha256', $temporary );
			if ( (int) ( $object['size'] ?? -1 ) !== $size || ! is_string( $checksum ) || ! hash_equals( (string) ( $object['checksum'] ?? '' ), $checksum ) ) {
				throw new \RuntimeException( 'Restored object failed integrity verification.' );
			}
			if ( ! rename( $temporary, $destination ) ) {
				throw new \RuntimeException( 'Unable to publish restored media file.' );
			}
			return true;
		} catch ( Throwable $error ) {
			do_action( 'wp_object_offload_failed', $attachment_id, (string) $object['key'], 'restore_failed', self::PROVIDER, $error );
			return false;
		} finally {
			if ( is_file( $temporary ) ) {
				wp_delete_file( $temporary );
			}
		}
	}

	public function register_settings(): void {
		register_setting( 'wp_object_ibm-cloud', self::OPTION_KEY, array( 'sanitize_callback' => array( $this, 'sanitize_settings' ), 'default' => array() ) );
	}

	public function sanitize_settings( array $input ): array {
		return array(
			'bucket'         => sanitize_text_field( $input['bucket'] ?? '' ),
			'region'         => sanitize_key( $input['region'] ?? 'us-standard' ),
			'endpoint'       => preg_match( '#^https://s3(?:\\.[a-z0-9-]+)*\\.cloud-object-storage\\.appdomain\\.cloud$#', $input['endpoint'] ?? '' ) ? esc_url_raw( $input['endpoint'], array( 'https' ) ) : 'https://s3.us.cloud-object-storage.appdomain.cloud',
			'prefix'         => trim( sanitize_text_field( $input['prefix'] ?? '' ), '/' ),
			'cdn_url'        => esc_url_raw( $input['cdn_url'] ?? '', array( 'https' ) ),
			'delivery_mode'  => in_array( $input['delivery_mode'] ?? '', array( 'disabled', 'public', 'private' ), true ) ? $input['delivery_mode'] : 'disabled',
			'signed_url_ttl' => min( DAY_IN_SECONDS, max( 60, absint( $input['signed_url_ttl'] ?? 3600 ) ) ),
		);
	}

	public function register_admin_page(): void {
		add_options_page( 'WP Object - IBM Cloud Object Storage', 'WP Object - IBM Cloud Object Storage', 'manage_options', 'wp-object-ibm-cloud', array( $this, 'render_admin_page' ) );
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = $this->config();
		?>
		<div class="wrap"><h1><?php echo esc_html__( 'WP Object - IBM Cloud Object Storage', 'wp-object-ibm-cloud' ); ?></h1>
		<p><?php echo esc_html__( 'Credentials must be supplied through constants, environment variables, the cloud credential chain, or wp_object_provider_config. They are never stored here.', 'wp-object-ibm-cloud' ); ?></p>
		<form method="post" action="options.php"><?php settings_fields( 'wp_object_ibm-cloud' ); ?>
		<table class="form-table"><tr><th><label for="wp-object-bucket">Bucket</label></th><td><input id="wp-object-bucket" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[bucket]" value="<?php echo esc_attr( $settings['bucket'] ); ?>"></td></tr>
		<tr><th><label for="wp-object-region">IBM location constraint</label></th><td><input id="wp-object-region" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[region]" value="<?php echo esc_attr( $settings['region'] ); ?>"></td></tr>
		<tr><th><label for="wp-object-endpoint">IBM S3 endpoint</label></th><td><input id="wp-object-endpoint" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[endpoint]" value="<?php echo esc_attr( $settings['endpoint'] ); ?>"></td></tr>
		<tr><th><label for="wp-object-prefix">Prefix</label></th><td><input id="wp-object-prefix" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[prefix]" value="<?php echo esc_attr( $settings['prefix'] ); ?>"></td></tr>
		<tr><th><label for="wp-object-cdn">HTTPS CDN/public base URL</label></th><td><input id="wp-object-cdn" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cdn_url]" value="<?php echo esc_attr( $settings['cdn_url'] ); ?>"></td></tr>
		<tr><th>Delivery</th><td><select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[delivery_mode]"><?php foreach ( array( 'disabled', 'public', 'private' ) as $mode ) : ?><option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $settings['delivery_mode'], $mode ); ?>><?php echo esc_html( ucfirst( $mode ) ); ?></option><?php endforeach; ?></select></td></tr>
		<tr><th><label for="wp-object-ttl">Signed URL TTL</label></th><td><input id="wp-object-ttl" type="number" min="60" max="86400" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[signed_url_ttl]" value="<?php echo esc_attr( $settings['signed_url_ttl'] ); ?>"></td></tr></table><?php submit_button(); ?></form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="wp_object_ibm-cloud_test"><?php wp_nonce_field( 'wp_object_ibm-cloud_test' ); ?><?php submit_button( 'Test connection', 'secondary' ); ?></form></div>
		<?php
	}

	public function handle_connection_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wp-object-ibm-cloud' ), 403 );
		}
		check_admin_referer( 'wp_object_ibm-cloud_test' );
		$ok = false;
		try {
			$this->provider()->test();
			$ok = true;
		} catch ( Throwable $error ) {
			$ok = false;
		}
		wp_safe_redirect( add_query_arg( 'wp_object_test', $ok ? 'success' : 'failed', admin_url( 'options-general.php?page=wp-object-ibm-cloud' ) ) );
		exit;
	}

	public function register_site_health( array $tests ): array {
		$tests['direct']['wp_object_ibm-cloud'] = array( 'label' => 'IBM Cloud Object Storage offload configuration', 'test' => array( $this, 'site_health' ) );
		return $tests;
	}

	public function site_health(): array {
		$config = $this->config();
		$good   = $this->is_active() && ! empty( $config['bucket'] ) && ! empty( $config['access_key'] ) && ! empty( $config['secret_key'] );
		return array(
			'label'       => $good ? 'IBM Cloud Object Storage offload is configured' : 'IBM Cloud Object Storage offload is inactive or incomplete',
			'status'      => $good ? 'good' : 'recommended',
			'badge'       => array( 'label' => 'WP Object', 'color' => 'blue' ),
			'description' => '<p>' . esc_html( $good ? 'The provider is selected and required configuration is present.' : 'Set WP_OBJECT_ACTIVE_PROVIDER to ibm-cloud and provide bucket credentials.' ) . '</p>',
			'test'        => 'wp_object_ibm-cloud',
		);
	}
}
