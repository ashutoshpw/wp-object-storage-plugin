<?php

namespace WpObjectAzure;

use Throwable;

final class Admin {
	public static function register(): void {
		register_setting(
			'wp_object_azure',
			Config::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Config::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public static function menu(): void {
		add_options_page( __( 'WP Object Storage for Azure', 'wp-object-azure' ), __( 'Object Storage (Azure)', 'wp-object-azure' ), 'manage_options', 'wp-object-azure', array( self::class, 'render' ) );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'wp-object-azure' ) ); }
		$config = Config::all();
		$fields = array(
			'container'  => 'Container',
			'prefix'     => 'Object prefix',
			'public_url' => 'Public/CDN HTTPS URL',
			'signed_ttl' => 'Signed URL TTL (seconds)',
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'WP Object Storage for Azure', 'wp-object-azure' ) . '</h1><p>' . esc_html__( 'Credentials are never stored here. Set AZURE_STORAGE_CONNECTION_STRING or WP_OBJECT_AZURE_CONNECTION_STRING at runtime.', 'wp-object-azure' ) . '</p><form method="post" action="options.php">';
		settings_fields( 'wp_object_azure' );
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields as $key => $label ) {
			echo '<tr><th scope="row"><label for="wp-object-azure-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="wp-object-azure-' . esc_attr( $key ) . '" name="' . esc_attr( Config::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $config[ $key ] ) . '"></td></tr>';
		}
		echo '<tr><th scope="row">Delivery</th><td><select name="' . esc_attr( Config::OPTION ) . '[delivery_mode]"><option value="public"' . selected( $config['delivery_mode'], 'public', false ) . '>Public/CDN</option><option value="private"' . selected( $config['delivery_mode'], 'private', false ) . '>Private signed URLs</option></select></td></tr></table>';
		submit_button();
		echo '</form></div>';
	}

	/** @param array<string, mixed> $tests
	 *  @return array<string, mixed>
	 */
	public static function site_health( array $tests ): array {
		$tests['direct']['wp_object_azure'] = array(
			'label' => 'Azure object storage',
			'test'  => array( self::class, 'health_result' ),
		);
		return $tests;
	}

	/** @return array<string, mixed> */
	public static function health_result(): array {
		$ready               = Config::ready();
		$config              = Config::all();
		$private_unsupported = Config::active() && 'private' === $config['delivery_mode'] && ! Config::private_delivery_supported();
		$label               = $private_unsupported ? __( 'Azure private delivery cannot sign URLs', 'wp-object-azure' ) : ( $ready ? __( 'Azure object storage is configured', 'wp-object-azure' ) : __( 'Azure object storage is inactive or incomplete', 'wp-object-azure' ) );
		$description         = $private_unsupported
			? __( 'DefaultAzureCredential can upload objects but cannot sign service SAS URLs. Supply an account-key connection string or a pre-signed account URL, or select public/CDN delivery. Local URLs remain active.', 'wp-object-azure' )
			: ( $ready ? __( 'New media can be offloaded while local fallback files are retained.', 'wp-object-azure' ) : __( 'Set WP_OBJECT_ACTIVE_PROVIDER to azure and configure a container, runtime credential, and supported delivery mode.', 'wp-object-azure' ) );
		return array(
			'label'       => $label,
			'status'      => $ready ? 'good' : 'recommended',
			'badge'       => array(
				'label' => 'WP Object Storage',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'test'        => 'wp_object_azure',
		);
	}
}
