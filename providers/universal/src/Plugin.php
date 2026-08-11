<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal;

final class Plugin {

	public static function boot(): void {
		$storage  = new Storage( Config::get() );
		$media    = new Media( $storage );
		$delivery = new Delivery( $storage );
		$admin    = new Admin( $storage );
		add_filter( 'wp_update_attachment_metadata', array( $media, 'reconcile' ), 20, 2 );
		add_action( 'delete_attachment', array( $media, 'delete' ), 10, 1 );
		add_filter( 'wp_get_attachment_url', array( $delivery, 'attachmentUrl' ), 20, 2 );
		add_filter( 'image_downsize', array( $delivery, 'imageDownsize' ), 20, 3 );
		add_filter( 'wp_calculate_image_srcset', array( $delivery, 'srcset' ), 20, 5 );
		add_filter( 'wp_prepare_attachment_for_js', array( $delivery, 'prepare' ), 20, 2 );
		add_filter( 'rest_prepare_attachment', array( $delivery, 'rest' ), 20, 3 );
		add_filter( 'get_attached_file', array( $media, 'restoreMissingSource' ), 20, 2 );
		add_filter( 'wp_get_original_image_path', array( $media, 'restoreMissingSource' ), 20, 2 );
		add_action( 'switch_blog', array( $storage, 'switchBlog' ), 10, 2 );
		add_action( 'admin_menu', array( $admin, 'register' ) );
		add_action( 'admin_post_wp_object_universal_test', array( $admin, 'testConnection' ) );
		add_filter( 'site_status_tests', array( $admin, 'siteHealth' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wp-object universal', new Command( $media, $storage ) ); }
	}
}
