<?php
/**
 * Ficha de remate.
 *
 * Sustituye el contenido de Neve solo para las entradas de inmuebles.
 * El edicto sigue saliendo por the_content(), de modo que WooCommerce
 * Memberships controla el acceso sin duplicar reglas.
 *
 * Solo se muestran datos que existen en el remate: tipo, ubicación,
 * precio base, avalúo, descuento y fecha.
 *
 * @package Neve_Remates
 */

defined( 'ABSPATH' ) || exit;

$rj_id = (int) get_the_ID();

if ( ! function_exists( 'ri_get' ) || ! rj_es_ficha_remate( $rj_id ) ) {
	include get_template_directory() . '/template-parts/content-single.php';
	return;
}

$rj_precio = (int) ri_get( $rj_id, 'precio', 0 );
$rj_avaluo = (int) ri_get( $rj_id, 'avaluo', 0 );
$rj_fecha  = (string) ri_get( $rj_id, 'fecha' );
$rj_tipo   = (string) ri_get( $rj_id, 'tipo' );
$rj_ciudad = (string) ri_get( $rj_id, 'ciudad' );
$rj_depto  = (string) ri_get( $rj_id, 'departamento' );
$rj_titulo = get_the_title();

/*
 * Mientras la migración llena los campos, la ficha se alimenta del título:
 * "Casa en Soacha, Cundinamarca. Base Licitación $93.912.000 el 12 de mayo de 2027".
 * En cuanto exista el meta del plugin, este bloque no hace nada.
 */
if ( ! $rj_precio && preg_match( '/Base\s+Licitaci[oó]n:?\s*\$?\s*([\d\.]+)/iu', $rj_titulo, $rj_m ) ) {
	$rj_precio = (int) str_replace( '.', '', $rj_m[1] );
}

if ( ! $rj_fecha && preg_match( '/\bel\s+(\d{1,2})\s+de\s+([a-záéíóú]+)\s+de\s+(\d{4})/iu', $rj_titulo, $rj_m ) ) {
	$rj_meses = array(
		'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
		'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
		'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
	);
	$rj_mes = $rj_meses[ strtolower( $rj_m[2] ) ] ?? 0;
	if ( $rj_mes ) {
		$rj_fecha = sprintf( '%04d-%02d-%02d', (int) $rj_m[3], $rj_mes, (int) $rj_m[1] );
	}
}

if ( ( ! $rj_tipo || ! $rj_ciudad ) && preg_match( '/^\s*(.+?)\s+en\s+(.+?)(?:\.\s*Base\s+Licitaci|\s*,\s*Base\s+Licitaci)/iu', $rj_titulo, $rj_m ) ) {
	$rj_tipos = array(
		'casa' => 'Casa', 'apartamento' => 'Apartamento', 'lote' => 'Lote',
		'finca' => 'Finca', 'carro' => 'Carro', 'moto' => 'Moto',
		'parqueadero' => 'Parqueadero', 'local' => 'Local', 'oficina' => 'Oficina',
		'bodega' => 'Bodega',
	);

	if ( ! $rj_tipo ) {
		$rj_clave = strtolower( strtok( trim( $rj_m[1] ), ' ' ) );
		$rj_tipo  = $rj_tipos[ $rj_clave ] ?? 'Inmueble';
	}

	if ( ! $rj_ciudad ) {
		$rj_partes = array_map( 'trim', explode( ',', rtrim( $rj_m[2], '.' ) ) );
		$rj_ciudad = $rj_partes[0] ?? '';
		if ( ! $rj_depto && ! empty( $rj_partes[1] ) ) {
			$rj_depto = $rj_partes[1];
		}
	}
}

$rj_dias    = $rj_fecha ? ri_dias( $rj_fecha ) : null;
$rj_desc    = ri_descuento( $rj_id );
$rj_url     = apply_filters( 'rj_url_membresia', home_url( '/membresias/' ) );
$rj_urgencia = $rj_fecha ? ri_urgencia( $rj_fecha ) : '';
$rj_urg_clase = $rj_fecha ? ri_urgencia_clase( $rj_fecha ) : '';

$rj_ubicacion = trim( implode( ' · ', array_filter( array( $rj_ciudad, $rj_depto ) ) ) );

$rj_restricted = function_exists( 'wc_memberships_is_post_content_restricted' )
	&& wc_memberships_is_post_content_restricted( $rj_id );

// Cuenta atrás en número grande: días si faltan pocos, meses en el resto.
$rj_count_num  = '';
$rj_count_unit = '';
if ( null !== $rj_dias && $rj_dias > 0 ) {
	if ( $rj_dias <= 45 ) {
		$rj_count_num  = (string) $rj_dias;
		$rj_count_unit = 1 === $rj_dias ? 'día' : 'días';
	} else {
		$rj_meses      = max( 1, (int) round( $rj_dias / 30.44 ) );
		$rj_count_num  = (string) $rj_meses;
		$rj_count_unit = 1 === $rj_meses ? 'mes' : 'meses';
	}
}

// Relación base / avalúo para la barra de valor.
$rj_pct    = ( $rj_avaluo > 0 && $rj_precio > 0 )
	? max( 0, min( 100, (int) round( $rj_precio / $rj_avaluo * 100 ) ) )
	: 0;
$rj_ahorro = $rj_avaluo > $rj_precio ? $rj_avaluo - $rj_precio : 0;
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'rj-ficha-wrap' ); ?>>

	<nav class="rj-crumbs" aria-label="Ruta de navegación">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">Inicio</a><span>/</span>
		<a href="<?php echo esc_url( home_url( '/casas/' ) ); ?>">Remates</a><span>/</span>
		<?php echo esc_html( $rj_tipo ? $rj_tipo : 'Inmueble' ); ?>
	</nav>

	<div class="rj-dossier">

		<header class="rj-dossier__head">
			<p class="rj-kicker">Remate judicial</p>
			<h1 class="rj-dossier__title"><?php echo esc_html( $rj_titulo ); ?></h1>
			<?php if ( $rj_tipo || $rj_ubicacion || '' !== $rj_urgencia ) : ?>
				<div class="rj-dossier__meta">
					<?php if ( $rj_tipo ) : ?>
						<span class="rj-badge"><?php echo esc_html( $rj_tipo ); ?></span>
					<?php endif; ?>
					<?php if ( $rj_ubicacion ) : ?>
						<span class="rj-badge"><?php echo esc_html( $rj_ubicacion ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $rj_urgencia ) : ?>
						<span class="rj-urg<?php echo $rj_urg_clase ? ' rj-urg--' . esc_attr( $rj_urg_clase ) : ''; ?>">
							<?php echo esc_html( $rj_urgencia ); ?>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</header>

		<div class="rj-axes">

			<section class="rj-axis rj-axis--money" aria-label="Precio del remate">
				<p class="rj-axis__label">Base de licitación</p>
				<?php if ( $rj_precio ) : ?>
					<p class="rj-price"><?php echo esc_html( ri_precio( $rj_precio ) ); ?></p>
				<?php endif; ?>

				<?php if ( $rj_avaluo > $rj_precio ) : ?>
					<p class="rj-avaluo">
						Avalúo <s><?php echo esc_html( ri_precio( $rj_avaluo ) ); ?></s>
						<?php if ( null !== $rj_desc ) : ?>
							<span class="rj-off">−<?php echo esc_html( (string) $rj_desc ); ?>%</span>
						<?php endif; ?>
					</p>

					<?php if ( $rj_pct ) : ?>
						<div class="rj-valuebar">
							<div class="rj-valuebar__top">
								<span>Base frente al avalúo</span>
								<strong><?php echo esc_html( (string) $rj_pct ); ?>%</strong>
							</div>
							<div class="rj-valuebar__track">
								<span class="rj-valuebar__fill" style="width:<?php echo esc_attr( (string) $rj_pct ); ?>%"></span>
							</div>
							<div class="rj-valuebar__legend">
								<span>Base <?php echo esc_html( ri_precio( $rj_precio ) ); ?></span>
								<span>Avalúo <?php echo esc_html( ri_precio( $rj_avaluo ) ); ?></span>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( $rj_ahorro ) : ?>
						<p class="rj-save">
							Está <?php echo esc_html( ri_precio( $rj_ahorro ) ); ?> por debajo del avalúo.
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<section class="rj-axis rj-axis--time" aria-label="Fecha del remate">
				<p class="rj-axis__label">Audiencia de remate</p>
				<?php if ( $rj_fecha ) : ?>
					<p class="rj-date"><?php echo esc_html( ri_fecha( $rj_fecha ) ); ?></p>
					<?php if ( '' !== $rj_count_num ) : ?>
						<p class="rj-count">
							<span class="rj-count__num"><?php echo esc_html( $rj_count_num ); ?></span>
							<span class="rj-count__unit"><?php echo esc_html( $rj_count_unit ); ?></span>
						</p>
					<?php endif; ?>
				<?php endif; ?>

				<a class="rj-btn rj-btn--primary rj-btn--block" href="<?php echo esc_url( $rj_url ); ?>">
					Ver cómo participar
				</a>

				<p class="rj-axis__note">
					Fecha publicada en el edicto. Puede cambiar por aplazamiento o suspensión.
				</p>
			</section>

		</div>

		<div class="rj-sheet">

			<?php if ( $rj_tipo ) : ?>
				<section class="rj-sheet__col">
					<p class="rj-sheet__num">01</p>
					<h2 class="rj-sheet__title">El inmueble</h2>
					<dl class="rj-sheet__list">
						<div><dt>Tipo</dt><dd><?php echo esc_html( $rj_tipo ); ?></dd></div>
					</dl>
				</section>
			<?php endif; ?>

			<?php if ( $rj_ciudad || $rj_depto ) : ?>
				<section class="rj-sheet__col">
					<p class="rj-sheet__num">02</p>
					<h2 class="rj-sheet__title">La ubicación</h2>
					<dl class="rj-sheet__list">
						<?php if ( $rj_ciudad ) : ?>
							<div><dt>Ciudad</dt><dd><?php echo esc_html( $rj_ciudad ); ?></dd></div>
						<?php endif; ?>
						<?php if ( $rj_depto ) : ?>
							<div><dt>Departamento</dt><dd><?php echo esc_html( $rj_depto ); ?></dd></div>
						<?php endif; ?>
					</dl>
				</section>
			<?php endif; ?>

			<section class="rj-sheet__col">
				<p class="rj-sheet__num">03</p>
				<h2 class="rj-sheet__title">El proceso</h2>
				<dl class="rj-sheet__list">
					<div><dt>Modalidad</dt><dd>Remate judicial</dd></div>
					<?php if ( null !== $rj_desc ) : ?>
						<div><dt>Descuento</dt><dd><?php echo esc_html( (string) $rj_desc ); ?>% sobre el avalúo</dd></div>
					<?php endif; ?>
					<?php if ( '' !== $rj_urgencia ) : ?>
						<div><dt>Estado</dt><dd><?php echo esc_html( $rj_urgencia ); ?></dd></div>
					<?php endif; ?>
				</dl>
			</section>

		</div>

		<section class="rj-doc" id="expediente">
			<div class="rj-doc__head">
				<div>
					<p class="rj-sheet__num">04</p>
					<h2 class="rj-doc__title">El expediente</h2>
				</div>
				<?php if ( $rj_restricted ) : ?>
					<span class="rj-doc__tag">Con membresía</span>
				<?php endif; ?>
			</div>
			<div class="rj-doc__body">
				<?php the_content(); ?>
			</div>
			<?php if ( $rj_restricted ) : ?>
				<p class="rj-doc__note">
					El edicto completo, el radicado y el juzgado se consultan con la membresía.
				</p>
			<?php endif; ?>
		</section>

	</div>

	<?php if ( $rj_precio ) : ?>
		<div class="rj-mobilebar">
			<div class="rj-mobilebar__price">
				<span>Precio base</span>
				<strong><?php echo esc_html( ri_precio( $rj_precio ) ); ?></strong>
			</div>
			<a class="rj-btn rj-btn--primary" href="<?php echo esc_url( $rj_url ); ?>">Ver cómo participar</a>
		</div>
	<?php endif; ?>

</article>
