cd ~/domains/rematesjudiciales.click/public_html || exit 1
cat > /tmp/ri-dump.php <<'PHP'
<?php
global $wpdb;
$code = $wpdb->get_var( "SELECT code FROM {$wpdb->prefix}snippets WHERE id=11" );
file_put_contents( '/tmp/snippet11.php', $code );
echo 'bytes: ' . strlen( $code ) . "\n";
PHP
wp eval-file /tmp/ri-dump.php
echo "=== COMIENZO ==="
cat /tmp/snippet11.php
echo "=== FIN ==="
