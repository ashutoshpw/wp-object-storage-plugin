<?php

namespace WpObjectAzure;

use Throwable;

final class Plugin {
	public const MANIFEST_KEY      = '_wp_object_azure_manifest';
	public const CLEANED_KEY       = '_wp_object_azure_local_cleaned';
	private static ?self $instance = null;
	private ?Storage $storage      = null;
	private bool $restoring        = false;

	public static function boot(): void {
		self::$instance ??= new self();
		self::$instance->hooks();
	}

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::boot();
		}
		return self::$instance;
	}

	private function hooks(): void {
		add_filter( 'wp_update_attachment_metadata', array( $this, 'offload_metadata' ), 20, 2 );
		add_action( 'delete_attachment', array( $this, 'delete_attachment' ) );
		add_filter( 'wp_get_attachment_url', array( $this, 'attachment_url' ), 20, 2 );
		add_filter( 'image_downsize', array( $this, 'image_downsize' ), 20, 3 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'image_srcset' ), 20, 5 );
		add_filter( 'get_attached_file', array( $this, 'restore_missing_source' ), 20, 2 );
		add_filter( 'wp_get_original_image_path', array( $this, 'restore_missing_source' ), 20, 2 );
		add_action( 'switch_blog', array( $this, 'switch_blog' ), 10, 3 );
		add_action( 'admin_init', array( Admin::class, 'register' ) );
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_filter( 'site_status_tests', array( Admin::class, 'site_health' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wp-object azure', new Cli( $this ) );
		}
	}

	private function storage(): Storage {
		return $this->storage ??= new Storage( Config::all() );
	}

	public function switch_blog( int $new_blog_id, int $previous_blog_id, string $context ): void {
		$this->storage = null;
	}

	/** @param mixed $metadata
	 *  @return mixed
	 */
	public function offload_metadata( mixed $metadata, int $attachment_id ): mixed {
		if ( ! is_array( $metadata ) || ! Config::ready() ) {
			return $metadata;
		}
		$this->offload( $attachment_id, $metadata );
		return $metadata;
	}

	/** @param array<string, mixed>|null $metadata */
	public function offload( int $attachment_id, ?array $metadata = null ): bool {
		$metadata = $metadata ?? wp_get_attachment_metadata( $attachment_id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$desired  = $this->attachment_paths( $attachment_id, $metadata );
		$files    = array_filter( $desired, 'is_file' );
		if ( empty( $files ) ) {
			return false;
		}

		$old         = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		$old         = is_array( $old ) ? $old : array();
		$old_objects = is_array( $old['objects'] ?? null ) ? $old['objects'] : array();
		$stale       = is_array( $old['stale_objects'] ?? null ) ? $old['stale_objects'] : array();
		$preserved   = ObjectState::preserve_missing_desired( $old_objects, array_keys( $desired ), array_keys( $files ) );
		$manifest    = array(
			'version'       => 1,
			'provider'      => 'azure',
			'status'        => 'uploading',
			'objects'       => $preserved,
			'stale_objects' => $stale,
			'updated_at'    => gmdate( 'c' ),
		);
		foreach ( $files as $relative => $path ) {
			$key = $this->object_key( $relative, $attachment_id );
			try {
				$mime                             = wp_check_filetype( $path )['type'] ?: 'application/octet-stream';
				$result                           = $this->storage()->put( $path, $key, $mime );
				$object                           = array_merge(
					$result,
					array(
						'key'          => $key,
						'size'         => (int) filesize( $path ),
						'content_type' => $mime,
						'status'       => 'uploaded',
					)
				);
				$manifest['objects'][ $relative ] = $object;
				do_action( 'wp_object_offloaded', $attachment_id, $key, $object, 'azure' );
			} catch ( Throwable $error ) {
				$preserved                 = ObjectState::preserve_failure( $old_objects, $manifest['objects'], $stale, $key );
				$manifest['objects']       = $preserved['objects'];
				$manifest['stale_objects'] = $preserved['stale_objects'];
				$manifest['status']        = 'failed';
				$manifest['last_error']    = 'remote_write_failed';
				update_post_meta( $attachment_id, self::MANIFEST_KEY, $manifest );
				do_action( 'wp_object_offload_failed', $attachment_id, $key, 'remote_write_failed', 'azure', $error );
				return false;
			}
		}
		$stale       = ObjectState::stale_after_success( $old_objects, $manifest['objects'], $stale );
		$active_keys = array_values( array_filter( array_column( $manifest['objects'], 'key' ) ) );
		$this->retry_deletion_ledger( $active_keys );
		$remaining                 = ObjectState::cleanup(
			$stale,
			$active_keys,
			function ( string $key ): void {
				$this->storage()->delete( $key );
			},
			static function ( string $key ) use ( $attachment_id ): void {
				( new DeletionLedger() )->remove( $key );
				do_action( 'wp_object_deleted', $attachment_id, $key, 'azure' );
			},
			static function ( string $key, Throwable $error ) use ( $attachment_id ): void {
				( new DeletionLedger() )->record( $key );
				do_action( 'wp_object_offload_failed', $attachment_id, $key, 'remote_delete_failed', 'azure', $error );
			}
		);
		$manifest['stale_objects'] = $remaining;
		$manifest['status']        = $remaining ? 'cleanup_failed' : 'complete';
		$manifest['last_error']    = $remaining ? 'remote_delete_failed' : null;
		update_post_meta( $attachment_id, self::MANIFEST_KEY, $manifest );
		return 'complete' === $manifest['status'];
	}

	public function delete_attachment( int $attachment_id ): void {
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		if ( ! ObjectState::owned_manifest( $manifest, 'azure' ) ) {
			return;
		}
		$this->retry_deletion_ledger( array() );
		$candidates = array_merge( (array) ( $manifest['objects'] ?? array() ), (array) ( $manifest['stale_objects'] ?? array() ) );
		$remaining  = ObjectState::cleanup(
			array_values( array_filter( $candidates, 'is_array' ) ),
			array(),
			function ( string $key ): void {
				$this->storage()->delete( $key );
			},
			static function ( string $key ) use ( $attachment_id ): void {
				( new DeletionLedger() )->remove( $key );
				do_action( 'wp_object_deleted', $attachment_id, $key, 'azure' );
			},
			static function ( string $key, Throwable $error ) use ( $attachment_id ): void {
				( new DeletionLedger() )->record( $key );
				do_action( 'wp_object_offload_failed', $attachment_id, $key, 'remote_delete_failed', 'azure', $error );
			}
		);
		if ( $remaining ) {
			update_post_meta(
				$attachment_id,
				self::MANIFEST_KEY,
				array(
					'version'       => 1,
					'provider'      => 'azure',
					'status'        => 'cleanup_failed',
					'objects'       => array(),
					'stale_objects' => $remaining,
					'last_error'    => 'remote_delete_failed',
					'updated_at'    => gmdate( 'c' ),
				)
			);
		} else {
			delete_post_meta( $attachment_id, self::MANIFEST_KEY );
		}
	}

	/** Retry the durable site-local delete queue without touching active keys. */
	public function retry_deletions(): int {
		return $this->retry_deletion_ledger( array() );
	}

	/** @param list<string> $active_keys */
	private function retry_deletion_ledger( array $active_keys ): int {
		$manifests = array();
		$ids       = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::MANIFEST_KEY,
			)
		);
		foreach ( $ids as $id ) {
			$manifest = get_post_meta( (int) $id, self::MANIFEST_KEY, true );
			if ( is_array( $manifest ) ) {
				$manifests[] = $manifest;
			}
		}
		return ( new DeletionLedger() )->retry(
			DeletionLedger::active_keys( $manifests, 'azure', $active_keys ),
			function ( string $key ): void {
				$this->storage()->delete( $key );
			}
		);
	}

	public function attachment_url( string $url, int $attachment_id ): string {
		$relative = $this->relative_path( get_attached_file( $attachment_id ) ?: '' );
		return $this->remote_url( $attachment_id, $relative, $url );
	}

	/** @param false|array{0:string,1:int,2:int,3:bool} $downsize
	 *  @param string|array{0:int,1:int} $size
	 *  @return false|array{0:string,1:int,2:int,3:bool}
	 */
	public function image_downsize( false|array $downsize, int $attachment_id, string|array $size ): false|array {
		if ( false !== $downsize || ! Config::ready() ) {
			return $downsize;
		}
		$original = get_attached_file( $attachment_id ) ?: '';
		$relative = $this->relative_path( $original );
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$variant  = is_array( $metadata ) ? Manifest::image_variant( $relative, $metadata, $size ) : null;
		if ( null === $variant ) {
			return $downsize;
		}
		$url = $this->remote_object_url( $attachment_id, $variant['relative'] )
			?? Manifest::local_url( (string) wp_get_upload_dir()['baseurl'], $variant['relative'] );
		return array( $url, $variant['width'], $variant['height'], $variant['intermediate'] );
	}

	/** @param array<int, array<string, mixed>> $sources
	 *  @param array<int, int> $size_array Requested image dimensions.
	 *  @param array<string, mixed> $image_meta Attachment image metadata.
	 *  @return array<int, array<string, mixed>>
	 */
	public function image_srcset( array $sources, array $size_array, string $image_src, array $image_meta, int $attachment_id ): array {
		if ( ! Config::ready() ) {
			return $sources;
		}
		$base       = dirname( $this->relative_path( get_attached_file( $attachment_id ) ?: '' ) );
		$local_base = (string) wp_get_upload_dir()['baseurl'];
		foreach ( $sources as &$source ) {
			$relative      = ( '.' === $base ? '' : $base . '/' ) . wp_basename( (string) wp_parse_url( (string) $source['url'], PHP_URL_PATH ) );
			$source['url'] = $this->remote_object_url( $attachment_id, $relative ) ?? Manifest::local_url( $local_base, $relative );
		}
		return $sources;
	}

	/** @param mixed $path
	 *  @return mixed
	 */
	public function restore_missing_source( mixed $path, int $attachment_id ): mixed {
		if ( ! is_string( $path ) || $this->restoring || is_file( $path ) || ! Config::ready() || ! get_post_meta( $attachment_id, self::CLEANED_KEY, true ) ) {
			return $path;
		}
		$relative = $this->relative_path( $path );
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		$object   = LocalRestore::object( $manifest, 'azure', $relative, true );
		if ( null === $object ) {
			return $path;
		}
		$this->restoring = true;
		try {
			wp_mkdir_p( dirname( $path ) );
			LocalRestore::download_atomic(
				$path,
				$object,
				function ( string $temporary ) use ( $object ): void {
					$this->storage()->download( $object['key'], $temporary );
				}
			);
		} catch ( Throwable $error ) {
			/* WordPress retains its normal missing-file behavior. */
		} finally {
			$this->restoring = false;
		}
		return $path;
	}

	public function verify( int $attachment_id ): bool {
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		return Lifecycle::verify( $manifest, 'azure', fn ( string $key ): ?array => $this->storage()->stat( $key ) );
	}

	public function cleanup_local( int $attachment_id, bool $execute ): int {
		$plan = $this->prepare_cleanup( $attachment_id );
		return null === $plan ? 0 : $this->execute_cleanup_plan( $plan, $execute, $attachment_id );
	}

	/** @return list<string>|null */
	public function prepare_cleanup( int $attachment_id ): ?array {
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		return Lifecycle::plan( $manifest, 'azure', fn ( string $key ): ?array => $this->storage()->stat( $key ) );
	}

	/** @param list<string> $plan */
	public function execute_cleanup_plan( array $plan, bool $execute, ?int $attachment_id = null ): int {
		$base  = trailingslashit( wp_get_upload_dir()['basedir'] );
		$count = Lifecycle::delete_local(
			$plan,
			static fn ( string $relative ): bool => is_file( $base . $relative ),
			static function ( string $relative ) use ( $base ): void {
				wp_delete_file( $base . $relative ); },
			$execute
		);
		if ( $execute && 0 < $count && null !== $attachment_id ) {
			update_post_meta( $attachment_id, self::CLEANED_KEY, gmdate( 'c' ) );
		}
		return $count;
	}

	public function restore( int $attachment_id ): ?int {
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		$objects  = LocalRestore::complete_objects( $manifest, 'azure' );
		if ( null === $objects ) {
			return null; }
		$count = 0;
		foreach ( $objects as $relative => $object ) {
			$path = trailingslashit( wp_get_upload_dir()['basedir'] ) . $relative;
			if ( is_file( $path ) ) {
				continue; }
			wp_mkdir_p( dirname( $path ) );
			$restored = LocalRestore::download_atomic(
				$path,
				$object,
				function ( string $temporary ) use ( $object ): void {
					$this->storage()->download( $object['key'], $temporary );
				}
			);
			if ( ! $restored ) {
				return null;
			}
			++$count;
		}
		delete_post_meta( $attachment_id, self::CLEANED_KEY );
		return $count;
	}

	private function remote_url( int $attachment_id, string $relative, string $fallback ): string {
		return $this->remote_object_url( $attachment_id, $relative ) ?? $fallback;
	}

	private function remote_object_url( int $attachment_id, string $relative ): ?string {
		if ( ! Config::ready() || '' === $relative ) {
			return null; }
		$manifest = get_post_meta( $attachment_id, self::MANIFEST_KEY, true );
		$object   = Manifest::object( $manifest, $relative, 'azure' );
		if ( null === $object ) {
			return null; }
		try {
			return (string) apply_filters( 'wp_object_delivery_url', $this->storage()->url( $object['key'] ), $object['key'], $attachment_id, 'azure' );
		} catch ( Throwable $error ) {
			return null; }
	}

	private function object_key( string $relative, int $attachment_id ): string {
		$config = Config::all();
		$site   = is_multisite() ? 'sites/' . get_current_blog_id() . '/' : '';
		$key    = ObjectState::default_key( (string) $config['prefix'], $relative, $attachment_id, $site );
		return (string) apply_filters( 'wp_object_object_key', $key, $relative, $attachment_id, 'azure' );
	}

	/** @param array<string, mixed> $metadata
	 *  @return array<string, string>
	 */
	private function attachment_paths( int $attachment_id, array $metadata ): array {
		$original = get_attached_file( $attachment_id );
		if ( ! is_string( $original ) || '' === $original ) {
			return array(); }
		$files = array( $this->relative_path( $original ) => $original );
		$dir   = dirname( $original );
		foreach ( $metadata['sizes'] ?? array() as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) ) {
				$path                                   = $dir . '/' . $size['file'];
				$files[ $this->relative_path( $path ) ] = $path;
			}
		}
		if ( ! empty( $metadata['original_image'] ) ) {
			$path                                   = $dir . '/' . $metadata['original_image'];
			$files[ $this->relative_path( $path ) ] = $path;
		}
		$backups = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
		foreach ( is_array( $backups ) ? $backups : array() as $backup ) {
			if ( is_array( $backup ) && ! empty( $backup['file'] ) ) {
				$path                                   = $dir . '/' . $backup['file'];
				$files[ $this->relative_path( $path ) ] = $path;
			}
		}
		return $files;
	}

	private function relative_path( string $path ): string {
		$basedir = trailingslashit( wp_normalize_path( wp_get_upload_dir()['basedir'] ) );
		$path    = wp_normalize_path( $path );
		return str_starts_with( $path, $basedir ) ? ltrim( substr( $path, strlen( $basedir ) ), '/' ) : '';
	}
}
