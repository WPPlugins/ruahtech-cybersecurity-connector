<?php
/**
 * What SecureFlow is told about this site: versions, and nothing else.
 *
 * WordPress core, PHP, and each plugin and theme by slug and version, whether
 * it is active, and whether WordPress already knows of an update for it; the
 * drop-ins by file; and when WordPress last checked for updates. That is what
 * matching against published vulnerabilities needs, and it is all this plugin
 * reads. No posts, no users, no settings, no file contents.
 *
 * Kept apart from the plugin's wiring so it can be tested without WordPress.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

/** The shape version of the inventory, for SecureFlow to read it by. */
const RUAHTECH_CONNECTOR_SCHEMA = 1;

/**
 * A plugin's slug from its file: `akismet/akismet.php` is `akismet`, and a
 * single-file plugin such as `hello.php` is `hello`. The slug is what
 * WordPress.org and vulnerability databases name a plugin by.
 *
 * @param string $file Plugin file, relative to the plugins directory.
 * @return string
 */
function ruahtech_connector_plugin_slug( $file ) {
	$dir = dirname( $file );
	return '.' === $dir ? basename( $file, '.php' ) : $dir;
}

/**
 * The version an update would bring, from one of WordPress's update caches,
 * or null when it knows of none. The caches are read, never refreshed: this
 * makes no request of its own.
 *
 * @param mixed  $transient The value of `update_plugins` or `update_themes`.
 * @param string $key       Plugin file or theme stylesheet.
 * @return string|null
 */
function ruahtech_connector_update_for( $transient, $key ) {
	if ( ! is_object( $transient ) || ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
		return null;
	}
	if ( ! isset( $transient->response[ $key ] ) ) {
		return null;
	}
	$update = $transient->response[ $key ];
	$new    = is_object( $update ) ? ( isset( $update->new_version ) ? $update->new_version : null )
		: ( is_array( $update ) && isset( $update['new_version'] ) ? $update['new_version'] : null );
	return null === $new ? null : (string) $new;
}

/**
 * The plugins: ordinary ones, then must-use ones, which WordPress runs on
 * every request and lists separately.
 *
 * @return array<int, array<string, mixed>>
 */
function ruahtech_connector_plugins() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$updates = get_site_transient( 'update_plugins' );
	$network = function_exists( 'is_multisite' ) && is_multisite();
	$found   = array();

	foreach ( get_plugins() as $file => $data ) {
		$found[] = array(
			'slug'            => ruahtech_connector_plugin_slug( $file ),
			'name'            => isset( $data['Name'] ) ? (string) $data['Name'] : '',
			'version'         => isset( $data['Version'] ) ? (string) $data['Version'] : '',
			'active'          => is_plugin_active( $file ) || ( $network && is_plugin_active_for_network( $file ) ),
			'mustUse'         => false,
			'updateAvailable' => ruahtech_connector_update_for( $updates, $file ),
		);
	}

	if ( function_exists( 'get_mu_plugins' ) ) {
		foreach ( get_mu_plugins() as $file => $data ) {
			$found[] = array(
				'slug'            => ruahtech_connector_plugin_slug( $file ),
				'name'            => isset( $data['Name'] ) ? (string) $data['Name'] : '',
				'version'         => isset( $data['Version'] ) ? (string) $data['Version'] : '',
				'active'          => true,
				'mustUse'         => true,
				'updateAvailable' => null,
			);
		}
	}

	return $found;
}

/**
 * The themes. A child theme's parent is active too: its code runs.
 *
 * @return array<int, array<string, mixed>>
 */
function ruahtech_connector_themes() {
	$updates = get_site_transient( 'update_themes' );
	$running = array( get_stylesheet(), get_template() );
	$found   = array();

	foreach ( wp_get_themes() as $stylesheet => $theme ) {
		$found[] = array(
			'slug'            => (string) $stylesheet,
			'name'            => (string) $theme->get( 'Name' ),
			'version'         => (string) $theme->get( 'Version' ),
			'active'          => in_array( $stylesheet, $running, true ),
			'updateAvailable' => ruahtech_connector_update_for( $updates, $stylesheet ),
		);
	}

	return $found;
}

/**
 * WordPress core's version, and the one an update would bring.
 *
 * @return array<string, string|null>
 */
function ruahtech_connector_core() {
	$updates = get_site_transient( 'update_core' );
	$newer   = null;
	if ( is_object( $updates ) && isset( $updates->updates ) && is_array( $updates->updates ) ) {
		foreach ( $updates->updates as $offer ) {
			if ( is_object( $offer ) && isset( $offer->response, $offer->current ) && 'upgrade' === $offer->response ) {
				$newer = (string) $offer->current;
				break;
			}
		}
	}
	return array(
		'version'         => (string) get_bloginfo( 'version' ),
		'updateAvailable' => $newer,
	);
}

/**
 * Drop-ins: files in wp-content that replace part of WordPress itself, such
 * as `object-cache.php`, `advanced-cache.php` and `db.php`. They run on every
 * request, yet WordPress lists them as neither plugins nor must-use plugins.
 * A drop-in has no slug, so it is reported by file, name and version.
 *
 * @return array<int, array<string, string>>
 */
function ruahtech_connector_dropins() {
	if ( ! function_exists( 'get_dropins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$found = array();
	foreach ( get_dropins() as $file => $data ) {
		$found[] = array(
			'file'    => (string) $file,
			'name'    => isset( $data['Name'] ) ? (string) $data['Name'] : '',
			'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
		);
	}
	return $found;
}

/**
 * When WordPress last asked WordPress.org for updates, from each update
 * cache. `updateAvailable` is only as current as this: WP-Cron refreshes the
 * caches about twice a day on a site with visitors, but on a quiet site, or
 * with WP-Cron off, they can be days old.
 *
 * @return array<string, string|null> ISO 8601, or null where a cache has never been filled.
 */
function ruahtech_connector_updates_checked() {
	$checked = array();
	$caches  = array(
		'core'    => 'update_core',
		'plugins' => 'update_plugins',
		'themes'  => 'update_themes',
	);
	foreach ( $caches as $key => $name ) {
		$cache           = get_site_transient( $name );
		$at              = is_object( $cache ) && isset( $cache->last_checked ) && is_numeric( $cache->last_checked )
			? (int) $cache->last_checked
			: 0;
		$checked[ $key ] = $at > 0 ? gmdate( 'c', $at ) : null;
	}
	return $checked;
}

/**
 * The whole inventory, as SecureFlow reads it.
 *
 * Schema 1 grows only by fields an older SecureFlow ignores: 1.0.1 added
 * `dropins` and `updatesCheckedAt`. A change an older SecureFlow could
 * misread would be schema 2, shipped only after SecureFlow reads it.
 *
 * @return array<string, mixed>
 */
function ruahtech_connector_inventory() {
	return array(
		'schema'           => RUAHTECH_CONNECTOR_SCHEMA,
		'connector'        => RUAHTECH_CONNECTOR_VERSION,
		'wordpress'        => ruahtech_connector_core(),
		// The version PHP itself reports. A distribution build may carry a
		// security fix its version number does not show (Ubuntu's
		// `8.1.2-1ubuntu2.19`), so this is evidence, not a verdict.
		'php'              => PHP_VERSION,
		'plugins'          => ruahtech_connector_plugins(),
		'themes'           => ruahtech_connector_themes(),
		'dropins'          => ruahtech_connector_dropins(),
		'updatesCheckedAt' => ruahtech_connector_updates_checked(),
		'readAt'           => gmdate( 'c' ),
	);
}
