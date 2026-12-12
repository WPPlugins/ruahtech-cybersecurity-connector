<?php
/**
 * WordPress's own "Authorize Application" page, when SecureFlow asked for it
 * (#335, SF-CON-I05). WordPress approves as whoever is signed in, and
 * SecureFlow refuses an administrator only after the approval, back in
 * SecureFlow. So the page where the decision is made says it first: who is
 * signed in, by username, and a one-click way to sign in as the SecureFlow
 * reader instead that comes back to the same approval.
 *
 * Kept apart from the hooks so it can be tested without WordPress.
 *
 * @package RuahTechCybersecurityConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * The query arguments WordPress's approval page reads, from the request:
 * sanitized as they are read, and only those four. Read only to choose what
 * the page shows: nothing is saved or changed, so there is no nonce to check.
 *
 * @return array<string, string>
 */
function ruahtech_connector_approval_request() {
	$query = array();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, see above.
	foreach ( array( 'app_name', 'app_id' ) as $name ) {
		if ( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) {
			$query[ $name ] = sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
		}
	}
	foreach ( array( 'success_url', 'reject_url' ) as $name ) {
		if ( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) {
			$query[ $name ] = esc_url_raw( wp_unslash( $_GET[ $name ] ), array( 'https', 'http' ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return $query;
}

/**
 * The query arguments of an approval SecureFlow asked for, sanitized and
 * validated, or null when this approval is for something else. SecureFlow
 * sends its app id; the name is a fallback for a link built by hand.
 *
 * @param array<string, mixed> $query The approval's query arguments.
 * @return array<string, string>|null
 */
function ruahtech_connector_approval_query( $query ) {
	$text     = static function ( $name ) use ( $query ) {
		return isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? sanitize_text_field( $query[ $name ] ) : '';
	};
	$app_id   = $text( 'app_id' );
	$app_name = $text( 'app_name' );
	if ( RUAHTECH_CONNECTOR_APP_ID !== $app_id && 0 !== strpos( $app_name, 'SecureFlow' ) ) {
		return null;
	}
	$kept = array();
	if ( '' !== $app_name ) {
		$kept['app_name'] = $app_name;
	}
	if ( wp_is_uuid( $app_id ) ) {
		$kept['app_id'] = $app_id;
	}
	foreach ( array( 'success_url', 'reject_url' ) as $name ) {
		$url = isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? esc_url_raw( $query[ $name ], array( 'https', 'http' ) ) : '';
		if ( '' !== $url ) {
			$kept[ $name ] = $url;
		}
	}
	return $kept;
}

/**
 * What to tell this user on SecureFlow's approval page, or null when there is
 * nothing to say: they are not one SecureFlow refuses.
 *
 * @param WP_User               $user  The user signed in.
 * @param array<string, string> $query The approval's query arguments.
 * @return array<string, string>|null `login`, and `logout`: the sign-out link
 *                                    that comes back to this approval.
 */
function ruahtech_connector_approval_warning( $user, $query ) {
	if ( ! ruahtech_connector_too_powerful( $user ) ) {
		return null;
	}
	$back = add_query_arg( array_map( 'rawurlencode', $query ), admin_url( 'authorize-application.php' ) );
	return array(
		'login'  => (string) $user->user_login,
		'logout' => wp_logout_url( $back ),
	);
}

/** The warning, as an error notice at the top of the approval page. */
function ruahtech_connector_approval_notice() {
	$warning = isset( $GLOBALS['ruahtech_connector_approval'] ) ? $GLOBALS['ruahtech_connector_approval'] : null;
	if ( null === $warning ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: the username signed in. */
					esc_html__( 'You’re signed in as %s, an administrator (or a user who can install code or manage other users). SecureFlow will refuse this connection. Log out and sign in as secureflow-reader, the user with the SecureFlow reader role, then approve.', 'ruahtech-cybersecurity-connector' ),
					'<strong>' . esc_html( $warning['login'] ) . '</strong>'
				),
				array( 'strong' => array() )
			);
			?>
		</p>
		<p><a class="button button-primary" href="<?php echo esc_url( $warning['logout'] ); ?>"><?php esc_html_e( 'Log out and sign in as secureflow-reader', 'ruahtech-cybersecurity-connector' ); ?></a></p>
	</div>
	<?php
}

/**
 * On `admin_enqueue_scripts`: "Yes, I approve" is hidden from a user
 * SecureFlow will refuse, as an inline style on a style of its own.
 */
function ruahtech_connector_approval_style() {
	wp_register_style( 'ruahtech-connector-approval', false, array(), RUAHTECH_CONNECTOR_VERSION );
	wp_enqueue_style( 'ruahtech-connector-approval' );
	wp_add_inline_style( 'ruahtech-connector-approval', '#approve{display:none}' );
}

/**
 * On `load-authorize-application.php`: decides, before the page is drawn,
 * whether it carries the warning.
 */
function ruahtech_connector_approval_screen() {
	$query = ruahtech_connector_approval_query( ruahtech_connector_approval_request() );
	if ( null === $query || ! is_user_logged_in() ) {
		return;
	}
	$warning = ruahtech_connector_approval_warning( wp_get_current_user(), $query );
	if ( null === $warning ) {
		return;
	}
	$GLOBALS['ruahtech_connector_approval'] = $warning;
	add_action( 'admin_notices', 'ruahtech_connector_approval_notice' );
	add_action( 'admin_enqueue_scripts', 'ruahtech_connector_approval_style' );
}
