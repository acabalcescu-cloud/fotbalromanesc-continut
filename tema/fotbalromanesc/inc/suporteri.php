<?php
/**
 * Textele suporterilor: pagina /scrie-pentru-noi/ cu formular, bannerul de invitație și primirea mesajelor.
 * Mesajele devin ciorne (tip „Text de la suporter”) în administrare, cu fotografiile atașate; nu se publică singure.
 *
 * @package fotbalromanesc
 */

defined( 'ABSPATH' ) || exit;

const FR_SUP_MAX_FISIERE = 6;
const FR_SUP_MAX_MB      = 8;

function fr_url_suporteri() {
	return home_url( '/scrie-pentru-noi/' );
}

/* ---------- Tipul de conținut din administrare ---------- */

add_action( 'init', function () {
	register_post_type( 'fr_trimitere', array(
		'labels'          => array(
			'name'          => 'Texte de la suporteri',
			'singular_name' => 'Text de la suporter',
			'edit_item'     => 'Citește textul',
			'all_items'     => 'Toate textele',
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_position'   => 26,
		'menu_icon'       => 'dashicons-megaphone',
		'supports'        => array( 'title', 'editor' ),
		'capability_type' => 'post',
		'map_meta_cap'    => true,
		'has_archive'     => false,
		'rewrite'         => false,
	) );
} );

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'fr-trimitere', 'Datele trimise', 'fr_caseta_trimitere', 'fr_trimitere', 'side', 'high' );
} );

function fr_caseta_trimitere( $post ) {
	$e = get_post_meta( $post->ID, 'fr_email', true );
	echo '<p><b>Echipa:</b> ' . esc_html( get_post_meta( $post->ID, 'fr_echipa', true ) ) . '</p>';
	echo '<p><b>E-mail:</b> <a href="mailto:' . esc_attr( $e ) . '">' . esc_html( $e ) . '</a></p>';
	$fisiere = get_children( array( 'post_parent' => $post->ID, 'post_type' => 'attachment' ) );
	if ( $fisiere ) {
		echo '<p><b>Fișiere atașate:</b></p><ul>';
		foreach ( $fisiere as $f ) {
			echo '<li><a href="' . esc_url( wp_get_attachment_url( $f->ID ) ) . '" target="_blank" rel="noopener">' . esc_html( basename( get_attached_file( $f->ID ) ) ) . '</a></li>';
		}
		echo '</ul>';
	} else {
		echo '<p>Fără fișiere atașate.</p>';
	}
	echo '<p class="description">Pentru publicare: corectează, cere acordul pentru fotografii dacă e cazul și transformă-l într-un articol.</p>';
}

/* ---------- Pagina ---------- */

add_filter( 'template_include', function ( $tpl ) {
	if ( get_query_var( 'fr_suporteri' ) ) {
		status_header( 200 );
		$f = FR_DIR . '/suporteri.php';
		return file_exists( $f ) ? $f : $tpl;
	}
	return $tpl;
} );

add_filter( 'document_title_parts', function ( $p ) {
	if ( get_query_var( 'fr_suporteri' ) ) {
		$p['title'] = 'Scrie pentru Fotbal Românesc';
	}
	return $p;
} );

add_filter( 'pre_get_document_title', function ( $t ) {
	return get_query_var( 'fr_suporteri' ) ? 'Scrie despre echipa ta | ' . get_bloginfo( 'name' ) : $t;
} );

/* ---------- Bannerul ---------- */

/**
 * Invitația către suporteri, pe prima pagină și pe paginile cluburilor.
 */
function fr_banner_suporteri( $club = null ) {
	$echipa = $club instanceof WP_Term ? $club->name : '';
	$url    = $echipa ? add_query_arg( 'echipa', $club->term_id, fr_url_suporteri() ) : fr_url_suporteri();
	ob_start();
	?>
	<aside class="fr-banner-suporteri" aria-labelledby="fr-sup-titlu-<?php echo $club ? (int) $club->term_id : 0; ?>">
		<div class="fr-banner-suporteri__text">
			<p class="fr-banner-suporteri__eticheta">Pentru suporteri</p>
			<h2 class="fr-banner-suporteri__titlu" id="fr-sup-titlu-<?php echo $club ? (int) $club->term_id : 0; ?>"><?php echo $echipa ? esc_html( 'Ai o poveste despre ' . $echipa . '?' ) : 'Echipa ta merită o poveste. Scrie-o tu.'; ?></h2>
			<p>Un meci pe care nu-l uiți, o deplasare, un stadion, o emoție. Nu trebuie să fii scriitor: ajung câteva idei, câteva rânduri despre locul în care ai fost sau despre ce simți pentru echipa ta, plus fotografii, dacă ai. Le citim și le punem la punct împreună.</p>
			<p class="fr-banner-suporteri__mic">Publicăm texte scrise cu bun-simț și în spiritul regulilor presei: fără jigniri, fără ură, fără acuzații fără dovezi.</p>
		</div>
		<a class="fr-buton fr-buton--galben fr-banner-suporteri__buton" href="<?php echo esc_url( $url ); ?>">Trimite-ne textul tău</a>
	</aside>
	<?php
	return ob_get_clean();
}

/* ---------- Primirea mesajelor ---------- */

add_action( 'admin_post_nopriv_fr_suporter', 'fr_primeste_suporter' );
add_action( 'admin_post_fr_suporter', 'fr_primeste_suporter' );

function fr_suporteri_inapoi( $cod ) {
	wp_safe_redirect( add_query_arg( $cod, '1', fr_url_suporteri() ) . ( 'trimis' === $cod ? '#rezultat' : '#formular' ) );
	exit;
}

function fr_primeste_suporter() {
	if ( empty( $_POST['fr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fr_nonce'] ) ), 'fr_suporter' ) ) {
		fr_suporteri_inapoi( 'eroare' );
	}
	// Capcană pentru roboți: câmp ascuns, completat doar de ei; și timp minim de completare.
	$t = isset( $_POST['fr_t'] ) ? (int) $_POST['fr_t'] : 0;
	if ( ! empty( $_POST['fr_site'] ) || $t < 1 || time() - $t < 6 || time() - $t > 2 * DAY_IN_SECONDS ) {
		fr_suporteri_inapoi( 'eroare' );
	}
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$cheie = 'fr_sup_' . md5( $ip . wp_salt() );
	$nr   = (int) get_transient( $cheie );
	if ( $nr >= 4 ) {
		fr_suporteri_inapoi( 'prea_multe' );
	}

	$prenume = sanitize_text_field( wp_unslash( $_POST['prenume'] ?? '' ) );
	$nume    = sanitize_text_field( wp_unslash( $_POST['nume'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$text    = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) );
	$alta    = sanitize_text_field( wp_unslash( $_POST['echipa_alta'] ?? '' ) );
	$club_id = (int) ( $_POST['echipa'] ?? 0 );
	$club    = $club_id ? get_term( $club_id, 'club' ) : null;
	$echipa  = ( $club instanceof WP_Term ) ? $club->name : $alta;

	if ( '' === $prenume || '' === $nume || ! is_email( $email ) || '' === $echipa || mb_strlen( $text ) < 40 || mb_strlen( $text ) > 15000 || empty( $_POST['acord'] ) ) {
		fr_suporteri_inapoi( 'incomplet' );
	}

	$id = wp_insert_post( array(
		'post_type'    => 'fr_trimitere',
		'post_status'  => 'pending',
		'post_title'   => $prenume . ' ' . $nume . ' · ' . $echipa,
		'post_content' => $text,
	), true );
	if ( is_wp_error( $id ) ) {
		fr_suporteri_inapoi( 'eroare' );
	}
	update_post_meta( $id, 'fr_email', $email );
	update_post_meta( $id, 'fr_echipa', $echipa );
	update_post_meta( $id, 'fr_prenume', $prenume );
	update_post_meta( $id, 'fr_nume', $nume );
	set_transient( $cheie, $nr + 1, HOUR_IN_SECONDS );

	// Fișierele: doar imagini, PDF și documente, cel mult FR_SUP_MAX_FISIERE, fiecare sub FR_SUP_MAX_MB.
	$respinse = 0;
	if ( ! empty( $_FILES['fisiere']['name'] ) && is_array( $_FILES['fisiere']['name'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$permise = function () {
			return array(
				'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
				'pdf' => 'application/pdf', 'doc' => 'application/msword',
				'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'odt' => 'application/vnd.oasis.opendocument.text', 'txt' => 'text/plain',
			);
		};
		add_filter( 'upload_mimes', $permise, 99 );
		$total = count( $_FILES['fisiere']['name'] );
		for ( $i = 0; $i < min( $total, FR_SUP_MAX_FISIERE ); $i++ ) {
			if ( UPLOAD_ERR_OK !== (int) $_FILES['fisiere']['error'][ $i ] || ! is_uploaded_file( $_FILES['fisiere']['tmp_name'][ $i ] ) ) {
				if ( UPLOAD_ERR_NO_FILE !== (int) $_FILES['fisiere']['error'][ $i ] ) {
					$respinse++;
				}
				continue;
			}
			if ( $_FILES['fisiere']['size'][ $i ] > FR_SUP_MAX_MB * MB_IN_BYTES ) {
				$respinse++;
				continue;
			}
			$_FILES['fr_unul'] = array(
				'name'     => $_FILES['fisiere']['name'][ $i ],
				'type'     => $_FILES['fisiere']['type'][ $i ],
				'tmp_name' => $_FILES['fisiere']['tmp_name'][ $i ],
				'error'    => $_FILES['fisiere']['error'][ $i ],
				'size'     => $_FILES['fisiere']['size'][ $i ],
			);
			$a = media_handle_upload( 'fr_unul', $id, array(), array( 'test_form' => false, 'mimes' => $permise() ) );
			if ( is_wp_error( $a ) ) {
				$respinse++;
			}
		}
		remove_filter( 'upload_mimes', $permise, 99 );
		if ( $total > FR_SUP_MAX_FISIERE ) {
			$respinse += $total - FR_SUP_MAX_FISIERE;
		}
	}

	$dest = apply_filters( 'fr_suporteri_email', is_email( fr_setare( 'email' ) ) ? fr_setare( 'email' ) : get_option( 'admin_email' ) );
	wp_mail(
		$dest,
		'Text nou de la un suporter: ' . $echipa,
		"A trimis: $prenume $nume ($email)\nEchipa: $echipa\n\nCitește-l în administrare:\n" . admin_url( 'post.php?post=' . $id . '&action=edit' ) . "\n",
		array( 'Reply-To: ' . $email )
	);
	wp_safe_redirect( add_query_arg( array( 'trimis' => '1', 'respinse' => $respinse ), fr_url_suporteri() ) . '#rezultat' );
	exit;
}
