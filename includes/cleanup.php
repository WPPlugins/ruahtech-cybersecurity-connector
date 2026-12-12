<?php
/**
 * What removing the plugin removes, on every site it ran on.
 *
 * - The SecureFlow reader role. A user still assigned to it is left with no
 *   role, and so with no access, rather than a role nobody can explain.
 * - The Application Passwords SecureFlow signed in with, which would otherwise
 *   still sign in. A user whose only role, everywhere, was the SecureFlow reader
 *   exists for SecureFlow alone, so all of its passwords go. From a user with
 *   another role too, only SecureFlow's: those "Approve in WordPress" asked for
 *   (tagged with SecureFlow's app id), and those named after it, as the
 *   instructions for pasting one say.
 *
 * Users are never deleted: whether to keep an account is the site owner's
 * decision, and a deleted user's content has to go somewhere.
 *
 * Kept apart from `uninstall.php` so it can be tested without WordPress.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether an Application Password is one SecureFlow signs in with.
 *
 * @param array<string, mixed> $item   One of WordPress's Application Password records.
 * @param string               $app_id SecureFlow's app id.
 * @return bool
 */
function ruahtech_connector_is_ours( $item, $app_id ) {
	if ( isset( $item['app_id'] ) && $app_id === $item['app_id'] ) {
		return true;
	}
	return isset( $item['name'] ) && 0 === stripos( (string) $item['name'], 'SecureFlow' );
}

/**
 * Remove the role on every site, then revoke SecureFlow's passwords.
 *
 * @param string $role   The role to remove.
 * @param string $app_id SecureFlow's app id.
 * @return array<int, int> How many passwords were revoked, by user.
 */
function ruahtech_connector_cleanup( $role, $app_id ) {
	$network = is_multisite();
	$sites   = $network ? get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) : array( 0 );

	// For each user holding the role: on how many sites it was their only
	// role, and whether any site gave them another.
	$alone = array();
	$mixed = array();
	foreach ( $sites as $site_id ) {
		if ( $network ) {
			switch_to_blog( (int) $site_id );
		}
		foreach ( get_users( array( 'role' => $role ) ) as $user ) {
			$id           = (int) $user->ID;
			$only         = array( $role ) === array_values( (array) $user->roles );
			$alone[ $id ] = ( isset( $alone[ $id ] ) ? $alone[ $id ] : 0 ) + ( $only ? 1 : 0 );
			if ( ! $only ) {
				$mixed[ $id ] = true;
			}
		}
		remove_role( $role );
		if ( $network ) {
			restore_current_blog();
		}
	}

	$revoked = array();
	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		return $revoked;
	}
	foreach ( $alone as $id => $sites_alone ) {
		// On a network, a user who belongs to a site where they did not hold
		// the role, or who runs the network, is not SecureFlow's alone.
		$dedicated = ! isset( $mixed[ $id ] )
			&& ( ! $network || ( count( get_blogs_of_user( $id ) ) === $sites_alone && ! is_super_admin( $id ) ) );
		foreach ( WP_Application_Passwords::get_user_application_passwords( $id ) as $item ) {
			if ( ! $dedicated && ! ruahtech_connector_is_ours( $item, $app_id ) ) {
				continue;
			}
			if ( true === WP_Application_Passwords::delete_application_password( $id, $item['uuid'] ) ) {
				$revoked[ $id ] = ( isset( $revoked[ $id ] ) ? $revoked[ $id ] : 0 ) + 1;
			}
		}
	}
	return $revoked;
}
