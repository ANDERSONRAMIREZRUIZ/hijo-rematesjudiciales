<?php
/**
 * Genera el dataset limpio para el prototipo del listado.
 * Salida: prototipo/datos.json
 */

$dir = __DIR__;
$fh  = fopen( $dir . '/remates-export.csv', 'r' );
$head = fgetcsv( $fh, 0, ';', '"', '\\' );
$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $head[0] );
$posts = array();
while ( ( $r = fgetcsv( $fh, 0, ';', '"', '\\' ) ) !== false ) {
    if ( count( $r ) !== count( $head ) ) {
        continue;
    }
    $posts[] = array_combine( $head, $r );
}
fclose( $fh );

$deptos = array(
    'Amazonas','Antioquia','Arauca','Atlántico','Bolívar','Boyacá','Caldas','Caquetá','Casanare','Cauca',
    'Cesar','Chocó','Córdoba','Cundinamarca','Guainía','Guaviare','Huila','La Guajira','Magdalena','Meta',
    'Nariño','Norte de Santander','Putumayo','Quindío','Risaralda','San Andrés y Providencia','Santander',
    'Sucre','Tolima','Valle del Cauca','Vaupés','Vichada','Bogotá D.C.',
);

function normalizar( $txt ) {
    $txt = trim( $txt );
    $txt = str_replace(
        array( 'á','é','í','ó','ú','Á','É','Í','Ó','Ú','ñ','Ñ','ü','Ü' ),
        array( 'a','e','i','o','u','A','E','I','O','U','n','N','u','U' ),
        $txt
    );
    return strtolower( $txt );
}

function depto_valido( $nombre, $lista ) {
    $nombre = trim( preg_replace( '/\s+y\s+.*$/iu', '', $nombre ) );
    $nombre = rtrim( $nombre, " .,;" );
    $n      = normalizar( $nombre );
    foreach ( $lista as $d ) {
        if ( normalizar( $d ) === $n ) {
            return $d;
        }
    }
    $alias = array(
        'rosaralda' => 'Risaralda', 'risaralda' => 'Risaralda', 'bolivar' => 'Bolívar',
        'boyaca' => 'Boyacá', 'caqueta' => 'Caquetá', 'choco' => 'Chocó', 'cordoba' => 'Córdoba',
        'guainia' => 'Guainía', 'narino' => 'Nariño', 'quindio' => 'Quindío', 'vaupes' => 'Vaupés',
        'bogota' => 'Bogotá D.C.', 'bogota d.c' => 'Bogotá D.C.', 'guajira' => 'La Guajira',
        'san andres y providencia' => 'San Andrés y Providencia', 'norte santander' => 'Norte de Santander',
    );
    if ( isset( $alias[ $n ] ) ) {
        return $alias[ $n ];
    }
    $mejor = null;
    $min   = 4;
    foreach ( $lista as $d ) {
        $dist = levenshtein( $n, normalizar( $d ) );
        if ( $dist < $min ) {
            $min   = $dist;
            $mejor = $d;
        }
    }
    return $mejor;
}

function depto_desde_slug( $slug, $lista ) {
    $slug = preg_replace( '/-(apto|aptos|lot|lotes|car|carros|fin|fincas|cas|casas|muebles|local|comerciales|oficina|bodega)$/', '', $slug );
    $slug = str_replace( '-', ' ', $slug );
    $map  = array(
        'bogota' => 'Bogotá D.C.', 'cundinamarca' => 'Cundinamarca', 'valle del cauca' => 'Valle del Cauca',
        'la guajira' => 'La Guajira', 'norte de santander' => 'Norte de Santander', 'san andres' => 'San Andrés y Providencia',
        'rosaralda' => 'Risaralda', 'guajira' => 'La Guajira', 'choco' => 'Chocó', 'cordoba' => 'Córdoba',
    );
    if ( isset( $map[ $slug ] ) ) {
        return $map[ $slug ];
    }
    return depto_valido( $slug, $lista );
}

function ciudad_desde_titulo( $titulo ) {
    $antes = preg_split( '/\s*[Bb]ase\s+licitaci/iu', $titulo )[0];
    if ( ! preg_match( '/\ben\s+(.+)$/iu', $antes, $m ) ) {
        return array( '', '' );
    }
    $loc   = trim( $m[1], " .," );
    $loc   = preg_replace( '/\s+el\s+\d{1,2}\s+de\s+.*$/iu', '', $loc );
    $parts = array_map( 'trim', explode( ',', $loc ) );
    $city  = $parts[0] ?? '';
    $dept  = $parts[1] ?? '';
    // "Bogotá D.C." se parte en dos por el punto
    if ( preg_match( '/^(Bogot[aá])\s+D\.?\s*C\.?$/iu', $city ) ) {
        $city = 'Bogotá';
        $dept = 'Bogotá D.C.';
    }
    return array( $city, $dept );
}

function tipo_normalizado( $t ) {
    $t = trim( $t );
    $map = array(
        'Carro'          => 'Carros',
        'comerciales'    => 'Comerciales',
        'muebles-y-enseres' => 'Muebles',
    );
    return $map[ $t ] ?? $t;
}

$tipos_validos = array( 'Casa', 'Apartamento', 'Lote', 'Finca', 'Local comercial', 'Carros', 'Motos', 'Comerciales', 'Muebles' );
$hoy           = '2026-12-09';
$out           = array();
$descartados   = array( 'sin_precio' => 0, 'precio_raro' => 0, 'sin_fecha' => 0, 'sin_ciudad' => 0, 'tipo' => 0 );

foreach ( $posts as $p ) {
    if ( 'Activo' !== $p['estado'] ) {
        continue;
    }
    $tipo = tipo_normalizado( $p['tipo'] );
    if ( ! in_array( $tipo, $tipos_validos, true ) ) {
        $descartados['tipo']++;
        continue;
    }
    $precio = (int) $p['precio_base'];
    if ( $precio <= 0 ) {
        $descartados['sin_precio']++;
        continue;
    }
    if ( $precio < 20000000 || $precio > 3000000000 ) {
        $descartados['precio_raro']++;
        continue;
    }
    if ( empty( $p['fecha_remate'] ) ) {
        $descartados['sin_fecha']++;
        continue;
    }

    $partes = array_values( array_filter( explode( '/', parse_url( $p['link'], PHP_URL_PATH ) ) ) );
    $slugDepto = $partes[1] ?? '';

    list( $ciudad, $depto ) = ciudad_desde_titulo( $p['titulo'] );
    $depto = $depto ? depto_valido( $depto, $deptos ) : null;
    if ( ! $depto ) {
        $depto = depto_desde_slug( $slugDepto, $deptos );
    }
    if ( ! $ciudad ) {
        $descartados['sin_ciudad']++;
        continue;
    }
    if ( 'Bogotá' === $ciudad && 'Bogotá D.C.' !== $depto ) {
        $depto = 'Bogotá D.C.';
    }
    $ciudad = str_ireplace( 'Bogota', 'Bogotá', $ciudad );
    if ( ! $depto ) {
        $descartados['sin_depto'] = ( $descartados['sin_depto'] ?? 0 ) + 1;
        continue;
    }

    // "Soacha Cundinamarca" sin coma: separar ciudad y departamento
    if ( ! $depto ) {
        foreach ( $deptos as $d ) {
            $sufijo = ' ' . $d;
            if ( strlen( $ciudad ) > strlen( $sufijo ) && normalizar( substr( $ciudad, -strlen( $sufijo ) ) ) === normalizar( $sufijo ) ) {
                $ciudad = trim( substr( $ciudad, 0, -strlen( $sufijo ) ) );
                $depto  = $d;
                break;
            }
        }
    }

    $fecha = $p['fecha_remate'];
    $dias  = (int) ( new DateTimeImmutable( $hoy ) )->diff( new DateTimeImmutable( $fecha ) )->format( '%r%a' );

    $avaluo    = (int) $p['avaluo'];
    $descuento = 0;
    if ( $avaluo > $precio ) {
        $descuento = (int) round( 100 - ( $precio * 100 / $avaluo ) );
    }

    $out[] = array(
        'id'        => (int) $p['id'],
        'tipo'      => $tipo,
        'ciudad'    => $ciudad,
        'depto'     => $depto,
        'precio'    => $precio,
        'avaluo'    => $avaluo,
        'descuento' => $descuento,
        'fecha'     => $fecha,
        'dias'      => $dias,
        'titulo'    => $p['titulo'],
        'link'      => $p['link'],
    );
}

usort( $out, fn( $a, $b ) => $a['dias'] <=> $b['dias'] );

file_put_contents( $dir . '/prototipo/datos.json', json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

$porTipo  = array_count_values( array_column( $out, 'tipo' ) );
$porDepto = array_count_values( array_column( $out, 'depto' ) );
arsort( $porDepto );

echo 'Total activos utiles: ' . count( $out ) . "\n";
echo 'Por tipo: ' . json_encode( $porTipo, JSON_UNESCAPED_UNICODE ) . "\n";
echo 'Por departamento: ' . json_encode( array_slice( $porDepto, 0, 12, true ), JSON_UNESCAPED_UNICODE ) . "\n";
echo 'Descartados: ' . json_encode( $descartados ) . "\n";
echo 'Precio min: ' . min( array_column( $out, 'precio' ) ) . ' / max: ' . max( array_column( $out, 'precio' ) ) . "\n";
echo "Primeros 5:\n";
foreach ( array_slice( $out, 0, 5 ) as $o ) {
    echo " - {$o['tipo']} | {$o['ciudad']} / {$o['depto']} | $ {$o['precio']} | {$o['fecha']} | {$o['dias']}d\n";
}
