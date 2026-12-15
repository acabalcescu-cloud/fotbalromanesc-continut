<?php
/**
 * Pagina „Scrie pentru noi”: regulile și formularul pentru suporteri.
 *
 * @package fotbalromanesc
 */

defined( 'ABSPATH' ) || exit;

get_header();

$fr_trimis   = isset( $_GET['trimis'] ); // phpcs:ignore WordPress.Security.NonceVerification
$fr_respinse = isset( $_GET['respinse'] ) ? (int) $_GET['respinse'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
$fr_eroare   = '';
foreach ( array( 'incomplet' => 'Mai avem nevoie de câteva date: completează numele, adresa de e-mail, echipa și un text de cel puțin câteva rânduri, apoi bifează acordul.', 'prea_multe' => 'Ai trimis deja mai multe texte într-o oră. Revino puțin mai târziu.', 'eroare' => 'Trimiterea nu a reușit. Reîncearcă peste câteva momente.' ) as $k => $msg ) {
	if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$fr_eroare = $msg;
	}
}
$fr_cluburi = get_terms( array( 'taxonomy' => 'club', 'hide_empty' => false, 'orderby' => 'name' ) );
$fr_cluburi = is_wp_error( $fr_cluburi ) ? array() : $fr_cluburi;
$fr_sel     = isset( $_GET['echipa'] ) ? (int) $_GET['echipa'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
?>
<main id="continut" class="fr-container fr-suporteri">
	<header class="fr-suporteri__cap">
		<p class="fr-banner-suporteri__eticheta">Pentru suporteri</p>
		<h1 class="fr-titlu-mare">Scrie despre echipa ta</h1>
		<p class="fr-suporteri__intro">Îți iubești echipa și ai ceva de spus despre ea? Un meci de neuitat, o deplasare, atmosfera de la stadion, o amintire din copilărie, ce simți când intră echipa pe teren. Nu trebuie să fii scriitor. Ajung câteva idei, o descriere a locului în care ai fost sau a ceea ce simți, plus fotografii, dacă ai. Restul punem la punct împreună.</p>
	</header>

	<?php if ( $fr_trimis ) : ?>
		<div class="fr-card fr-suporteri__mesaj fr-suporteri__mesaj--ok" id="rezultat" role="status">
			<h2 class="fr-titlu-sectiune">Mulțumim, am primit textul tău</h2>
			<p>Îl citim și te contactăm pe adresa de e-mail lăsată, de obicei în câteva zile. Dacă îl publicăm, îți arătăm înainte varianta finală.</p>
			<?php if ( $fr_respinse > 0 ) : ?><p><b><?php echo (int) $fr_respinse; ?> fișier(e) nu au putut fi atașate</b> (tip nepermis sau prea mare). Poți să ni le trimiți din nou, la un alt text, sau să le adaugi când te contactăm.</p><?php endif; ?>
			<p><a class="fr-buton fr-buton--mic" href="<?php echo esc_url( home_url( '/' ) ); ?>">Înapoi la știri</a></p>
		</div>
	<?php else : ?>

	<div class="fr-suporteri__rand">
		<section class="fr-card fr-suporteri__reguli" aria-labelledby="fr-reguli-t">
			<h2 class="fr-titlu-sectiune" id="fr-reguli-t">Cum publicăm</h2>
			<ul>
				<li><b>Bun-simț înainte de toate.</b> Fără insulte, limbaj vulgar, jigniri la adresa jucătorilor, arbitrilor sau a altor suporteri, fără discriminare, fără îndemn la ură sau violență.</li>
				<li><b>Fapte și păreri, separate.</b> Spune ce ai văzut și trăit; părerea ta e binevenită, dar nu publicăm acuzații fără dovezi și nici date personale ale altor oameni.</li>
				<li><b>Pozele.</b> Trimite fotografii făcute de tine sau cu acordul celui care le-a făcut. Persoanele din imagini nu trebuie să fie puse într-o lumină nepotrivită; pentru minori avem nevoie de acordul părinților.</li>
				<li><b>Citim și, la nevoie, corectăm.</b> Putem scurta textul, îndrepta greșelile și cere lămuriri. Decidem noi dacă și când îl publicăm, iar tu primești varianta finală înainte.</li>
				<li><b>Semnătura.</b> Publicăm cu numele tău sau cu inițialele, cum preferi. Adresa de e-mail nu apare niciodată pe site.</li>
			</ul>
		</section>

		<section class="fr-card fr-suporteri__formular" id="formular" aria-labelledby="fr-form-t">
			<h2 class="fr-titlu-sectiune" id="fr-form-t">Trimite textul tău</h2>
			<?php if ( $fr_eroare ) : ?><p class="fr-suporteri__mesaj fr-suporteri__mesaj--eroare" role="alert"><?php echo esc_html( $fr_eroare ); ?></p><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="fr_suporter">
				<?php wp_nonce_field( 'fr_suporter', 'fr_nonce' ); ?>
				<input type="hidden" name="fr_t" value="<?php echo (int) time(); ?>">
				<p class="fr-suporteri__capcana" aria-hidden="true"><label>Nu completa acest câmp <input type="text" name="fr_site" tabindex="-1" autocomplete="off"></label></p>

				<div class="fr-camp-2">
					<p><label for="fr-prenume">Prenume *</label><input id="fr-prenume" name="prenume" type="text" required autocomplete="given-name" maxlength="80"></p>
					<p><label for="fr-nume">Nume *</label><input id="fr-nume" name="nume" type="text" required autocomplete="family-name" maxlength="80"></p>
				</div>
				<p><label for="fr-email">Adresa ta de e-mail * <small>(ca să te putem contacta; nu o publicăm)</small></label><input id="fr-email" name="email" type="email" required autocomplete="email" inputmode="email"></p>
				<p><label for="fr-echipa">Echipa ta favorită *</label>
					<select id="fr-echipa" name="echipa">
						<option value="0">Altă echipă (o scrii mai jos)</option>
						<?php foreach ( $fr_cluburi as $c ) : ?>
							<option value="<?php echo (int) $c->term_id; ?>"<?php selected( $fr_sel, $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p><label for="fr-alta">Dacă echipa nu e în listă, scrie-i numele</label><input id="fr-alta" name="echipa_alta" type="text" maxlength="120"></p>
				<p><label for="fr-text">Textul tău * <small>(chiar și câteva idei sau rânduri sunt de ajuns)</small></label><textarea id="fr-text" name="text" rows="9" required minlength="40" maxlength="15000" placeholder="Unde ai fost? Ce ai simțit? Ce s-a întâmplat? Scrie așa cum ai povesti unui prieten."></textarea></p>
				<p><label for="fr-fisiere">Fotografii sau documente <small>(opțional: imagini, PDF, Word; cel mult <?php echo (int) FR_SUP_MAX_FISIERE; ?> fișiere, fiecare sub <?php echo (int) FR_SUP_MAX_MB; ?> MB)</small></label>
					<input id="fr-fisiere" name="fisiere[]" type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif,.pdf,.doc,.docx,.odt,.txt"></p>
				<p class="fr-acord"><label><input type="checkbox" name="acord" value="1" required> Am citit regulile de mai sus. Textul și fotografiile îmi aparțin sau am acordul autorului, iar redacția poate să le publice, după verificare și eventuale corecturi. Sunt de acord să fiu contactat(ă) pe adresa de e-mail dată. *</label></p>
				<p><button class="fr-buton fr-buton--galben" type="submit">Trimite textul</button></p>
			</form>
		</section>
	</div>
	<?php endif; ?>
</main>
<?php
get_footer();
