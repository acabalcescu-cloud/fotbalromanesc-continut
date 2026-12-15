<?php
/**
 * SuperLiga la zi: clasament și statistici (goluri, pase, cartonașe, stadioane, spectatori, arbitri, loturi).
 * Statisticile vin din date/statistici-superliga.json (generat de mac/statistici.py), loturile și stadioanele
 * din profilurile cluburilor. Gândită întâi pentru telefon: carduri și tabele care se derulează pe orizontală.
 *
 * @package fotbalromanesc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Statisticile SuperLigii din depozit (cache 30 de minute; ultima variantă bună se păstrează).
 */
function fr_statistici_superliga() {
	$s = get_transient( 'fr_stat_superliga' );
	if ( is_array( $s ) ) {
		return $s;
	}
	$d = fr_repo_json( 'date/statistici-superliga.json' );
	if ( is_wp_error( $d ) || empty( $d['meciuri_analizate'] ) ) {
		$ultim = get_option( 'fr_stat_superliga_ultim' );
		return is_array( $ultim ) ? $ultim : array();
	}
	set_transient( 'fr_stat_superliga', $d, 30 * MINUTE_IN_SECONDS );
	update_option( 'fr_stat_superliga_ultim', $d, false );
	return $d;
}

/**
 * Echipa cu siglă mică și link către pagina clubului.
 */
function fr_echipa_sigla( $nume_date ) {
	$club = fr_club_dupa_nume_date( $nume_date );
	$nume = esc_html( preg_replace( '/^Universitatea /u', 'Univ. ', fr_nume_echipa( $nume_date ) ) );
	$img  = '';
	if ( $club ) {
		$sigla = get_term_meta( $club->term_id, 'fr_sigla', true );
		$img   = $sigla ? '<img src="' . esc_url( $sigla ) . '" alt="" width="20" height="20" loading="lazy" decoding="async"> ' : '';
		$nume  = '<a href="' . esc_url( get_term_link( $club ) ) . '">' . $nume . '</a>';
	}
	return '<span class="fr-ech-sigla">' . $img . $nume . '</span>';
}

function fr_nr( $n, $zec = 0 ) {
	return number_format_i18n( (float) $n, $zec );
}

/**
 * Listă cu bare: [ [ 'nume'=>, 'echipa'=>, 'valoare'=> ], ... ].
 */
function fr_lista_bare( $lista, $max = 10 ) {
	$lista = array_slice( $lista, 0, $max );
	if ( ! $lista ) {
		return '<p class="fr-gol">Încă nu sunt date.</p>';
	}
	$vmax = max( 1, max( array_column( $lista, 'valoare' ) ) );
	$out  = '<ol class="fr-bare fr-bare--clasa">';
	foreach ( $lista as $r ) {
		$out .= '<li><span class="fr-bare__nume"><b>' . esc_html( $r['nume'] ) . '</b><small>' . esc_html( fr_nume_echipa( $r['echipa'] ) ) . '</small></span>'
			. '<span class="fr-bara" aria-hidden="true"><span style="width: ' . (int) round( $r['valoare'] / $vmax * 100 ) . '%"></span></span><b class="fr-bare__val">' . (int) $r['valoare'] . '</b></li>';
	}
	return $out . '</ol>';
}

/**
 * Tabel care se derulează pe orizontală, cu prima coloană fixă. $coloane = [ eticheta => cheie_sortare ].
 */
function fr_tabel_scroll( $antet, $randuri, $clasa = '' ) {
	$out = '<div class="fr-tabel-scroll ' . esc_attr( $clasa ) . '" tabindex="0" role="region" aria-label="Tabel derulabil"><table class="fr-tabel-stat"><thead><tr>';
	foreach ( $antet as $i => $a ) {
		$out .= '<th scope="col"' . ( $i ? ' class="fr-nr"' : '' ) . '>' . esc_html( $a ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( $randuri as $r ) {
		$out .= '<tr>';
		foreach ( $r as $i => $c ) {
			$out .= $i ? '<td class="fr-nr">' . $c . '</td>' : '<th scope="row">' . $c . '</th>';
		}
		$out .= '</tr>';
	}
	return $out . '</tbody></table></div>';
}

/**
 * Cifrele mari din capul paginii.
 */
function fr_cifre_cheie( $cifre ) {
	$out = '<div class="fr-cifre-liga">';
	foreach ( $cifre as $c ) {
		$out .= '<div class="fr-cifra-liga"><b>' . esc_html( $c[0] ) . '</b><span>' . esc_html( $c[1] ) . '</span></div>';
	}
	return $out . '</div>';
}

/**
 * Pagina „SuperLiga la zi”.
 */
function fr_superliga_la_zi( $t, $date ) {
	$s  = fr_statistici_superliga();
	$tt = $s['total'] ?? array();
	$m  = max( 1, (int) ( $tt['meciuri'] ?? 0 ) );
	$ech = $s['echipe'] ?? array();

	// Stadioane + profiluri (capacitate, lot), după numele din date.
	$stad = array();
	$loturi = array();
	foreach ( $s['stadioane'] ?? array() as $echipa => $st ) {
		$club   = fr_club_dupa_nume_date( $echipa );
		$profil = $club ? fr_profil_club( $club ) : array();
		$cap    = (int) ( $profil['stadion']['capacitate'] ?? 0 );
		$medie  = $st['cu_date'] ? $st['total'] / $st['cu_date'] : 0;
		$stad[] = array(
			'echipa' => $echipa, 'nume' => $profil['stadion']['nume'] ?? $st['nume'], 'oras' => $profil['oras'] ?? $st['oras'],
			'cap' => $cap, 'meciuri' => (int) $st['meciuri'], 'total' => (int) $st['total'], 'medie' => $medie,
			'ocupare' => $cap ? $medie / $cap * 100 : 0, 'max' => (int) $st['max'],
		);
		if ( ! empty( $profil['lot'] ) && is_array( $profil['lot'] ) ) {
			$ani = array_filter( array_map( fn( $j ) => (int) ( $j['varsta'] ?? 0 ), $profil['lot'] ) );
			$str = array_filter( $profil['lot'], fn( $j ) => ! empty( $j['nationalitate'] ) && 'România' !== $j['nationalitate'] );
			$loturi[] = array(
				'echipa' => $echipa, 'jucatori' => count( $profil['lot'] ), 'varsta' => $ani ? array_sum( $ani ) / count( $ani ) : 0,
				'straini' => count( $str ), 'antrenor' => $profil['antrenor']['nume'] ?? '', 'antr_nat' => $profil['antrenor']['nationalitate'] ?? '',
			);
		}
	}
	$cu_date = array_filter( $stad, fn( $x ) => $x['medie'] > 0 );
	$total_sp = array_sum( array_column( $stad, 'total' ) );
	$nr_meciuri_sp = array_sum( array_map( fn( $x ) => $x['meciuri'], $cu_date ) );
	$capacitate_tot = array_sum( array_column( $stad, 'cap' ) );

	$gal = (int) ( $tt['galbene'] ?? 0 );
	$ros = (int) ( $tt['rosii_directe'] ?? 0 ) + (int) ( $tt['rosii_2galbene'] ?? 0 );
	$pen = (int) ( $tt['penaltiuri_marcate'] ?? 0 ) + (int) ( $tt['penaltiuri_ratate'] ?? 0 );
	?>
	<div class="fr-la-zi">

	<?php if ( $s ) : ?>
		<section aria-label="Cifre cheie">
			<?php
			echo fr_cifre_cheie( array( // phpcs:ignore WordPress.Security.EscapeOutput
				array( fr_nr( $tt['meciuri'] ?? 0 ), 'meciuri jucate' ),
				array( fr_nr( $tt['goluri'] ?? 0 ), 'goluri' ),
				array( fr_nr( ( $tt['goluri'] ?? 0 ) / $m, 2 ), 'goluri pe meci' ),
				array( fr_nr( $gal / $m, 1 ), 'galbene pe meci' ),
				array( fr_nr( $ros ), 'cartonașe roșii' ),
				array( $total_sp ? fr_nr( $total_sp ) : '—', 'spectatori în total' ),
			) );
			?>
			<p class="fr-nota">Statistici calculate din meciurile jucate în sezonul <?php echo esc_html( fr_sezon() ); ?>, actualizate la <?php echo esc_html( ! empty( $s['actualizat'] ) ? wp_date( 'j.m.Y, H:i', strtotime( $s['actualizat'] ) ) : '—' ); ?>.</p>
		</section>
	<?php endif; ?>

	<section class="fr-card" id="clasament" aria-label="Clasament">
		<?php echo fr_titlu_sectiune( 'Clasament' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php echo fr_tabel_clasament( $date, array( 'complet' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	</section>

	<?php if ( $s ) : ?>

	<div class="fr-la-zi__grila">
		<section class="fr-card" id="golgheteri">
			<?php echo fr_titlu_sectiune( 'Golgheteri' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo fr_lista_bare( $s['golgheteri'] ?? array(), 10 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</section>
		<section class="fr-card" id="pasatori">
			<?php echo fr_titlu_sectiune( 'Pase decisive' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo fr_lista_bare( $s['pasatori'] ?? array(), 10 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</section>
		<section class="fr-card" id="galbene">
			<?php echo fr_titlu_sectiune( 'Cele mai multe galbene' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo fr_lista_bare( $s['galbene_jucatori'] ?? array(), 10 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</section>
		<section class="fr-card" id="rosii">
			<?php echo fr_titlu_sectiune( 'Eliminați' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo fr_lista_bare( $s['rosii_jucatori'] ?? array(), 8 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<p class="fr-nota">Cartonașe roșii directe și după al doilea galben. În total: <?php echo (int) $ros; ?> (<?php echo (int) ( $tt['rosii_directe'] ?? 0 ); ?> directe, <?php echo (int) ( $tt['rosii_2galbene'] ?? 0 ); ?> după două galbene).</p>
		</section>
	</div>

	<section class="fr-card" id="echipe" aria-label="Echipele în cifre">
		<?php echo fr_titlu_sectiune( 'Atac și apărare' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		$rand = array();
		foreach ( $ech as $nume => $e ) {
			$mj = max( 1, (int) $e['meciuri'] );
			$rand[] = array(
				'nume' => $nume, 'gm' => (int) $e['goluri_date'], 'gp' => (int) $e['goluri_primite'], 'mj' => $mj,
				'ng' => (int) ( $e['fara_gol_primit'] ?? 0 ), 'nm' => (int) ( $e['fara_gol_marcat'] ?? 0 ),
			);
		}
		usort( $rand, fn( $a, $b ) => $b['gm'] <=> $a['gm'] );
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'M', 'Goluri date', 'Pe meci', 'Primite', 'Pe meci', 'Porți intacte', 'Fără gol' ),
			array_map( fn( $r ) => array( fr_echipa_sigla( $r['nume'] ), $r['mj'], '<b>' . $r['gm'] . '</b>', fr_nr( $r['gm'] / $r['mj'], 2 ), '<b>' . $r['gp'] . '</b>', fr_nr( $r['gp'] / $r['mj'], 2 ), $r['ng'], $r['nm'] ), $rand )
		);
		?>
		<p class="fr-nota">Porți intacte: meciuri fără gol primit. „Fără gol”: meciuri în care echipa nu a marcat. Tabelul e ordonat după golurile marcate.</p>
	</section>

	<section class="fr-card" id="acasa-deplasare" aria-label="Acasă și în deplasare">
		<?php echo fr_titlu_sectiune( 'Acasă și în deplasare' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		$rand = array();
		foreach ( $ech as $nume => $e ) {
			$ac = max( 1, (int) ( $e['acasa_meciuri'] ?? 0 ) );
			$de = max( 1, (int) ( $e['deplasare_meciuri'] ?? 0 ) );
			$rand[] = array( 'nume' => $nume, 'pa' => (int) ( $e['acasa_puncte'] ?? 0 ), 'pd' => (int) ( $e['deplasare_puncte'] ?? 0 ), 'ac' => $ac, 'de' => $de );
		}
		usort( $rand, fn( $a, $b ) => ( $b['pa'] + $b['pd'] ) <=> ( $a['pa'] + $a['pd'] ) );
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'Puncte acasă', 'Pe meci', 'Puncte în deplasare', 'Pe meci' ),
			array_map( fn( $r ) => array( fr_echipa_sigla( $r['nume'] ), '<b>' . $r['pa'] . '</b>', fr_nr( $r['pa'] / $r['ac'], 2 ), '<b>' . $r['pd'] . '</b>', fr_nr( $r['pd'] / $r['de'], 2 ) ), $rand )
		);
		$g = (int) ( $tt['gazde'] ?? 0 );
		$e = (int) ( $tt['egaluri'] ?? 0 );
		$o = (int) ( $tt['oaspeti'] ?? 0 );
		?>
		<div class="fr-impartire" role="img" aria-label="<?php echo esc_attr( "Victorii gazde $g, egaluri $e, victorii oaspeți $o" ); ?>">
			<span style="flex: <?php echo (int) $g; ?>"><?php echo (int) $g; ?></span><span class="fr-impartire__e" style="flex: <?php echo (int) $e; ?>"><?php echo (int) $e; ?></span><span class="fr-impartire__o" style="flex: <?php echo (int) $o; ?>"><?php echo (int) $o; ?></span>
		</div>
		<p class="fr-nota">Victorii gazde (<?php echo fr_nr( $g / $m * 100 ); ?>%), egaluri (<?php echo fr_nr( $e / $m * 100 ); ?>%), victorii oaspeți (<?php echo fr_nr( $o / $m * 100 ); ?>%). Meciuri 0-0: <?php echo (int) ( $tt['zero_zero'] ?? 0 ); ?>.</p>
	</section>

	<section class="fr-card" id="goluri" aria-label="Golurile">
		<?php echo fr_titlu_sectiune( 'Golurile sezonului' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		$int = $s['goluri_pe_interval'] ?? array();
		$et  = array( '0–15′', '15–30′', '30–45′', '45–60′', '60–75′', '75–90′+' );
		$imax = max( 1, $int ? max( $int ) : 1 );
		?>
		<ol class="fr-bare fr-bare--clasa fr-bare--interval">
			<?php foreach ( $int as $i => $n ) : ?>
				<li><span class="fr-bare__nume"><b><?php echo esc_html( $et[ $i ] ?? '' ); ?></b></span><span class="fr-bara" aria-hidden="true"><span style="width: <?php echo (int) round( $n / $imax * 100 ); ?>%"></span></span><b class="fr-bare__val"><?php echo (int) $n; ?></b></li>
			<?php endforeach; ?>
		</ol>
		<?php
		$r = $s['goluri_pe_repriza'] ?? array( 0, 0 );
		echo fr_cifre_cheie( array( // phpcs:ignore WordPress.Security.EscapeOutput
			array( (int) $r[0], 'în prima repriză' ),
			array( (int) $r[1], 'în repriza a doua' ),
			array( (int) ( $tt['goluri_prelungiri_final'] ?? 0 ), 'în minutele 90+' ),
			array( (int) ( $tt['penaltiuri_marcate'] ?? 0 ) . ' / ' . $pen, 'penalty marcate / acordate' ),
			array( (int) ( $tt['autogoluri'] ?? 0 ), 'autogoluri' ),
		) );
		?>
		<?php if ( ! empty( $s['cel_mai_mare_scor'] ) || ! empty( $s['cele_mai_multe_goluri'] ) ) : ?>
			<ul class="fr-recorduri">
				<?php if ( ! empty( $s['cel_mai_mare_scor'] ) ) : ?><li><b>Cea mai mare diferență:</b> <?php echo esc_html( fr_nume_in_text( $s['cel_mai_mare_scor']['meci'] ) ); ?></li><?php endif; ?>
				<?php if ( ! empty( $s['cele_mai_multe_goluri'] ) ) : ?><li><b>Cele mai multe goluri într-un meci:</b> <?php echo esc_html( fr_nume_in_text( $s['cele_mai_multe_goluri']['meci'] ) ); ?></li><?php endif; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="fr-card" id="disciplina" aria-label="Disciplină">
		<?php echo fr_titlu_sectiune( 'Cartonașe pe echipe' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		$rand = array();
		foreach ( $ech as $nume => $e ) {
			$rand[] = array(
				'nume' => $nume, 'mj' => max( 1, (int) $e['meciuri'] ), 'g' => (int) ( $e['galbene'] ?? 0 ),
				'r' => (int) ( $e['rosii_directe'] ?? 0 ) + (int) ( $e['rosii_2galbene'] ?? 0 ),
				'pm' => (int) ( $e['penaltiuri_marcate'] ?? 0 ), 'pr' => (int) ( $e['penaltiuri_ratate'] ?? 0 ),
			);
		}
		usort( $rand, fn( $a, $b ) => ( $b['g'] + 3 * $b['r'] ) <=> ( $a['g'] + 3 * $a['r'] ) );
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'Galbene', 'Pe meci', 'Roșii', 'Penalty marcate', 'Penalty ratate' ),
			array_map( fn( $r ) => array( fr_echipa_sigla( $r['nume'] ), '<b>' . $r['g'] . '</b>', fr_nr( $r['g'] / $r['mj'], 2 ), $r['r'], $r['pm'], $r['pr'] ), $rand )
		);
		?>
		<p class="fr-nota">Ordonat după galbene și roșii (un roșu cântărește cât trei galbene). Penalty-urile sunt cele executate de echipa respectivă.</p>
	</section>

	<?php if ( $stad ) : ?>
	<section class="fr-card" id="stadioane" aria-label="Stadioane">
		<?php echo fr_titlu_sectiune( 'Stadioane' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		echo fr_cifre_cheie( array( // phpcs:ignore WordPress.Security.EscapeOutput
			array( count( $stad ), 'stadioane în SuperLiga' ),
			array( $capacitate_tot ? fr_nr( $capacitate_tot ) : '—', 'locuri în total' ),
			array( $nr_meciuri_sp ? fr_nr( $total_sp / $nr_meciuri_sp ) : '—', 'spectatori pe meci, în medie' ),
		) );
		$cap_sort = $stad;
		usort( $cap_sort, fn( $a, $b ) => $b['cap'] <=> $a['cap'] );
		?>
		<h3 class="fr-sub">Capacitate</h3>
		<?php
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'Locuri', 'Stadion', 'Oraș' ),
			array_map( fn( $x ) => array( fr_echipa_sigla( $x['echipa'] ), $x['cap'] ? '<b>' . fr_nr( $x['cap'] ) . '</b>' : '—', esc_html( $x['nume'] ), esc_html( $x['oras'] ) ), $cap_sort ),
			'fr-tabel-scroll--text'
		);
		$pr_sort = $cu_date;
		usort( $pr_sort, fn( $a, $b ) => $b['medie'] <=> $a['medie'] );
		?>
		<h3 class="fr-sub">Prezența pe stadioane</h3>
		<?php
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'Medie pe meci', 'Total', 'Meciuri', 'Record', 'Umplere' ),
			array_map( fn( $x ) => array( fr_echipa_sigla( $x['echipa'] ), '<b>' . fr_nr( $x['medie'] ) . '</b>', fr_nr( $x['total'] ), $x['meciuri'], fr_nr( $x['max'] ), $x['ocupare'] ? fr_nr( min( 100, $x['ocupare'] ) ) . '%' : '—' ), $pr_sort )
		);
		?>
		<p class="fr-nota">Spectatorii sunt cifrele oficiale raportate la fiecare meci acasă; media se calculează doar din meciurile cu cifră raportată. „Umplere”: media raportată la capacitatea stadionului.</p>
		<?php if ( ! empty( $s['spectatori_top'] ) ) : ?>
			<h3 class="fr-sub">Cele mai mari prezențe</h3>
			<ol class="fr-top-prezenta">
				<?php foreach ( array_slice( $s['spectatori_top'], 0, 5 ) as $x ) : ?>
					<li><b><?php echo fr_nr( $x['spectatori'] ); ?></b> <span><?php echo esc_html( fr_nume_in_text( $x['meci'] ) ); ?> <small><?php echo esc_html( $x['scor'] . ' · ' . wp_date( 'j.m.Y', strtotime( $x['data'] ) ) ); ?></small></span></li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</section>
	<?php endif; ?>

	<?php if ( ! empty( $s['arbitri'] ) ) : ?>
	<section class="fr-card" id="arbitri" aria-label="Arbitri">
		<?php echo fr_titlu_sectiune( 'Arbitri' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Arbitru', 'Meciuri', 'Galbene', 'Pe meci', 'Roșii', 'Penalty' ),
			array_map( fn( $a ) => array( esc_html( $a['nume'] ), '<b>' . (int) $a['meciuri'] . '</b>', (int) $a['galbene'], fr_nr( $a['galbene'] / max( 1, $a['meciuri'] ), 1 ), (int) $a['rosii'], (int) $a['penaltiuri'] ), array_slice( $s['arbitri'], 0, 20 ) ),
			'fr-tabel-scroll--text'
		);
		?>
		<p class="fr-nota">Arbitrii centrali, după numărul de meciuri conduse în sezon. Penalty: acordate în meciurile lor (marcate sau ratate).</p>
	</section>
	<?php endif; ?>

	<?php if ( $loturi ) : ?>
	<section class="fr-card" id="loturi" aria-label="Loturile">
		<?php echo fr_titlu_sectiune( 'Loturile și antrenorii' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php
		usort( $loturi, fn( $a, $b ) => $a['varsta'] <=> $b['varsta'] );
		echo fr_tabel_scroll( // phpcs:ignore WordPress.Security.EscapeOutput
			array( 'Echipa', 'Vârsta medie', 'Jucători', 'Străini', 'Antrenor' ),
			array_map( fn( $l ) => array( fr_echipa_sigla( $l['echipa'] ), $l['varsta'] ? '<b>' . fr_nr( $l['varsta'], 1 ) . '</b>' : '—', (int) $l['jucatori'], (int) $l['straini'], esc_html( $l['antrenor'] . ( $l['antr_nat'] ? ' (' . $l['antr_nat'] . ')' : '' ) ) ), $loturi ),
			'fr-tabel-scroll--text'
		);
		?>
		<p class="fr-nota">Din profilurile cluburilor: lotul declarat pentru sezonul curent. Ordonat de la cel mai tânăr lot.</p>
	</section>
	<?php endif; ?>

	<?php else : ?>
		<div class="fr-card"><p class="fr-gol">Statisticile SuperLigii apar în curând.</p></div>
	<?php endif; ?>

	</div>
	<?php
}

/**
 * „CS Universitatea Craiova 3-1 FC Rapid 1923” din numele LiveScore, în forma de pe site.
 */
function fr_nume_in_text( $text ) {
	if ( ! preg_match( '/^(.+?)\s+(\d+-\d+)\s+(.+)$/u', $text, $m ) ) {
		if ( preg_match( '/^(.+?)\s+-\s+(.+)$/u', $text, $m ) ) {
			return fr_nume_echipa( $m[1] ) . ' – ' . fr_nume_echipa( $m[2] );
		}
		return $text;
	}
	return fr_nume_echipa( $m[1] ) . ' ' . $m[2] . ' ' . fr_nume_echipa( $m[3] );
}
