<?php
/**
 * Plugin Name:       AISMW Connector
 * Description:       Kết nối ứng dụng AISMW với website. Cho phép đăng nhập bằng Mật khẩu ứng dụng kể cả khi hosting chặn header Authorization.
 * Version:           0.5.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            AISMW
 * License:           GPLv2 or later
 * Text Domain:       aismw-connector
 *
 * Security model: this plugin never creates its own credentials. The app sends the same
 * "user:application password" it puts in the Authorization header also in X-AISMW-Auth (some hosting
 * setups – Apache + PHP CGI/FastCGI – drop Authorization before PHP sees it). The value is checked with
 * WordPress' own Application Password logic (wp_authenticate_application_password): same user, same role,
 * revoking the application password in the user profile revokes the app. HTTPS is required exactly as
 * core requires it (wp_is_application_passwords_available()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AISMW_CONNECTOR_VERSION', '0.5.0' );
define( 'AISMW_CONNECTOR_HEADER', 'HTTP_X_AISMW_AUTH' );
define( 'AISMW_CONNECTOR_FILE', __FILE__ );
// Updates come from the public repository github.com/antonviet/aismw-connector (both can be overridden in
// wp-config.php, e.g. for testing). A package is only accepted from the download prefix.
if ( ! defined( 'AISMW_CONNECTOR_UPDATE_URL' ) ) {
	define( 'AISMW_CONNECTOR_UPDATE_URL', 'https://raw.githubusercontent.com/antonviet/aismw-connector/main/update.json' );
}
if ( ! defined( 'AISMW_CONNECTOR_DOWNLOAD_PREFIX' ) ) {
	define( 'AISMW_CONNECTOR_DOWNLOAD_PREFIX', 'https://github.com/antonviet/aismw-connector/releases/download/' );
}

/**
 * Authenticate REST/XML-RPC requests from the app via X-AISMW-Auth.
 * Runs after core's own Application Password check (priority 20), only when nobody is logged in yet.
 *
 * @param int|false $user_id User ID found so far.
 * @return int|false
 */
function aismw_connector_authenticate( $user_id ) {
	static $tried = false; // one attempt per request (failed attempts are counted by security plugins)
	if ( ! empty( $user_id ) || empty( $_SERVER[ AISMW_CONNECTOR_HEADER ] ) || $tried ) {
		return $user_id;
	}
	if ( ! ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) ) {
		return $user_id; // too early (e.g. during "init"); retried from rest_authentication_errors below
	}
	$tried = true;
	if ( ! wp_is_application_passwords_available() ) {
		return $user_id;
	}
	$raw = trim( wp_unslash( (string) $_SERVER[ AISMW_CONNECTOR_HEADER ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- credentials, checked below.
	if ( 0 === stripos( $raw, 'basic ' ) ) {
		$raw = substr( $raw, 6 );
	}
	$decoded = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic format.
	if ( false === $decoded || false === strpos( $decoded, ':' ) ) {
		return $user_id;
	}
	list( $username, $password ) = explode( ':', $decoded, 2 );

	// Core logic: API requests only, HTTPS only, records last use, sets the status that
	// rest_application_password_check_errors() turns into a precise REST error on failure.
	$user = wp_authenticate_application_password( null, $username, $password );
	if ( $user instanceof WP_User ) {
		return $user->ID;
	}
	return $user_id;
}
add_filter( 'determine_current_user', 'aismw_connector_authenticate', 25 );

/**
 * REST requests: make sure the X-AISMW-Auth check has run before WordPress reports authentication errors.
 * The current user may have been determined during "init", before WordPress knew this was a REST request.
 * On failure core's rest_application_password_check_errors() (priority 90) returns the precise reason
 * (incorrect_password, invalid_username…).
 *
 * @param WP_Error|null|true $result Result so far.
 * @return WP_Error|null|true
 */
function aismw_connector_rest_authentication( $result ) {
	if ( ! empty( $result ) || empty( $_SERVER[ AISMW_CONNECTOR_HEADER ] ) || get_current_user_id() ) {
		return $result;
	}
	$user_id = aismw_connector_authenticate( 0 );
	if ( $user_id ) {
		wp_set_current_user( $user_id );
	}
	return $result;
}
add_filter( 'rest_authentication_errors', 'aismw_connector_rest_authentication', 85 );

/**
 * SEO plugin in use, as the app names it.
 *
 * @return string|null
 */
function aismw_connector_seo_plugin() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'yoast';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'rankmath';
	}
	return null;
}

/**
 * SEO meta keys of the SEO plugin in use (field name in the app => post meta key).
 *
 * @return array<string,string>
 */
function aismw_connector_seo_keys() {
	$plugin = aismw_connector_seo_plugin();
	if ( 'rankmath' === $plugin ) {
		return array( 'meta_title' => 'rank_math_title', 'meta_description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword' );
	}
	if ( 'yoast' === $plugin ) {
		return array( 'meta_title' => '_yoast_wpseo_title', 'meta_description' => '_yoast_wpseo_metadesc', 'focus_keyword' => '_yoast_wpseo_focuskw' );
	}
	return array();
}

/**
 * REST fields on posts, written by users who may edit the post:
 *  - aismw_seo: {meta_title, meta_description, focus_keyword} saved into Rank Math or Yoast, whichever is active
 *    (this plugin maps them, so it works however the SEO plugin registers its own meta);
 *  - aismw_post_id: the app's post id, to match posts later.
 */
function aismw_connector_register_fields() {
	register_rest_field(
		'post',
		'aismw_seo',
		array(
			'get_callback'    => function ( $post ) {
				$out = array( 'plugin' => aismw_connector_seo_plugin() );
				foreach ( aismw_connector_seo_keys() as $field => $key ) {
					$out[ $field ] = (string) get_post_meta( $post['id'], $key, true );
				}
				return $out;
			},
			'update_callback' => function ( $value, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'rest_cannot_edit', 'Không có quyền sửa bài này', array( 'status' => 403 ) );
				}
				if ( ! is_array( $value ) ) {
					return true;
				}
				foreach ( aismw_connector_seo_keys() as $field => $key ) {
					if ( isset( $value[ $field ] ) ) {
						update_post_meta( $post->ID, $key, sanitize_text_field( (string) $value[ $field ] ) );
					}
				}
				return true;
			},
			'schema'          => array( 'type' => 'object', 'context' => array( 'edit' ) ),
		)
	);
	register_rest_field(
		'post',
		'aismw_post_id',
		array(
			'get_callback'    => function ( $post ) {
				return (string) get_post_meta( $post['id'], '_aismw_post_id', true );
			},
			'update_callback' => function ( $value, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'rest_cannot_edit', 'Không có quyền sửa bài này', array( 'status' => 403 ) );
				}
				update_post_meta( $post->ID, '_aismw_post_id', sanitize_text_field( (string) $value ) );
				return true;
			},
			'schema'          => array( 'type' => 'string', 'context' => array( 'edit' ) ),
		)
	);
}
add_action( 'rest_api_init', 'aismw_connector_register_fields' );

/**
 * GET /wp-json/aismw/v1/health – connector status for the app (logged-in users who can write posts).
 */
function aismw_connector_register_routes() {
	register_rest_route(
		'aismw/v1',
		'/health',
		array(
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'callback'            => function () {
				return array(
					'connector_version'      => AISMW_CONNECTOR_VERSION,
					'features'               => array( 'auth', 'authorize_relay', 'seo_fields' ),
					'wordpress_version'      => get_bloginfo( 'version' ),
					'php_version'            => PHP_VERSION,
					'seo_plugin'             => aismw_connector_seo_plugin(),
					'https'                  => is_ssl(),
					// Whether the standard Authorization header reached PHP on this request.
					'authorization_header'   => isset( $_SERVER['PHP_AUTH_USER'] ) || ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ),
				);
			},
		)
	);
}
add_action( 'rest_api_init', 'aismw_connector_register_routes' );

/**
 * "Kết nối bằng đăng nhập WordPress": relay for WordPress' own Authorize Application screen.
 *
 * WordPress only redirects an approved application password to an https:// address, while the app runs on
 * http://localhost on the owner's computer. The app therefore uses this page as success_url/reject_url;
 * WordPress appends site_url, user_login and password, and this page forwards them to the app.
 * Safety: the owner must be logged in (admin-post.php), the password must belong to that user, and the
 * return address is built here and is always this computer (http://localhost / 127.0.0.1) – never another website.
 * Values travel in the URL fragment (after "#"), which browsers never send to any server.
 */
/**
 * The app page on the owner's computer, built here from a host choice and a port number only.
 * No address travels in the request, so hosting firewalls (ModSecurity "off-domain URL" rules) have nothing
 * to block, and the destination can never be another website.
 *
 * @return string|null
 */
function aismw_connector_return_url() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- WordPress' own redirect, no form.
	$host = isset( $_GET['aismw_host'] ) ? (string) wp_unslash( $_GET['aismw_host'] ) : 'localhost';
	$port = isset( $_GET['aismw_port'] ) ? (string) wp_unslash( $_GET['aismw_port'] ) : '';
	// phpcs:enable
	if ( ! in_array( $host, array( 'localhost', '127.0.0.1' ), true ) || ! preg_match( '/^[0-9]{2,5}$/', $port ) || (int) $port > 65535 ) {
		return null;
	}
	return 'http://' . $host . ':' . $port . '/#/connect-callback';
}

function aismw_connector_connect_done() {
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- WordPress' own redirect, no form.
	$return = aismw_connector_return_url();
	$state  = isset( $_GET['aismw_state'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) wp_unslash( $_GET['aismw_state'] ) ) : '';
	if ( '' === $state || null === $return ) {
		wp_die( esc_html__( 'Địa chỉ trả về không hợp lệ. Hãy bấm lại nút kết nối trong ứng dụng AISMW.', 'aismw-connector' ), 'AISMW Connector', array( 'response' => 400 ) );
	}
	$params = array( 'state' => $state, 'site_url' => home_url() );
	if ( isset( $_GET['success'] ) && 'false' === $_GET['success'] ) {
		$params['rejected'] = '1';
	} else {
		$login    = isset( $_GET['user_login'] ) ? (string) wp_unslash( $_GET['user_login'] ) : '';
		$password = isset( $_GET['password'] ) ? (string) wp_unslash( $_GET['password'] ) : '';
		$user     = wp_get_current_user();
		if ( '' === $password || ! $user->exists() || $login !== $user->user_login ) {
			wp_die( esc_html__( 'Thông tin cấp quyền không khớp với tài khoản đang đăng nhập.', 'aismw-connector' ), 'AISMW Connector', array( 'response' => 403 ) );
		}
		$params['user_login'] = $login;
		$params['password']   = $password;
	}
	// phpcs:enable
	$target = $return . ( false === strpos( $return, '?' ) ? '?' : '&' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="robots" content="noindex">';
	echo '<title>AISMW Connector</title></head><body style="font-family:sans-serif;padding:2rem">';
	echo '<p>Đang quay lại ứng dụng AISMW…</p>';
	echo '<p><a id="aismw-back" href="' . esc_attr( $target ) . '">Bấm vào đây nếu trang không tự chuyển</a></p>';
	echo '<script>location.replace(' . wp_json_encode( $target ) . ');</script></body></html>';
	exit;
}
add_action( 'admin_post_aismw_connect_done', 'aismw_connector_connect_done' );

/**
 * Self-update like any wordpress.org plugin: WordPress shows "Có bản cập nhật" (and can auto-update) when
 * update.json in the public repository announces a newer version.
 *
 * @return array|null {version, download_url, requires, requires_php, tested, changelog}
 */
function aismw_connector_remote_info() {
	$cached = get_site_transient( 'aismw_connector_update' );
	if ( false !== $cached ) {
		return is_array( $cached ) ? $cached : null;
	}
	$info = null;
	$resp = wp_remote_get( AISMW_CONNECTOR_UPDATE_URL, array( 'timeout' => 10 ) );
	if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( is_array( $data ) && ! empty( $data['version'] ) && ! empty( $data['download_url'] )
			&& 0 === strpos( (string) $data['download_url'], AISMW_CONNECTOR_DOWNLOAD_PREFIX ) ) {
			$info = $data;
		}
	}
	set_site_transient( 'aismw_connector_update', $info ? $info : 'none', $info ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $info;
}

function aismw_connector_update_item( $version, $package ) {
	return (object) array(
		'id'           => 'github.com/antonviet/aismw-connector',
		'slug'         => 'aismw-connector',
		'plugin'       => plugin_basename( AISMW_CONNECTOR_FILE ),
		'new_version'  => $version,
		'url'          => 'https://github.com/antonviet/aismw-connector',
		'package'      => $package,
		'requires'     => '5.6',
		'requires_php' => '7.4',
		'icons'        => array(),
	);
}

function aismw_connector_check_update( $transient ) {
	if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
		return $transient;
	}
	$file = plugin_basename( AISMW_CONNECTOR_FILE );
	$info = aismw_connector_remote_info();
	if ( $info && version_compare( (string) $info['version'], AISMW_CONNECTOR_VERSION, '>' ) ) {
		$transient->response[ $file ] = aismw_connector_update_item( (string) $info['version'], (string) $info['download_url'] );
		unset( $transient->no_update[ $file ] );
	} else {
		// Listed as "up to date" so WordPress offers "Bật tự động cập nhật" for this plugin.
		$transient->no_update[ $file ] = aismw_connector_update_item( AISMW_CONNECTOR_VERSION, '' );
	}
	return $transient;
}
add_filter( 'pre_set_site_transient_update_plugins', 'aismw_connector_check_update' );

function aismw_connector_plugin_info( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || empty( $args->slug ) || 'aismw-connector' !== $args->slug ) {
		return $result;
	}
	$info = aismw_connector_remote_info();
	return (object) array(
		'name'          => 'AISMW Connector',
		'slug'          => 'aismw-connector',
		'version'       => $info ? (string) $info['version'] : AISMW_CONNECTOR_VERSION,
		'author'        => 'AISMW',
		'homepage'      => 'https://github.com/antonviet/aismw-connector',
		'requires'      => '5.6',
		'requires_php'  => '7.4',
		'download_link' => $info ? (string) $info['download_url'] : '',
		'sections'      => array(
			'description' => 'Kết nối website với ứng dụng AISMW: đăng nhập bằng Mật khẩu ứng dụng, chuyển quyền khi kết nối bằng đăng nhập, ghi phần SEO (Rank Math / Yoast).',
			'changelog'   => $info && ! empty( $info['changelog'] ) ? wp_kses_post( (string) $info['changelog'] ) : '',
		),
	);
}
add_filter( 'plugins_api', 'aismw_connector_plugin_info', 20, 3 );

add_action(
	'upgrader_process_complete',
	function () {
		delete_site_transient( 'aismw_connector_update' );
	}
);

/**
 * Settings → AISMW Connector: shows whether the site is ready for the app.
 */
function aismw_connector_admin_menu() {
	add_options_page( 'AISMW Connector', 'AISMW Connector', 'manage_options', 'aismw-connector', 'aismw_connector_admin_page' );
}
add_action( 'admin_menu', 'aismw_connector_admin_menu' );

function aismw_connector_admin_page() {
	$rows = array(
		array( 'Phiên bản plugin', AISMW_CONNECTOR_VERSION, true ),
		array( 'HTTPS', is_ssl() ? 'Đang dùng' : 'Chưa dùng – mật khẩu ứng dụng cần HTTPS', is_ssl() ),
		array(
			'Mật khẩu ứng dụng',
			wp_is_application_passwords_available() ? 'Đang bật' : 'Đang tắt (thường do HTTPS hoặc plugin bảo mật)',
			wp_is_application_passwords_available(),
		),
		array( 'Plugin SEO', aismw_connector_seo_plugin() ? aismw_connector_seo_plugin() : 'Không phát hiện', true ),
	);
	echo '<div class="wrap"><h1>AISMW Connector</h1>';
	echo '<p>Plugin giúp ứng dụng AISMW kết nối với website bằng <strong>Mật khẩu ứng dụng</strong> của WordPress. ';
	echo 'Tạo mật khẩu ở <em>Thành viên → Hồ sơ → Mật khẩu ứng dụng</em> (nên dùng user riêng, vai trò Biên tập viên).</p>';
	echo '<table class="widefat striped" style="max-width:720px"><tbody>';
	foreach ( $rows as $r ) {
		printf(
			'<tr><th style="width:220px">%s</th><td>%s %s</td></tr>',
			esc_html( $r[0] ),
			$r[2] ? '<span style="color:#008a20">✓</span>' : '<span style="color:#d63638">✗</span>',
			esc_html( $r[1] )
		);
	}
	echo '</tbody></table></div>';
}
