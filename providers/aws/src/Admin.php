<?php

namespace WpObjectAws;

use Throwable;

final class Admin {
	public static function register(): void {
		register_setting(
			'wp_object_aws',
			Config::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Config::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public static function menu(): void {
		add_options_page( __( 'WP Object Storage for AWS', 'wp-object-aws' ), __( 'Object Storage (AWS)', 'wp-object-aws' ), 'manage_options', 'wp-object-aws', array( self::class, 'render' ) );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'wp-object-aws' ) ); }
		$config = Config::all();
		$fields = array(
			'bucket'     => 'Bucket',
			'region'     => 'Region',
			'prefix'     => 'Object prefix',
			'public_url' => 'Public/CDN HTTPS URL',
			'signed_ttl' => 'Signed URL TTL (seconds)',
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'WP Object Storage for AWS', 'wp-object-aws' ) . '</h1><p>' . esc_html__( 'Credentials are never stored here. Use the AWS default credential chain or WP_OBJECT_AWS_* constants.', 'wp-object-aws' ) . '</p><form method="post" action="options.php">';
		settings_fields( 'wp_object_aws' );
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields as $key => $label ) {
			echo '<tr><th scope="row"><label for="wp-object-aws-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="wp-object-aws-' . esc_attr( $key ) . '" name="' . esc_attr( Config::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $config[ $key ] ) . '"></td></tr>';
		}
		echo '<tr><th scope="row">Delivery</th><td><select name="' . esc_attr( Config::OPTION ) . '[delivery_mode]"><option value="public"' . selected( $config['delivery_mode'], 'public', false ) . '>Public/CDN</option><option value="private"' . selected( $config['delivery_mode'], 'private', false ) . '>Private signed URLs</option></select></td></tr></table>';
		submit_button();
		echo '</form></div>';
	}

	/** @param array<string, mixed> $tests
	 *  @return array<string, mixed>
	 */
	public static function site_health( array $tests ): array {
		$tests['direct']['wp_object_aws'] = array(
			'label' => 'AWS object storage',
			'test'  => array( self::class, 'health_result' ),
		);
		return $tests;
	}

	/** @return array<string, mixed> */
	public static function health_result(): array {
		$ready = Config::ready();
		return array(
			'label'       => $ready ? __( 'AWS object storage is configured', 'wp-object-aws' ) : __( 'AWS object storage is inactive or incomplete', 'wp-object-aws' ),
			'status'      => $ready ? 'good' : 'recommended',
			'badge'       => array(
				'label' => 'WP Object Storage',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $ready ? __( 'New media can be offloaded while local fallback files are retained.', 'wp-object-aws' ) : __( 'Set WP_OBJECT_ACTIVE_PROVIDER to aws and configure a bucket plus delivery URL or private delivery.', 'wp-object-aws' ) ) . '</p>',
			'test'        => 'wp_object_aws',
		);
	}
}
