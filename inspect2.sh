cd ~/domains/rematesjudiciales.click/public_html || exit 1
P=$(wp db prefix)
echo "=== SNIPPETS ==="
wp db query "SELECT id,name,scope,active FROM ${P}snippets" --skip-column-names 2>&1 | head -40
echo "=== SNIPPET BUSCADOR ==="
wp db query "SELECT id,name,LENGTH(code) FROM ${P}snippets WHERE code LIKE '%buscador_avanzado%'" --skip-column-names 2>&1
echo "=== ARCHIVOS CON buscador_avanzado ==="
grep -rln "buscador_avanzado" wp-content 2>/dev/null | head -10
echo "=== REGLAS MEMBERSHIPS ==="
wp db query "SELECT ID,post_title,post_status FROM ${P}posts WHERE post_type='wc_membership_plan'" --skip-column-names 2>&1 | head -20
echo "=== RESTRICCIONES ==="
wp db query "SELECT ID,post_title,post_status FROM ${P}posts WHERE post_type='wc_memberships_rule'" --skip-column-names 2>&1 | head -5
echo "=== OPCION MEMBERSHIPS RULES ==="
wp option get woocommerce_memberships_rules --format=json 2>&1 | head -c 3000
