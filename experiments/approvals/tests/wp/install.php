<?php
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/';
require getenv( 'WPCG_RUN' ) . '/site/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter( 'pre_wp_mail', '__return_true' );
wp_install( 'WPCG test', 'admin', 'admin@example.test', false, '', 'pw' );
update_option( 'permalink_structure', '/%postname%/' ); update_option( 'timezone_string', 'Australia/Sydney' );
echo "installed\n";
