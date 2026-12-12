<?php
/**
 * Names the plugin and its uninstaller share. WordPress runs `uninstall.php`
 * without loading the plugin, so they live here rather than in the plugin's
 * main file.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * The one thing the SecureFlow user may do beyond `read`.
 *
 * WordPress lists plugins only to a user who may activate them, and every
 * theme only to one who may switch them, so without this plugin SecureFlow's
 * user had to hold both. With it, the user holds this and nothing else.
 */
const RUAHTECH_CONNECTOR_CAPABILITY = 'secureflow_read_inventory';
const RUAHTECH_CONNECTOR_ROLE       = 'secureflow_reader';

/**
 * The id SecureFlow's "Approve in WordPress" gives the Application Passwords
 * it asks for (`SECUREFLOW_WORDPRESS_APP_ID` in `@secureflow/connectors`): how
 * this plugin tells SecureFlow's passwords from any other on the same user.
 */
const RUAHTECH_CONNECTOR_APP_ID = '6b1d3c0e-8f2a-4c5b-9a7e-2d4f6e8a1c3b';

/**
 * What SecureFlow refuses a user for (`WORDPRESS_REFUSED_CAPABILITIES` in
 * `@secureflow/connectors`): holding any of these, a user can change the site
 * or its users, and SecureFlow only needs to read it.
 */
const RUAHTECH_CONNECTOR_REFUSED_CAPABILITIES = array(
	'manage_options',
	'install_plugins',
	'install_themes',
	'edit_plugins',
	'edit_themes',
	'delete_plugins',
	'update_plugins',
	'update_core',
	'create_users',
	'delete_users',
	'promote_users',
	'edit_users',
	'manage_network',
);
