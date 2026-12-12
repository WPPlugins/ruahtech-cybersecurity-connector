<?php
/**
 * What Tools → SecureFlow says about this site's connection: whether the role
 * is there, which users hold it, and the Application Passwords each could sign
 * in with. Names and dates only, never a password.
 *
 * Kept apart from the page so it can be tested without WordPress.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether SecureFlow will refuse to connect as this user: an administrator,
 * or one who can install code or manage other users.
 *
 * @param WP_User $user The user.
 * @return bool
 */
function ruahtech_connector_too_powerful( $user ) {
	if ( in_array( 'administrator', (array) $user->roles, true ) ) {
		return true;
	}
	foreach ( RUAHTECH_CONNECTOR_REFUSED_CAPABILITIES as $capability ) {
		if ( user_can( $user, $capability ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The Application Passwords a user could sign in with, newest first: each
 * one's name, when it was made and last used, and whether SecureFlow asked for
 * it through "Approve in WordPress".
 *
 * @param int $user_id The user.
 * @return array<int, array<string, mixed>>
 */
function ruahtech_connector_passwords( $user_id ) {
	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		return array();
	}
	$found = array();
	foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
		$found[] = array(
			'name'     => isset( $item['name'] ) ? (string) $item['name'] : '',
			'created'  => isset( $item['created'] ) ? (int) $item['created'] : 0,
			'lastUsed' => empty( $item['last_used'] ) ? null : (int) $item['last_used'],
			'approved' => isset( $item['app_id'] ) && RUAHTECH_CONNECTOR_APP_ID === $item['app_id'],
		);
	}
	usort(
		$found,
		function ( $a, $b ) {
			return $b['created'] - $a['created'];
		}
	);
	return $found;
}

/**
 * The connection's state on this site.
 *
 * @return array<string, mixed>
 */
function ruahtech_connector_status() {
	$role    = get_role( RUAHTECH_CONNECTOR_ROLE );
	$readers = array();
	$users   = get_users(
		array(
			'role'    => RUAHTECH_CONNECTOR_ROLE,
			'orderby' => 'login',
		)
	);
	foreach ( $users as $user ) {
		$readers[] = array(
			'id'          => (int) $user->ID,
			'login'       => (string) $user->user_login,
			'tooPowerful' => ruahtech_connector_too_powerful( $user ),
			'passwords'   => ruahtech_connector_passwords( (int) $user->ID ),
		);
	}
	return array(
		'role'      => null !== $role && $role->has_cap( RUAHTECH_CONNECTOR_CAPABILITY ),
		'passwords' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
		'readers'   => $readers,
	);
}

/**
 * The checks at the top of Tools → SecureFlow, in the order connecting needs
 * them: the role, a user with it that SecureFlow accepts, an Application
 * Password on that user, and when one was last used. WordPress records Last
 * used at most once a day, as often as SecureFlow reads the site.
 *
 * A reader exists for SecureFlow alone (its role grants nothing else), so any
 * of its passwords counts. Passwords are counted only on readers the viewer
 * may see them for; `password` is null when there are none.
 *
 * @param array<string, mixed> $status  `ruahtech_connector_status()`.
 * @param callable             $may_see Whether the viewer may see a user's passwords, by user id.
 * @return array<string, mixed> `role`, `reader` (bool), `password` (bool|null), `lastUsed` (int|null).
 */
function ruahtech_connector_readiness( $status, $may_see ) {
	$reader   = false;
	$password = null;
	$last     = null;
	foreach ( $status['readers'] as $one ) {
		if ( $one['tooPowerful'] ) {
			continue;
		}
		$reader = true;
		if ( ! call_user_func( $may_see, $one['id'] ) ) {
			continue;
		}
		$password = true === $password || array() !== $one['passwords'];
		foreach ( $one['passwords'] as $item ) {
			if ( null !== $item['lastUsed'] && ( null === $last || $item['lastUsed'] > $last ) ) {
				$last = $item['lastUsed'];
			}
		}
	}
	return array(
		'role'     => $status['role'],
		'reader'   => $reader,
		'password' => $password,
		'lastUsed' => $last,
	);
}
