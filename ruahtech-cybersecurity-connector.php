<?php
/**
 * Plugin Name:       RuahTech Cybersecurity Connector
 * Description:       Lets SecureFlow, Ruah Tech's website security service, read which plugins, themes and versions this site runs, so it can tell you when one has a published vulnerability. Read-only: it shares no content, users or settings.
 * Version:           1.0.6
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Ruah Tech Solutions
 * Author URI:        https://ruahtech.com.au
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ruahtech-cybersecurity-connector
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

const RUAHTECH_CONNECTOR_VERSION = '1.0.6';

require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/inventory.php';
require_once __DIR__ . '/includes/status.php';
require_once __DIR__ . '/includes/approval.php';

// WordPress's approval page warns a user SecureFlow will refuse, before they approve (#335).
add_action( 'load-authorize-application.php', 'ruahtech_connector_approval_screen' );

/** The SecureFlow reader role on the current site: sign in, and read the inventory. Nothing else. */
function ruahtech_connector_add_role() {
	$role = get_role( RUAHTECH_CONNECTOR_ROLE );
	if ( null === $role ) {
		add_role(
			RUAHTECH_CONNECTOR_ROLE,
			__( 'SecureFlow reader', 'ruahtech-cybersecurity-connector' ),
			array(
				'read'                        => true,
				RUAHTECH_CONNECTOR_CAPABILITY => true,
			)
		);
		return;
	}
	$role->add_cap( RUAHTECH_CONNECTOR_CAPABILITY );
}

/**
 * Activation. Roles belong to each site, and WordPress runs this once, on the
 * site it is activated from, so activated for a whole network it adds the
 * role on every site in it.
 *
 * @param bool $network_wide Whether it was activated for the whole network.
 */
function ruahtech_connector_activate( $network_wide = false ) {
	if ( ! $network_wide || ! is_multisite() ) {
		ruahtech_connector_add_role();
		return;
	}
	$sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sites as $site_id ) {
		switch_to_blog( (int) $site_id );
		ruahtech_connector_add_role();
		restore_current_blog();
	}
}
register_activation_hook( __FILE__, 'ruahtech_connector_activate' );

/**
 * A site added to a network the plugin is active across gets the role too.
 * Hooked after WordPress has set the new site up, its own roles included.
 *
 * @param WP_Site $site The new site.
 */
function ruahtech_connector_new_site( $site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
		return;
	}
	switch_to_blog( (int) $site->blog_id );
	ruahtech_connector_add_role();
	restore_current_blog();
}
add_action( 'wp_initialize_site', 'ruahtech_connector_new_site', 200 );

/**
 * The role, put back on any site where the plugin runs without it: a network
 * activated with 1.0.0, which added it on the main site only, or a role
 * another plugin removed or stripped of its capability (a role editor can do
 * either). Cheap: the roles are already loaded on every admin page, and
 * nothing is written unless the role or its capability is missing.
 */
function ruahtech_connector_repair_role() {
	$role = get_role( RUAHTECH_CONNECTOR_ROLE );
	if ( null === $role || ! $role->has_cap( RUAHTECH_CONNECTOR_CAPABILITY ) ) {
		ruahtech_connector_add_role();
	}
}
add_action( 'admin_init', 'ruahtech_connector_repair_role' );

/**
 * Whether this plugin's earlier version, under its earlier name, SecureFlow
 * Connector (`secureflow-connector`), is active too. It answers the same route
 * for the same role, so while it is, this plugin leaves the route to it and asks
 * for it to be removed. The two share no PHP names, so either may load first.
 *
 * @return bool
 */
function ruahtech_connector_predecessor_active() {
	return defined( 'SECUREFLOW_CONNECTOR_VERSION' );
}

/** Ask for SecureFlow Connector to be removed, to whoever may remove it. */
/**
 * What to tell an administrator while SecureFlow Connector is active. From
 * 1.0.1, deleting it also revokes the Application Password SecureFlow signs in
 * with, so the site has to be connected to SecureFlow again.
 *
 * @param string $version SecureFlow Connector's version.
 * @return string
 */
function ruahtech_connector_predecessor_message( $version ) {
	$message = __( 'RuahTech Cybersecurity Connector replaces SecureFlow Connector, which is still active on this site. Deactivate and delete SecureFlow Connector: the SecureFlow reader role and its users stay as they are.', 'ruahtech-cybersecurity-connector' );
	if ( version_compare( $version, '1.0.1', '>=' ) ) {
		$message .= ' ' . __( 'Deleting it also revokes the Application Password SecureFlow signs in with, so then connect this site to SecureFlow again.', 'ruahtech-cybersecurity-connector' );
	}
	return $message;
}

/** The predecessor's notice, to whoever may remove plugins. */
function ruahtech_connector_predecessor_notice() {
	if ( ! ruahtech_connector_predecessor_active() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-warning"><p><?php echo esc_html( ruahtech_connector_predecessor_message( (string) constant( 'SECUREFLOW_CONNECTOR_VERSION' ) ) ); ?></p></div>
	<?php
}
add_action( 'admin_notices', 'ruahtech_connector_predecessor_notice' );

/** `GET /wp-json/secureflow/v1/inventory`, for the SecureFlow reader only. */
function ruahtech_connector_routes() {
	if ( ruahtech_connector_predecessor_active() ) {
		return;
	}
	register_rest_route(
		'secureflow/v1',
		'/inventory',
		array(
			'methods'             => 'GET',
			'callback'            => 'ruahtech_connector_inventory_response',
			'permission_callback' => 'ruahtech_connector_may_read',
		)
	);
}
add_action( 'rest_api_init', 'ruahtech_connector_routes' );

/**
 * Whether the signed-in user may read the inventory: the SecureFlow reader.
 *
 * @return bool
 */
function ruahtech_connector_may_read() {
	return current_user_can( RUAHTECH_CONNECTOR_CAPABILITY );
}

/**
 * The inventory, never cached.
 *
 * @return WP_REST_Response
 */
function ruahtech_connector_inventory_response() {
	$response = new WP_REST_Response( ruahtech_connector_inventory(), 200 );
	// Versions change when the site is updated; never serve a stale copy.
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/** Tools → SecureFlow: where the connection stands, and how to connect. */
function ruahtech_connector_menu() {
	add_management_page(
		__( 'SecureFlow', 'ruahtech-cybersecurity-connector' ),
		__( 'SecureFlow', 'ruahtech-cybersecurity-connector' ),
		'list_users',
		'ruahtech-cybersecurity-connector',
		'ruahtech_connector_page'
	);
}
add_action( 'admin_menu', 'ruahtech_connector_menu' );

/**
 * A moment, as this site writes dates and times.
 *
 * @param int $timestamp Unix time.
 * @return string
 */
function ruahtech_connector_when( $timestamp ) {
	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/**
 * One reader: who it is, whether SecureFlow will accept it, and its
 * Application Passwords, shown only to someone who may edit that user.
 *
 * @param array<string, mixed> $reader One of `ruahtech_connector_status()`'s readers.
 */
function ruahtech_connector_reader( $reader ) {
	$editable = current_user_can( 'edit_user', $reader['id'] );
	?>
	<h3>
		<?php
		if ( $editable ) {
			printf( '<a href="%s">%s</a>', esc_url( get_edit_user_link( $reader['id'] ) ), esc_html( $reader['login'] ) );
		} else {
			echo esc_html( $reader['login'] );
		}
		?>
	</h3>
	<?php if ( $reader['tooPowerful'] ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'This user can also change the site: it is an administrator, or can install code or manage other users. SecureFlow refuses such a user. Give it the SecureFlow reader role only.', 'ruahtech-cybersecurity-connector' ); ?></p></div>
	<?php endif; ?>
	<?php
	if ( ! $editable ) {
		return;
	}
	if ( array() === $reader['passwords'] ) {
		?>
		<p><?php esc_html_e( 'No Application Password yet. Approve SecureFlow in WordPress, or create one (steps below).', 'ruahtech-cybersecurity-connector' ); ?></p>
		<?php
		return;
	}
	?>
	<table class="widefat striped" style="max-width: 60em;">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Application Password', 'ruahtech-cybersecurity-connector' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Created', 'ruahtech-cybersecurity-connector' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last used', 'ruahtech-cybersecurity-connector' ); ?></th>
				<th scope="col"><?php esc_html_e( 'How', 'ruahtech-cybersecurity-connector' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $reader['passwords'] as $password ) : ?>
				<tr>
					<td><?php echo esc_html( $password['name'] ); ?></td>
					<td><?php echo esc_html( ruahtech_connector_when( $password['created'] ) ); ?></td>
					<td><?php echo esc_html( null === $password['lastUsed'] ? __( 'Never', 'ruahtech-cybersecurity-connector' ) : ruahtech_connector_when( $password['lastUsed'] ) ); ?></td>
					<td><?php echo esc_html( $password['approved'] ? __( 'Approved in WordPress', 'ruahtech-cybersecurity-connector' ) : __( 'Created by hand', 'ruahtech-cybersecurity-connector' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( count( $reader['passwords'] ) > 1 ) : ?>
		<p><?php esc_html_e( 'SecureFlow signs in with one of these. If you connected more than once, revoke the ones it no longer uses, as Last used shows, under Application Passwords on this user’s profile.', 'ruahtech-cybersecurity-connector' ); ?></p>
	<?php endif; ?>
	<?php
}

/**
 * The four checks, as a table: what connecting needs, and whether this site
 * has it. Names and dates only.
 *
 * @param array<string, mixed> $ready `ruahtech_connector_readiness()`.
 */
function ruahtech_connector_checks( $ready ) {
	$yes = __( 'Yes', 'ruahtech-cybersecurity-connector' );
	$no  = __( 'No', 'ruahtech-cybersecurity-connector' );
	if ( null === $ready['password'] ) {
		$password = $ready['reader'] ? __( 'Shown to someone who may edit the SecureFlow reader', 'ruahtech-cybersecurity-connector' ) : $no;
	} else {
		$password = $ready['password'] ? $yes : $no;
	}
	if ( null !== $ready['lastUsed'] ) {
		$last = ruahtech_connector_when( $ready['lastUsed'] );
	} else {
		$last = true === $ready['password'] ? __( 'Never', 'ruahtech-cybersecurity-connector' ) : '—';
	}
	$rows = array(
		array( __( 'The SecureFlow reader role exists', 'ruahtech-cybersecurity-connector' ), $ready['role'] ? $yes : $no ),
		array( __( 'A user with that role, which SecureFlow accepts', 'ruahtech-cybersecurity-connector' ), $ready['reader'] ? $yes : $no ),
		array( __( 'An Application Password for that user', 'ruahtech-cybersecurity-connector' ), $password ),
		array( __( 'Last used', 'ruahtech-cybersecurity-connector' ), $last ),
	);
	?>
	<table class="widefat striped" style="max-width: 40em;">
		<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $row[0] ); ?></th>
					<td><?php echo esc_html( $row[1] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Tools → SecureFlow: whether this site is ready, and the steps to connect it. */
function ruahtech_connector_page() {
	$status = ruahtech_connector_status();
	$ready  = ruahtech_connector_readiness(
		$status,
		function ( $user_id ) {
			return current_user_can( 'edit_user', $user_id );
		}
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'RuahTech Cybersecurity Connector', 'ruahtech-cybersecurity-connector' ); ?></h1>
		<p><?php esc_html_e( 'SecureFlow reads which plugins, themes and versions this site runs, and tells you when one has a published vulnerability. It reads nothing else, and it never changes anything here.', 'ruahtech-cybersecurity-connector' ); ?></p>

		<h2><?php esc_html_e( 'On this site', 'ruahtech-cybersecurity-connector' ); ?></h2>
		<?php ruahtech_connector_checks( $ready ); ?>
		<?php if ( ! $status['role'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The SecureFlow reader role is missing. Deactivate and activate the plugin to add it back.', 'ruahtech-cybersecurity-connector' ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $status['passwords'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Application Passwords are turned off on this site, and SecureFlow signs in with one. WordPress turns them off on a site not served over HTTPS; a security plugin may also turn them off.', 'ruahtech-cybersecurity-connector' ); ?></p></div>
		<?php endif; ?>
		<?php if ( array() === $status['readers'] ) : ?>
			<p><?php esc_html_e( 'No user has the SecureFlow reader role yet.', 'ruahtech-cybersecurity-connector' ); ?></p>
		<?php else : ?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: how many users have the SecureFlow reader role. */
						_n( '%d user has the SecureFlow reader role:', '%d users have the SecureFlow reader role:', count( $status['readers'] ), 'ruahtech-cybersecurity-connector' ),
						count( $status['readers'] )
					)
				);
				?>
			</p>
			<?php
			foreach ( $status['readers'] as $reader ) {
				ruahtech_connector_reader( $reader );
			}
			?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Connect this site', 'ruahtech-cybersecurity-connector' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'Go to Users → Add New User and create a user for SecureFlow, such as “secureflow-reader”, with the role “SecureFlow reader”. Leave First Name and Last Name empty, so WordPress shows it by its username.', 'ruahtech-cybersecurity-connector' ); ?></li>
			<li><?php esc_html_e( 'Approve in WordPress, the recommended way: in SecureFlow, connect WordPress with this site’s address and select “Continue to WordPress”. WordPress approves as whoever is signed in: if you are signed in as an administrator, its approval page says so and offers “Log out and sign in as secureflow-reader”, which brings you back to it. Signed in as the SecureFlow reader, select “Yes, I approve of this connection”.', 'ruahtech-cybersecurity-connector' ); ?></li>
			<li><?php esc_html_e( 'Or, instead of approving: edit that user, create an Application Password named “SecureFlow” under Application Passwords, and give SecureFlow the username and that password.', 'ruahtech-cybersecurity-connector' ); ?></li>
		</ol>
		<p><?php esc_html_e( 'Do not use an administrator for this: SecureFlow refuses administrator accounts, because it needs to read and nothing more.', 'ruahtech-cybersecurity-connector' ); ?></p>
	</div>
	<?php
}
