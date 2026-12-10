<?php
$dir = __DIR__ . '/prototipo';
$datos = file_get_contents( $dir . '/datos.json' );
$html  = file_get_contents( $dir . '/plantilla.html' );
$html  = str_replace( '__DATOS__', $datos, $html );
file_put_contents( $dir . '/index.html', $html );
echo 'index.html: ' . number_format( strlen( $html ) / 1024, 1 ) . " KB\n";
echo 'Remates: ' . count( json_decode( $datos, true ) ) . "\n";
