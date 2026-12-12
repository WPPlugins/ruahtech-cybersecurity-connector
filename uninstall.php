<?php
/**
 * Removing the plugin removes the SecureFlow reader role on every site, and
 * revokes the Application Passwords SecureFlow signed in with. Users are kept.
 * The rules are in `includes/cleanup.php`.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/cleanup.php';

ruahtech_connector_cleanup( RUAHTECH_CONNECTOR_ROLE, RUAHTECH_CONNECTOR_APP_ID );
