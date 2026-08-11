<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal;

use Throwable;
final class Admin {

	public function __construct( private readonly Storage $storage ) {}
	public function register(): void {
		register_setting(
			'wp_object_universal',
			Config::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);
		add_options_page( 'WP Object: Universal S3-compatible', 'WP Object: Universal S3-compatible', 'manage_options', 'wp-object-universal', array( $this, 'render' ) );
	}
	/**
	 * @param mixed $input Raw settings input.
	 * @return array<string,mixed>
	 */
	public function sanitize( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$endpoint = untrailingslashit( esc_url_raw( (string) ( $input['endpoint'] ?? '' ), array( 'https' ) ) );
		if ( '' !== $endpoint && ! Config::validEndpoint( $endpoint ) ) {
			add_settings_error( Config::OPTION, 'invalid_endpoint', __( 'Use an HTTPS Universal S3-compatible S3 endpoint.', 'wp-object-universal' ) );
			$endpoint = ''; }
		return array(
			'bucket'         => sanitize_text_field( (string) ( $input['bucket'] ?? '' ) ),
			'region'         => sanitize_text_field( (string) ( $input['region'] ?? '' ) ),
			'endpoint'       => $endpoint,
			'prefix'         => trim( sanitize_text_field( (string) ( $input['prefix'] ?? '' ) ), '/' ),
			'cdn_url'        => esc_url_raw( (string) ( $input['cdn_url'] ?? '' ), array( 'https' ) ),
			'private'        => ! empty( $input['private'] ),
			'signed_url_ttl' => min( 86400, max( 60, absint( $input['signed_url_ttl'] ?? 3600 ) ) ),
		);
	}
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		} $config = Config::get();
		?>
		<div class="wrap"><h1><?php esc_html_e( 'WP Object Storage: Universal S3-compatible', 'wp-object-universal' ); ?></h1>
		<p><?php esc_html_e( 'Credentials are never stored here. Use the AWS credential chain, workload identity, or WP_OBJECT_UNIVERSAL_ACCESS_KEY_ID and WP_OBJECT_UNIVERSAL_SECRET_ACCESS_KEY constants.', 'wp-object-universal' ); ?></p>
		<form method="post" action="options.php"><?php settings_fields( 'wp_object_universal' ); ?><table class="form-table" role="presentation">
		<?php
		foreach ( array(
			'bucket'   => 'Bucket',
			'region'   => 'Region',
			'endpoint' => 'Universal S3-compatible S3 endpoint',
			'prefix'   => 'Object prefix',
			'cdn_url'  => 'Public/CDN base URL',
		) as $key => $label ) :
			?>
		<tr><th><label for="universal-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input class="regular-text" id="universal-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Config::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $config[ $key ] ); ?>"></td></tr>
		<?php endforeach; ?>
		<tr><th><?php esc_html_e( 'Private delivery', 'wp-object-universal' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( Config::OPTION ); ?>[private]" value="1" <?php checked( $config['private'] ); ?>> <?php esc_html_e( 'Use Signature V4 presigned URLs', 'wp-object-universal' ); ?></label></td></tr>
		<tr><th><label for="universal-ttl"><?php esc_html_e( 'Signed URL TTL (seconds)', 'wp-object-universal' ); ?></label></th><td><input type="number" min="60" max="86400" id="universal-ttl" name="<?php echo esc_attr( Config::OPTION ); ?>[signed_url_ttl]" value="<?php echo esc_attr( (string) $config['signed_url_ttl'] ); ?>"></td></tr>
		</table><?php submit_button(); ?></form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="wp_object_universal_test"><?php wp_nonce_field( 'wp_object_universal_test' ); ?><?php submit_button( __( 'Test connection', 'wp-object-universal' ), 'secondary' ); ?></form></div>
		<?php
	}
	public function testConnection(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'wp-object-universal' ), 403 ); }
		check_admin_referer( 'wp_object_universal_test' );
		try {
			$this->storage->test();
			$status = 'success';
		} catch ( Throwable ) {
			$status = 'error'; }
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'wp-object-universal',
					'wp_object_test' => $status,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
	/**
	 * @param array<string,mixed> $tests Site Health tests.
	 * @return array<string,mixed>
	 */
	public function siteHealth( array $tests ): array {
		$tests['direct']['wp_object_universal'] = array(
			'label' => __( 'Universal S3-compatible object storage', 'wp-object-universal' ),
			'test'  => function (): array {
				try {
					$this->storage->test();
					return array(
						'label'       => __( 'Universal S3-compatible Object Storage is reachable', 'wp-object-universal' ),
						'status'      => 'good',
						'badge'       => array(
							'label' => 'WP Object',
							'color' => 'blue',
						),
						'description' => '<p>' . esc_html__( 'The configured bucket is reachable.', 'wp-object-universal' ) . '</p>',
						'actions'     => '',
						'test'        => 'wp_object_universal',
					); } catch ( Throwable ) {
					return array(
						'label'       => __( 'Universal S3-compatible Object Storage needs attention', 'wp-object-universal' ),
						'status'      => 'recommended',
						'badge'       => array(
							'label' => 'WP Object',
							'color' => 'blue',
						),
						'description' => '<p>' . esc_html__( 'Check the bucket, endpoint, region, and external credentials. Details are intentionally redacted.', 'wp-object-universal' ) . '</p>',
						'actions'     => '',
						'test'        => 'wp_object_universal',
					); }
			},
		);
		return $tests;
	}
}
