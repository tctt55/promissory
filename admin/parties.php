<?php
/**
 * Parties: lenders and borrowers. A company has signers, each with a title
 * that can run to several lines (e.g. "Manager of X GP, LLC," then
 * "General Partner of X, LP").
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** Router for admin.php?page=prom-parties. */
function prom_parties_page() {
	prom_require_cap();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	// phpcs:enable
	echo '<div class="wrap prom">';
	if ( 'new' === $action || ( 'edit' === $action && $id ) ) {
		prom_party_form( 'new' === $action ? 0 : $id );
	} else {
		prom_parties_list();
	}
	echo '</div>';
}

/** How many notes name a party. */
function prom_party_note_count( $id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . prom_table( 'notes' ) . ' WHERE maker_id = %d OR payee_id = %d', $id, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** The list. */
function prom_parties_list() {
	$kinds = prom_choices( 'kind' );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Parties', 'promissory' ); ?></h1>
	<a href="<?php echo esc_url( prom_url( 'prom-parties', array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add party', 'promissory' ); ?></a>
	<hr class="wp-header-end">
	<?php prom_notices(); ?>
	<?php $all = prom_parties( true ); ?>
	<?php if ( ! $all ) : ?>
		<p><?php esc_html_e( 'No parties yet. Add each lender and borrower: a person, or a company with the people who sign for it.', 'promissory' ); ?></p>
		<?php
		return;
	endif;
	?>
	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Kind', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Email', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Signers', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Notes', 'promissory' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $all as $id => $p ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( prom_url( 'prom-parties', array( 'action' => 'edit', 'id' => $id ) ) ); ?>"><strong><?php echo esc_html( $p['name'] ); ?></strong></a></td>
				<td><?php echo esc_html( $kinds[ $p['kind'] ] . ( $p['entity_type'] ? ' · ' . $p['entity_type'] : '' ) ); ?></td>
				<td><?php echo esc_html( $p['email'] ); ?></td>
				<td>
					<?php
					$names = array();
					foreach ( $p['signers'] as $s ) {
						$names[] = $s['name'] . ( $s['title'] ? ' (' . strtok( $s['title'], "\r\n" ) . ')' : '' );
					}
					echo esc_html( implode( '; ', $names ) );
					?>
				</td>
				<td><?php echo (int) prom_party_note_count( $id ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Add / edit a party.
 *
 * @param int $id Party (0 = new).
 */
function prom_party_form( $id ) {
	$p = $id ? prom_party( $id ) : array(
		'kind'        => 'individual',
		'name'        => '',
		'entity_type' => '',
		'address'     => '',
		'email'       => '',
		'phone'       => '',
		'notes'       => '',
		'signers'     => array(),
	);
	if ( ! $p ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Party not found.', 'promissory' ) . '</p></div>';
		return;
	}
	$signers   = array_values( $p['signers'] );
	$signers[] = array(
		'id'    => 0,
		'name'  => '',
		'title' => '',
		'email' => '',
	);
	?>
	<p class="prom-back"><a href="<?php echo esc_url( prom_url( 'prom-parties' ) ); ?>">← <?php esc_html_e( 'Parties', 'promissory' ); ?></a></p>
	<h1><?php echo $id ? esc_html( $p['name'] ) : esc_html__( 'Add a party', 'promissory' ); ?></h1>
	<?php prom_notices(); ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="prom-party-form" data-kind="<?php echo esc_attr( $p['kind'] ); ?>">
		<input type="hidden" name="action" value="prom_party_save">
		<input type="hidden" name="party_id" value="<?php echo (int) $id; ?>">
		<?php wp_nonce_field( 'prom_party_' . $id ); ?>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Kind', 'promissory' ); ?></th><td>
				<?php foreach ( prom_choices( 'kind' ) as $k => $label ) : ?>
					<label style="margin-right:16px"><input type="radio" name="kind" value="<?php echo esc_attr( $k ); ?>" data-prom-kind<?php checked( $p['kind'], $k ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</td></tr>
			<tr><th><label for="prom-name"><?php esc_html_e( 'Legal name', 'promissory' ); ?></label></th><td><input type="text" id="prom-name" name="name" class="regular-text" required maxlength="200" value="<?php echo esc_attr( $p['name'] ); ?>"><p class="description"><?php esc_html_e( 'Exactly as it should appear on the note.', 'promissory' ); ?></p></td></tr>
			<tr data-company><th><?php esc_html_e( 'Entity type', 'promissory' ); ?></th><td><input type="text" name="entity_type" list="prom-entity-types" maxlength="60" value="<?php echo esc_attr( $p['entity_type'] ); ?>">
				<datalist id="prom-entity-types"><option value="LP"><option value="LLC"><option value="Corporation"><option value="Trust"><option value="Partnership"></datalist></td></tr>
			<tr><th><?php esc_html_e( 'Address', 'promissory' ); ?></th><td><textarea name="address" rows="3" class="regular-text"><?php echo esc_textarea( $p['address'] ); ?></textarea></td></tr>
			<tr><th><?php esc_html_e( 'Email', 'promissory' ); ?></th><td><input type="email" name="email" class="regular-text" value="<?php echo esc_attr( $p['email'] ); ?>"><p class="description"><?php esc_html_e( 'Gets the emails about this party\'s notes (signers with an email get them too).', 'promissory' ); ?></p></td></tr>
			<tr><th><?php esc_html_e( 'Phone', 'promissory' ); ?></th><td><input type="text" name="phone" maxlength="40" value="<?php echo esc_attr( $p['phone'] ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Notes', 'promissory' ); ?></th><td><textarea name="notes" rows="2" class="regular-text"><?php echo esc_textarea( $p['notes'] ); ?></textarea></td></tr>
		</table>

		<div data-company>
			<h2><?php esc_html_e( 'Signers', 'promissory' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The people who sign for this company. The title prints under the name on the note, line by line, e.g. "Manager of Example GP, LLC," then "General Partner of Example, LP".', 'promissory' ); ?></p>
			<table class="widefat prom-signers">
				<thead><tr><th><?php esc_html_e( 'Name', 'promissory' ); ?></th><th><?php esc_html_e( 'Title / capacity', 'promissory' ); ?></th><th><?php esc_html_e( 'Email', 'promissory' ); ?></th></tr></thead>
				<tbody data-prom-rows>
				<?php foreach ( $signers as $i => $s ) : ?>
					<tr>
						<td><input type="hidden" name="signers[<?php echo (int) $i; ?>][id]" value="<?php echo (int) $s['id']; ?>"><input type="text" name="signers[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $s['name'] ); ?>" maxlength="200" style="width:100%"></td>
						<td><textarea name="signers[<?php echo (int) $i; ?>][title]" rows="2" style="width:100%"><?php echo esc_textarea( $s['title'] ); ?></textarea></td>
						<td><input type="email" name="signers[<?php echo (int) $i; ?>][email]" value="<?php echo esc_attr( $s['email'] ); ?>" style="width:100%"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="button" class="button" data-prom-add-row><?php esc_html_e( 'Add another signer', 'promissory' ); ?></button> <span class="description"><?php esc_html_e( 'Clear a name to remove that signer.', 'promissory' ); ?></span></p>
		</div>

		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save party', 'promissory' ); ?></button></p>
	</form>

	<?php if ( $id && ! prom_party_note_count( $id ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this party?', 'promissory' ) ) ); ?>);">
			<input type="hidden" name="action" value="prom_party_delete">
			<input type="hidden" name="party_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'prom_party_delete_' . $id ); ?>
			<p><button type="submit" class="button-link prom-danger"><?php esc_html_e( 'Delete this party', 'promissory' ); ?></button></p>
		</form>
	<?php endif; ?>
	<?php
}

/** Save a party. */
function prom_handle_party_save() {
	prom_require_cap();
	$id = isset( $_POST['party_id'] ) ? absint( $_POST['party_id'] ) : 0;
	check_admin_referer( 'prom_party_' . $id );
	$p       = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
	$signers = array();
	foreach ( (array) ( $p['signers'] ?? array() ) as $s ) {
		if ( is_array( $s ) ) {
			$signers[] = array(
				'id'    => absint( $s['id'] ?? 0 ),
				'name'  => sanitize_text_field( $s['name'] ?? '' ),
				'title' => sanitize_textarea_field( $s['title'] ?? '' ),
				'email' => sanitize_email( $s['email'] ?? '' ),
			);
		}
	}
	$new = prom_save_party(
		array(
			'id'          => $id,
			'kind'        => sanitize_key( $p['kind'] ?? '' ),
			'name'        => sanitize_text_field( $p['name'] ?? '' ),
			'entity_type' => sanitize_text_field( $p['entity_type'] ?? '' ),
			'address'     => sanitize_textarea_field( $p['address'] ?? '' ),
			'email'       => sanitize_email( $p['email'] ?? '' ),
			'phone'       => sanitize_text_field( $p['phone'] ?? '' ),
			'notes'       => sanitize_textarea_field( $p['notes'] ?? '' ),
			'signers'     => $signers,
		)
	);
	if ( ! $new ) {
		prom_flash( 'error', __( 'Enter the legal name.', 'promissory' ) );
		prom_go( prom_url( 'prom-parties', array( 'action' => $id ? 'edit' : 'new', 'id' => $id ) ) );
	}
	prom_flash( 'success', __( 'Party saved.', 'promissory' ) );
	prom_go( prom_url( 'prom-parties' ) );
}
add_action( 'admin_post_prom_party_save', 'prom_handle_party_save' );

/** Delete a party no note uses. */
function prom_handle_party_delete() {
	global $wpdb;
	prom_require_cap();
	$id = isset( $_POST['party_id'] ) ? absint( $_POST['party_id'] ) : 0;
	check_admin_referer( 'prom_party_delete_' . $id );
	if ( $id && ! prom_party_note_count( $id ) ) {
		$wpdb->delete( prom_table( 'signers' ), array( 'party_id' => $id ) );
		$wpdb->delete( prom_table( 'parties' ), array( 'id' => $id ) );
		prom_flash( 'success', __( 'Party deleted.', 'promissory' ) );
	}
	prom_go( prom_url( 'prom-parties' ) );
}
add_action( 'admin_post_prom_party_delete', 'prom_handle_party_delete' );
