<?php
defined( 'ABSPATH' ) || exit;

/**
 * Devuelve el valor de un campo del inmueble.
 */
function ri_get( int $post_id, string $key, $default = '' ) {
	$value = get_post_meta( $post_id, 'ri_' . $key, true );
	return ( '' === $value || null === $value ) ? $default : $value;
}

/**
 * Formatea un precio en pesos colombianos: 93912000 -> $93.912.000
 */
function ri_precio( $value ): string {
	$value = (int) $value;
	return $value > 0 ? '$' . number_format_i18n( $value, 0 ) : '';
}

/**
 * Convierte 2027-05-12 en "12 de mayo de 2027".
 */
function ri_fecha( string $ymd ): string {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m ) ) {
		return '';
	}
	$meses = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
	return (int) $m[3] . ' de ' . $meses[ (int) $m[2] ] . ' de ' . $m[1];
}

/**
 * Días que faltan para el remate. Negativo si ya pasó.
 */
function ri_dias( string $ymd ): ?int {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) {
		return null;
	}
	$hoy   = new DateTimeImmutable( current_time( 'Y-m-d' ) );
	$fecha = new DateTimeImmutable( $ymd );
	return (int) $hoy->diff( $fecha )->format( '%r%a' );
}

/**
 * Etiqueta con el tiempo que falta para el remate. Siempre devuelve texto
 * cuando la fecha es válida, para que la tarjeta nunca quede sin cuenta atrás.
 */
function ri_urgencia( string $ymd ): string {
	$dias = ri_dias( $ymd );
	if ( null === $dias ) {
		return '';
	}
	if ( $dias < 0 ) {
		return 'Fecha cumplida';
	}
	if ( 0 === $dias ) {
		return 'Remate hoy';
	}
	if ( 1 === $dias ) {
		return 'Cierra mañana';
	}
	if ( $dias <= 30 ) {
		return 'Cierra en ' . $dias . ' días';
	}
	if ( $dias < 365 ) {
		$meses = max( 1, (int) round( $dias / 30.44 ) );
		return 1 === $meses ? 'Falta 1 mes' : 'Faltan ' . $meses . ' meses';
	}
	$anios = max( 1, (int) round( $dias / 365 ) );
	return 1 === $anios ? 'Falta 1 año' : 'Faltan ' . $anios . ' años';
}

/**
 * Clase CSS que acompaña a ri_urgencia(): hot, soon, month o past.
 */
function ri_urgencia_clase( string $ymd ): string {
	$dias = ri_dias( $ymd );
	if ( null === $dias ) {
		return '';
	}
	if ( $dias < 0 ) {
		return 'past';
	}
	if ( $dias <= 7 ) {
		return 'hot';
	}
	if ( $dias <= 30 ) {
		return 'soon';
	}
	return 'month';
}

/**
 * Descuento frente al avalúo, en porcentaje entero.
 */
function ri_descuento( int $post_id ): ?int {
	$precio = (int) ri_get( $post_id, 'precio', 0 );
	$avalúo = (int) ri_get( $post_id, 'avaluo', 0 );
	if ( $precio <= 0 || $avalúo <= $precio ) {
		return null;
	}
	return (int) round( 100 - ( $precio * 100 / $avalúo ) );
}

/**
 * Devuelve el nombre del primer término de una taxonomía.
 */
function ri_termino( int $post_id, string $taxonomia ): string {
	$terms = get_the_terms( $post_id, $taxonomia );
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return '';
	}
	return $terms[0]->name;
}

/**
 * URL canónica de un inmueble.
 */
function ri_url( int $post_id ): string {
	return get_permalink( $post_id ) ?: '';
}

/**
 * Lista de departamentos de Colombia.
 */
function ri_departamentos(): array {
	return array(
		'Amazonas', 'Antioquia', 'Arauca', 'Atlántico', 'Bolívar', 'Boyacá', 'Caldas', 'Caquetá',
		'Casanare', 'Cauca', 'Cesar', 'Chocó', 'Córdoba', 'Cundinamarca', 'Guainía', 'Guaviare',
		'Huila', 'La Guajira', 'Magdalena', 'Meta', 'Nariño', 'Norte de Santander', 'Putumayo',
		'Quindío', 'Risaralda', 'San Andrés y Providencia', 'Santander', 'Sucre', 'Tolima',
		'Valle del Cauca', 'Vaupés', 'Vichada', 'Bogotá D.C.',
	);
}
