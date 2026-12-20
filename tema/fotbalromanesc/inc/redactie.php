<?php
/**
 * Redacția pe cluburi: cele 32 de semnături din date/redactie.json (câte un reporter și un editorialist pentru
 * fiecare club din SuperLiga). Fiecare devine autor WordPress (rol „author”), legat de clubul lui, iar articolele
 * cu „redactor”: „FRxx” în JSON sunt semnate de el. Culoarea fiecărui club se calculează din stemă.
 *
 * @package fotbalromanesc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Datele publice ale redacției (din depozit, păstrate 12 ore; ultima versiune bună rămâne dacă GitHub nu răspunde).
 */
function fr_redactie( $proaspat = false ) {
	$d = $proaspat ? false : get_transient( 'fr_redactie' );
	if ( is_array( $d ) ) {
		return $d;
	}
	$r = fr_setare( 'repo' ) ? fr_repo_json( 'date/redactie.json' ) : new WP_Error( 'fr_fara_repo', '' );
	if ( is_wp_error( $r ) || empty( $r['redactori'] ) ) {
		$d = (array) get_option( 'fr_redactie_ultim', array() );
		set_transient( 'fr_redactie', $d, HOUR_IN_SECONDS );
		return $d;
	}
	update_option( 'fr_redactie_ultim', $r, false );
	set_transient( 'fr_redactie', $r, 12 * HOUR_IN_SECONDS );
	return $r;
}

/** Profilul public FRxx sau null. */
function fr_redactor( $id ) {
	foreach ( (array) ( fr_redactie()['redactori'] ?? array() ) as $r ) {
		if ( strtoupper( (string) $id ) === $r['id'] ) {
			return $r;
		}
	}
	return null;
}

/** ID-ul utilizatorului WordPress pentru FRxx (îl creează dacă lipsește), sau 0. */
function fr_utilizator_redactor( $id ) {
	$r = fr_redactor( $id );
	if ( ! $r ) {
		return 0;
	}
	$gasiti = get_users( array( 'meta_key' => 'fr_redactor', 'meta_value' => $r['id'], 'number' => 1, 'fields' => 'ID' ) );
	$uid    = $gasiti ? (int) $gasiti[0] : 0;
	if ( ! $uid ) {
		$u   = get_user_by( 'login', $r['login'] );
		$uid = $u ? (int) $u->ID : 0;
	}
	$parti = explode( ' ', $r['nume'], 2 );
	$date  = array(
		'display_name' => $r['nume'],
		'nickname'     => $r['nume'],
		'first_name'   => $parti[0],
		'last_name'    => $parti[1] ?? '',
		'description'  => fr_descriere_redactor( $r ),
	);
	if ( ! $uid ) {
		$uid = wp_insert_user( $date + array( 'user_login' => $r['login'], 'user_nicename' => $r['login'], 'user_pass' => wp_generate_password( 32 ), 'role' => 'author' ) );
		if ( is_wp_error( $uid ) ) {
			return 0;
		}
	} else {
		$u = get_userdata( $uid );
		if ( $u && ( $u->display_name !== $date['display_name'] || $u->description !== $date['description'] ) ) {
			wp_update_user( $date + array( 'ID' => $uid ) );
		}
	}
	update_user_meta( $uid, 'fr_redactor', $r['id'] );
	update_user_meta( $uid, 'fr_rol', $r['rol'] );
	update_user_meta( $uid, 'fr_rubrica', $r['rubrica'] );
	update_user_meta( $uid, 'fr_club', $r['club_slug'] );
	return (int) $uid;
}

/** „Reporter pentru Universitatea Craiova. Rubrica „Buletin din Bănie”.” */
function fr_descriere_redactor( $r ) {
	$txt = $r['rol'] . ' FotbalRomanesc.ro pentru ' . $r['club'] . '. Rubrica „' . $r['rubrica'] . '”.';
	if ( fr_setare( 'mentiune_ai' ) ) {
		$txt .= ' Profil editorial generat cu inteligență artificială, verificat de redacție.';
	}
	return $txt;
}

/**
 * Creează sau actualizează autorii și leagă fiecare club de cei doi redactori ai lui (termen: fr_redactori = [reporter, editorialist]).
 */
function fr_sincronizeaza_redactia( $proaspat = true ) {
	$d = fr_redactie( $proaspat );
	if ( empty( $d['redactori'] ) ) {
		return 0;
	}
	$pe_club = array();
	foreach ( $d['redactori'] as $r ) {
		$uid = fr_utilizator_redactor( $r['id'] );
		if ( $uid ) {
			$pe_club[ $r['club_slug'] ][ 'Reporter' === $r['rol'] ? 0 : 1 ] = $uid;
		}
	}
	foreach ( $pe_club as $slug => $ids ) {
		$t = get_term_by( 'slug', $slug, 'club' );
		if ( $t ) {
			ksort( $ids );
			update_term_meta( $t->term_id, 'fr_redactori', array_values( $ids ) );
		}
	}
	update_option( 'fr_redactie_versiune', FR_VERSIUNE, false );
	return count( $d['redactori'] );
}

// La o versiune nouă a temei și o dată pe zi.
add_action( 'init', function () {
	if ( get_option( 'fr_redactie_versiune' ) !== FR_VERSIUNE && ! wp_installing() ) {
		fr_sincronizeaza_redactia();
	}
	if ( ! wp_next_scheduled( 'fr_redactie_zilnic' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'fr_redactie_zilnic' );
	}
}, 30 );
add_action( 'fr_redactie_zilnic', 'fr_sincronizeaza_redactia' );

/** Redactorii clubului: [ WP_User reporter, WP_User editorialist ] (cei care există). */
function fr_redactorii_clubului( $club ) {
	$ids = (array) get_term_meta( $club->term_id, 'fr_redactori', true );
	return array_values( array_filter( array_map( fn( $id ) => get_userdata( (int) $id ), array_filter( $ids ) ) ) );
}

/** Clubul unui autor (WP_Term) sau null. */
function fr_clubul_autorului( $uid ) {
	$slug = get_user_meta( $uid, 'fr_club', true );
	$t    = $slug ? get_term_by( 'slug', $slug, 'club' ) : null;
	return $t instanceof WP_Term ? $t : null;
}

/** Inițialele, pentru cercul autorului (fără fotografii). */
function fr_initiale( $nume ) {
	$p = preg_split( '/\s+/u', trim( $nume ) );
	return mb_strtoupper( mb_substr( $p[0] ?? '', 0, 1 ) . mb_substr( end( $p ) ?: '', 0, 1 ) );
}

/**
 * Culoarea clubului, din stemă: nuanța saturată cea mai frecventă, închisă destul cât textul alb să se citească.
 * Păstrată în fr_culoare (recalculată când se schimbă stema). '' dacă nu se poate.
 */
function fr_culoare_club( $club ) {
	$sigla = (string) get_term_meta( $club->term_id, 'fr_sigla', true );
	$cache = (array) get_term_meta( $club->term_id, 'fr_culoare', true );
	if ( isset( $cache['sigla'], $cache['culoare'] ) && $cache['sigla'] === $sigla ) {
		return $cache['culoare'];
	}
	$culoare = $sigla ? fr_culoare_din_imagine( $sigla ) : '';
	update_term_meta( $club->term_id, 'fr_culoare', array( 'sigla' => $sigla, 'culoare' => $culoare ) );
	return $culoare;
}

function fr_culoare_din_imagine( $url ) {
	if ( ! function_exists( 'imagecreatefromstring' ) ) {
		return '';
	}
	$up   = wp_upload_dir();
	$cale = str_replace( $up['baseurl'], $up['basedir'], strtok( $url, '?' ) );
	$date = file_exists( $cale ) ? file_get_contents( $cale ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$im   = $date ? @imagecreatefromstring( $date ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $im ) {
		return '';
	}
	$w = imagesx( $im );
	$h = imagesy( $im );
	$cos = array();
	for ( $x = 0; $x < $w; $x += max( 1, (int) ( $w / 60 ) ) ) {
		for ( $y = 0; $y < $h; $y += max( 1, (int) ( $h / 60 ) ) ) {
			$c = imagecolorat( $im, $x, $y );
			$a = ( $c >> 24 ) & 0x7F;
			if ( $a > 60 ) {
				continue; // transparent
			}
			$r = ( $c >> 16 ) & 0xFF; $g = ( $c >> 8 ) & 0xFF; $b = $c & 0xFF;
			$max = max( $r, $g, $b ); $min = min( $r, $g, $b );
			if ( $max < 40 || $max - $min < 50 ) {
				continue; // negru, alb, gri
			}
			$k = ( $r >> 5 ) . '-' . ( $g >> 5 ) . '-' . ( $b >> 5 );
			$cos[ $k ][] = array( $r, $g, $b );
		}
	}
	imagedestroy( $im );
	if ( ! $cos ) {
		return '#1B1F2A'; // stemă alb-negru (de exemplu „U” Cluj): un negru cald
	}
	uasort( $cos, fn( $a, $b ) => count( $b ) <=> count( $a ) );
	$grup = reset( $cos );
	$n    = count( $grup );
	$rgb  = array_map( fn( $i ) => array_sum( array_column( $grup, $i ) ) / $n, array( 0, 1, 2 ) );
	// Închidem culoarea până când luminanța permite text alb (contrast ≥ 4.5).
	for ( $i = 0; $i < 20; $i++ ) {
		$lin = array_map( fn( $v ) => ( $v /= 255 ) <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4, $rgb );
		$lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
		if ( 1.05 / ( $lum + 0.05 ) >= 4.5 ) {
			break;
		}
		$rgb = array_map( fn( $v ) => $v * 0.88, $rgb );
	}
	return sprintf( '#%02X%02X%02X', ...array_map( 'round', $rgb ) );
}

/**
 * Antrenorul și lotul clubului (fila „Lot”).
 */
function fr_club_lot( $fr_profil ) {
	?>
	<?php if ( ! empty( $fr_profil['antrenor']['nume'] ) ) : ?>
		<?php $an = $fr_profil['antrenor']; ?>
		<section aria-labelledby="fr-antr-t">
			<h2 class="fr-eticheta-mare" id="fr-antr-t">Antrenor</h2>
			<div class="fr-card">
				<table class="fr-lot"><thead><tr><th scope="col">Nume</th><th scope="col">Vârstă</th><th scope="col">Naționalitate</th></tr></thead>
				<tbody><tr><td><b><?php echo esc_html( $an['nume'] ); ?></b></td><td><?php echo ! empty( $an['varsta'] ) ? (int) $an['varsta'] : '—'; ?></td><td><?php echo esc_html( $an['nationalitate'] ?? '—' ); ?></td></tr></tbody></table>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $fr_profil['lot'] ) && is_array( $fr_profil['lot'] ) ) : ?>
		<section aria-labelledby="fr-lot-t">
			<h2 class="fr-eticheta-mare" id="fr-lot-t">Lot</h2>
			<div class="fr-card">
				<?php foreach ( array( 'portar' => 'Portari', 'fundas' => 'Fundași', 'mijlocas' => 'Mijlocași', 'atacant' => 'Atacanți' ) as $fr_post => $fr_titlu ) : ?>
					<?php $fr_j = array_values( array_filter( $fr_profil['lot'], fn( $j ) => ( $j['post'] ?? '' ) === $fr_post ) ); ?>
					<?php if ( $fr_j ) : ?>
						<h3 class="fr-lot__post"><?php echo esc_html( $fr_titlu ); ?></h3>
						<table class="fr-lot"><thead><tr><th scope="col">Nr.</th><th scope="col">Jucător</th><th scope="col">Vârstă</th><th scope="col">Naționalitate</th></tr></thead><tbody>
						<?php foreach ( $fr_j as $j ) : ?>
							<tr><td class="fr-lot__nr"><?php echo isset( $j['nr'] ) ? (int) $j['nr'] : ''; ?></td><td><b><?php echo esc_html( $j['nume'] ?? '' ); ?></b></td><td><?php echo ! empty( $j['varsta'] ) ? (int) $j['varsta'] : '—'; ?></td><td><?php echo esc_html( $j['nationalitate'] ?? '—' ); ?></td></tr>
						<?php endforeach; ?>
						</tbody></table>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( ! empty( $fr_profil['actualizat'] ) ) : ?><p class="fr-nota">Lot actualizat la <?php echo esc_html( $fr_profil['actualizat'] ); ?>.</p><?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php
}

/** „ · profil editorial AI” lângă semnătură, doar dacă e bifat în setări. */
function fr_mentiune_ai() {
	return fr_setare( 'mentiune_ai' ) ? ' <span class="fr-mentiune-ai">· profil editorial AI</span>' : '';
}

/**
 * Caseta „Redacția clubului”: cei doi redactori, rubricile lor și ultimul text al fiecăruia.
 */
function fr_club_redactia( $club, $redactori ) {
	if ( ! $redactori ) {
		return;
	}
	?>
	<section aria-labelledby="fr-red-t">
		<h2 class="fr-eticheta-mare" id="fr-red-t">Redacția clubului</h2>
		<div class="fr-redactia">
			<?php foreach ( $redactori as $u ) : ?>
				<?php
				$ultim = get_posts( array( 'numberposts' => 1, 'author' => $u->ID, 'tax_query' => array( array( 'taxonomy' => 'club', 'terms' => $club->term_id ) ) ) );
				$ultim = $ultim ?: get_posts( array( 'numberposts' => 1, 'author' => $u->ID ) );
				?>
				<article class="fr-card fr-redactor">
					<a class="fr-redactor__cap" href="<?php echo esc_url( get_author_posts_url( $u->ID ) ); ?>">
						<span class="fr-redactor__initiale" aria-hidden="true"><?php echo esc_html( fr_initiale( $u->display_name ) ); ?></span>
						<span>
							<b class="fr-redactor__nume"><?php echo esc_html( $u->display_name ); ?></b>
							<span class="fr-redactor__rol"><?php echo esc_html( get_user_meta( $u->ID, 'fr_rol', true ) ); ?><?php echo fr_mentiune_ai(); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						</span>
					</a>
					<p class="fr-redactor__rubrica">Rubrica „<?php echo esc_html( get_user_meta( $u->ID, 'fr_rubrica', true ) ); ?>”</p>
					<?php if ( $ultim ) : ?>
						<p class="fr-redactor__ultim"><a href="<?php echo esc_url( get_permalink( $ultim[0] ) ); ?>"><?php echo esc_html( get_the_title( $ultim[0] ) ); ?></a></p>
					<?php else : ?>
						<p class="fr-redactor__ultim fr-gol">Primul text apare în curând.</p>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}


/**
 * Banda cu siglele cluburilor din SuperLiga (sub meniu), în ordinea clasamentului. Cache 1 oră.
 */
function fr_banda_cluburi() {
	$html = get_transient( 'fr_banda_cluburi' );
	if ( false !== $html ) {
		return $html;
	}
	$html = '';
	$t    = get_term_by( 'slug', 'superliga', 'competitie' );
	$d    = $t ? get_option( 'fr_date_' . $t->term_id ) : array();
	if ( $t && ! empty( $d['clasament'] ) ) {
		$cluburi = get_terms( array(
			'taxonomy'   => 'club',
			'hide_empty' => false,
			'meta_key'   => 'fr_competitie',
			'meta_value' => $t->term_id,
		) );
		$cluburi = is_wp_error( $cluburi ) ? array() : $cluburi;
		$vazute  = array();
		foreach ( $d['clasament'] as $r ) {
			$c = $cluburi ? fr_gaseste_club( $r['echipa'], $cluburi ) : null;
			$c = is_object( $c ) ? $c : null;
			if ( ! $c || isset( $vazute[ $c->term_id ] ) ) {
				continue;
			}
			$vazute[ $c->term_id ] = true;
			$sigla = get_term_meta( $c->term_id, 'fr_sigla', true );
			$link  = get_term_link( $c );
			if ( ! $sigla || is_wp_error( $link ) ) {
				continue;
			}
			$html .= '<a href="' . esc_url( $link ) . '" title="' . esc_attr( $c->name ) . '"><img src="' . esc_url( $sigla ) . '" alt="' . esc_attr( $c->name ) . '" width="40" height="40" loading="lazy" decoding="async"></a>';
		}
	}
	if ( $html ) {
		$html = '<nav class="fr-banda-cluburi" aria-label="Cluburile din SuperLiga"><div class="fr-container fr-banda-cluburi__rand">' . $html . '</div></nav>';
	}
	set_transient( 'fr_banda_cluburi', $html, $html ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $html;
}


/**
 * Steagurile federațiilor (naționale): nume în date (engleză) => [cod ISO, nume în română].
 */
function fr_steaguri_nationale() {
	return array(
		'Romania' => array( 'ro', 'România' ), 'Sweden' => array( 'se', 'Suedia' ), 'Poland' => array( 'pl', 'Polonia' ),
		'Estonia' => array( 'ee', 'Estonia' ), 'Bosnia and Herzegovina' => array( 'ba', 'Bosnia și Herțegovina' ),
		'Austria' => array( 'at', 'Austria' ), 'Cyprus' => array( 'cy', 'Cipru' ), 'San Marino' => array( 'sm', 'San Marino' ),
		'Kosovo' => array( 'xk', 'Kosovo' ), 'Moldova' => array( 'md', 'Moldova' ), 'Serbia' => array( 'rs', 'Serbia' ),
		'Bulgaria' => array( 'bg', 'Bulgaria' ), 'Hungary' => array( 'hu', 'Ungaria' ), 'Greece' => array( 'gr', 'Grecia' ),
		'Turkey' => array( 'tr', 'Turcia' ), 'Ukraine' => array( 'ua', 'Ucraina' ), 'Croatia' => array( 'hr', 'Croația' ),
		'Slovenia' => array( 'si', 'Slovenia' ), 'Slovakia' => array( 'sk', 'Slovacia' ), 'Czechia' => array( 'cz', 'Cehia' ),
		'Czech Republic' => array( 'cz', 'Cehia' ), 'Germany' => array( 'de', 'Germania' ), 'France' => array( 'fr', 'Franța' ),
		'Italy' => array( 'it', 'Italia' ), 'Spain' => array( 'es', 'Spania' ), 'Portugal' => array( 'pt', 'Portugalia' ),
		'England' => array( 'gb-eng', 'Anglia' ), 'Scotland' => array( 'gb-sct', 'Scoția' ), 'Wales' => array( 'gb-wls', 'Țara Galilor' ),
		'Netherlands' => array( 'nl', 'Olanda' ), 'Belgium' => array( 'be', 'Belgia' ), 'Switzerland' => array( 'ch', 'Elveția' ),
		'Denmark' => array( 'dk', 'Danemarca' ), 'Norway' => array( 'no', 'Norvegia' ), 'Finland' => array( 'fi', 'Finlanda' ),
		'Iceland' => array( 'is', 'Islanda' ), 'Ireland' => array( 'ie', 'Irlanda' ), 'Northern Ireland' => array( 'gb-nir', 'Irlanda de Nord' ),
		'Albania' => array( 'al', 'Albania' ), 'North Macedonia' => array( 'mk', 'Macedonia de Nord' ), 'Montenegro' => array( 'me', 'Muntenegru' ),
		'Georgia' => array( 'ge', 'Georgia' ), 'Armenia' => array( 'am', 'Armenia' ), 'Azerbaijan' => array( 'az', 'Azerbaidjan' ),
		'Israel' => array( 'il', 'Israel' ), 'Lithuania' => array( 'lt', 'Lituania' ), 'Latvia' => array( 'lv', 'Letonia' ),
		'Belarus' => array( 'by', 'Belarus' ), 'Luxembourg' => array( 'lu', 'Luxemburg' ), 'Malta' => array( 'mt', 'Malta' ),
		'Andorra' => array( 'ad', 'Andorra' ), 'Liechtenstein' => array( 'li', 'Liechtenstein' ), 'Faroe Islands' => array( 'fo', 'Insulele Feroe' ),
		'Kazakhstan' => array( 'kz', 'Kazahstan' ), 'Gibraltar' => array( 'gi', 'Gibraltar' ),
	);
}

/**
 * Echipele unei competiții pentru bandă: din clasament, altfel din meciuri; fără date proprii, din subcompetiții (grupe, categorii).
 * Fiecare element: nume, club (termen sau null), sigla, steag.
 */
function fr_echipe_banda( $t, $adancime = 0 ) {
	$d    = get_option( 'fr_date_' . $t->term_id );
	$nume = array();
	if ( ! empty( $d['clasament'] ) ) {
		$nume = array_column( $d['clasament'], 'echipa' );
	} elseif ( ! empty( $d['meciuri'] ) && count( $d['meciuri'] ) < 80 ) {
		foreach ( $d['meciuri'] as $m ) {
			$nume[] = $m['gazde'];
			$nume[] = $m['oaspeti'];
		}
		$nume = array_values( array_unique( $nume ) );
		sort( $nume );
	}
	$sigle = is_array( $d ) && ! empty( $d['sigle'] ) ? $d['sigle'] : array();
	$out   = array();
	foreach ( $nume as $n ) {
		$out[] = array( 'nume' => $n, 'sigla_date' => $sigle[ $n ] ?? '' );
	}
	if ( ! $out && $adancime < 2 ) {
		$copii = get_terms( array( 'taxonomy' => 'competitie', 'parent' => $t->term_id, 'hide_empty' => false, 'meta_key' => 'fr_ordine', 'orderby' => 'meta_value_num' ) );
		foreach ( is_wp_error( $copii ) ? array() : $copii as $c ) {
			$out = array_merge( $out, fr_echipe_banda( $c, $adancime + 1 ) );
		}
	}
	$steaguri = fr_steaguri_nationale();
	$vazute   = array();
	$rez      = array();
	foreach ( $out as $e ) {
		$club = function_exists( 'fr_club_dupa_nume_date' ) ? fr_club_dupa_nume_date( $e['nume'] ) : null;
		$club = is_object( $club ) ? $club : null;
		$cheie = $club ? 'c' . $club->term_id : 'n' . $e['nume'];
		if ( isset( $vazute[ $cheie ] ) ) {
			continue;
		}
		$vazute[ $cheie ] = true;
		$sigla = $club ? get_term_meta( $club->term_id, 'fr_sigla', true ) : '';
		$sigla = $sigla ?: $e['sigla_date'];
		$steag = '';
		$afis  = $club ? $club->name : $e['nume'];
		if ( ! $club && isset( $steaguri[ $e['nume'] ] ) ) {
			$steag = 'https://flagcdn.com/w80/' . $steaguri[ $e['nume'] ][0] . '.png';
			$afis  = $steaguri[ $e['nume'] ][1];
		}
		$rez[] = array( 'nume' => $afis, 'club' => $club, 'sigla' => $sigla, 'steag' => $steag );
	}
	return $rez;
}

/**
 * Banda cu siglele cluburilor / steagurile federațiilor dintr-o competiție, în antetul paginii. Cache 1 oră.
 * Cluburile au link spre pagina lor; la fără siglă, monogram. Peste 15 echipe: pe 2 rânduri de la 700 px în sus.
 */
function fr_banda_competitie( $t ) {
	if ( ! $t instanceof WP_Term ) {
		return '';
	}
	$cheie = 'fr_banda_comp_' . FR_VERSIUNE . '_' . $t->term_id;
	$html  = get_transient( $cheie );
	if ( false !== $html ) {
		return $html;
	}
	$html = '';
	$n    = 0;
	foreach ( fr_echipe_banda( $t ) as $e ) {
		if ( $e['sigla'] ) {
			$in = '<img src="' . esc_url( $e['sigla'] ) . '" alt="' . esc_attr( $e['nume'] ) . '" width="40" height="40" loading="lazy" decoding="async">';
		} elseif ( $e['steag'] ) {
			$in = '<img class="fr-banda-cluburi__steag" src="' . esc_url( $e['steag'] ) . '" alt="' . esc_attr( $e['nume'] ) . '" width="40" height="28" loading="lazy" decoding="async">';
		} else {
			$cuv = preg_split( '/[\s\-]+/u', trim( preg_replace( '/\((feminin)\)|\b(FC|CS|CSM|ACS|AFC|SC|FK|CSC)\b|\d{4}/u', '', $e['nume'] ) ), -1, PREG_SPLIT_NO_EMPTY );
			$ini = '';
			foreach ( array_slice( $cuv ?: array( $e['nume'] ), 0, 2 ) as $w ) {
				$ini .= mb_strtoupper( mb_substr( $w, 0, 1 ) );
			}
			$in = '<span class="fr-banda-cluburi__mono" aria-hidden="true">' . esc_html( $ini ) . '</span>';
		}
		$link = $e['club'] ? get_term_link( $e['club'] ) : '';
		if ( $link && ! is_wp_error( $link ) ) {
			$html .= '<a href="' . esc_url( $link ) . '" title="' . esc_attr( $e['nume'] ) . '">' . $in . '</a>';
		} else {
			$html .= '<span class="fr-banda-cluburi__fara" title="' . esc_attr( $e['nume'] ) . '">' . $in . '</span>';
		}
		$n++;
	}
	if ( $html && $n > 40 ) { // părinte cu zeci de cluburi (Liga 3): banda rămâne pe seriile ei
		$html = '';
	}
	if ( $html ) {
		$clasa = $n >= 16 ? ' fr-banda-cluburi--2r' : '';
		$html  = '<nav class="fr-banda-cluburi fr-banda-cluburi--liga' . $clasa . '" style="--fr-coloane:' . (int) ceil( $n / 2 ) . '" aria-label="Echipele din ' . esc_attr( $t->name ) . '"><div class="fr-banda-cluburi__rand">' . $html . '</div></nav>';
	}
	set_transient( $cheie, $html, $html ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $html;
}

/**
 * Grupele Cupei României: [ [ 'term' => grupa, 'cluburi' => [termeni club] ], … ].
 */
function fr_cupa_grupe( $cupa ) {
	$out   = array();
	$copii = get_terms( array( 'taxonomy' => 'competitie', 'parent' => $cupa->term_id, 'hide_empty' => false, 'meta_key' => 'fr_ordine', 'orderby' => 'meta_value_num' ) );
	foreach ( is_wp_error( $copii ) ? array() : $copii as $g ) {
		$cl = array();
		foreach ( fr_echipe_banda( $g ) as $e ) {
			if ( $e['club'] ) {
				$cl[ $e['club']->term_id ] = $e['club'];
			}
		}
		if ( $cl ) {
			$out[] = array( 'term' => $g, 'cluburi' => array_values( $cl ) );
		}
	}
	return $out;
}

/**
 * Articolele din Cupa României despre anumite cluburi.
 */
function fr_cupa_articole( $cupa, $club_ids, $per = 6, $pagina = 1 ) {
	return new WP_Query( array(
		'post_type'           => 'post',
		'posts_per_page'      => $per,
		'paged'               => $pagina,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => false,
		'tax_query'           => array(
			'relation' => 'AND',
			array( 'taxonomy' => 'competitie', 'field' => 'term_id', 'terms' => array( $cupa->term_id ) ),
			array( 'taxonomy' => 'club', 'field' => 'term_id', 'terms' => array_map( 'intval', $club_ids ) ),
		),
	) );
}
