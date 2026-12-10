<?php
/**
 * Neve Remates — tema hijo de Neve.
 *
 * Este tema solo se encarga de la presentación: estilos, tarjetas y ficha.
 * Los campos, filtros, migración e importación viven en el plugin
 * "Remates Inmuebles", para que el contenido sobreviva a un cambio de tema.
 *
 * @package Neve_Remates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carga la hoja de estilos después de la del tema padre.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		$file = get_stylesheet_directory() . '/style.css';

		wp_enqueue_style(
			'neve-remates',
			get_stylesheet_directory_uri() . '/style.css',
			array( 'neve-style' ),
			file_exists( $file ) ? (string) filemtime( $file ) : '0.1.0'
		);
	},
	20
);

/**
 * ¿La entrada es una ficha de remate?
 *
 * Primero pregunta por el campo del plugin; mientras la migración no corra,
 * cae a las categorías de inmuebles (17 casas, 18 apartamentos, 19 fincas, 21 lotes).
 *
 * @param int $post_id ID de la entrada.
 * @return bool
 */
function rj_es_ficha_remate( int $post_id ): bool {
	if ( function_exists( 'ri_get' ) && '' !== (string) ri_get( $post_id, 'precio' ) ) {
		return true;
	}

	$cats = get_the_category( $post_id );
	if ( empty( $cats ) ) {
		return false;
	}

	$inmuebles = array( 17, 18, 19, 21 );

	foreach ( $cats as $cat ) {
		$ids = array_merge( array( (int) $cat->term_id ), get_ancestors( $cat->term_id, 'category', 'taxonomy' ) );
		if ( array_intersect( $inmuebles, array_map( 'intval', $ids ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Clase de body para poder afinar la ficha sin tocar el resto del sitio.
 *
 * @param string[] $classes Clases actuales.
 * @return string[]
 */
add_filter(
	'body_class',
	static function ( array $classes ): array {
		if ( is_singular( 'post' ) && rj_es_ficha_remate( (int) get_queried_object_id() ) ) {
			$classes[] = 'rj-single-remate';
		}
		return $classes;
	}
);
