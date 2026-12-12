<?php
$o=[];
$o['blogname']=get_option('blogname'); $o['blogdescription']=get_option('blogdescription');
$o['page_on_front']=get_option('page_on_front'); $o['show_on_front']=get_option('show_on_front'); $o['page_for_posts']=get_option('page_for_posts');
$o['nav_menu_locations']=get_theme_mod('nav_menu_locations');
$o['menus']=[]; foreach(wp_get_nav_menus() as $m){ $items=wp_get_nav_menu_items($m->term_id); $o['menus'][$m->slug]=array_map(fn($i)=>$i->menu_order.' '.$i->title.' -> '.str_replace(home_url(),'',$i->url),$items?:[]);}
$o['sidebars_widgets']=get_option('sidebars_widgets');
$tm=get_option('theme_mods_kadence'); ksort($tm); $o['theme_mods_kadence']=array_map(fn($v)=>md5(str_replace(home_url(),'',json_encode($v))),$tm);
$wb=get_option('widget_block'); $o['widget_block']=is_array($wb)?array_map(fn($v)=>is_array($v)?md5(str_replace(home_url(),'',$v['content']??'')):$v,$wb):[];
$r=get_option('wp_user_roles'); $o['roles']=array_map(fn($x)=>count($x['capabilities']).' caps: '.md5(json_encode($x['capabilities'])),$r);
$o['users']=array_map(fn($u)=>$u->ID.' '.$u->user_login.' ['.implode(',',$u->roles).'] reg '.$u->user_registered,get_users(['fields'=>'all']));
global $wpdb;
$o['ppress_plans']=$wpdb->get_results("SELECT id,name,status,price,billing_frequency FROM {$wpdb->prefix}ppress_plans",ARRAY_N);
$o['ppress_forms']=$wpdb->get_results("SELECT id,form_id,name,form_type FROM {$wpdb->prefix}ppress_forms",ARRAY_N);
$o['give_campaigns']=$wpdb->get_results("SELECT id,campaign_title,status FROM {$wpdb->prefix}give_campaigns",ARRAY_N);
foreach(['ppress_settings_data','tribe_events_calendar_options','aioseo_options','directorist_options','ppress_payment_methods'] as $k){$v=get_option($k); if(is_array($v)){ksort($v); $o[$k]=array_map(fn($x)=>md5(str_replace(home_url(),'',json_encode($x))),$v);} else $o[$k]=md5(str_replace(home_url(),'',(string)$v));}
$o['active_plugins']=get_option('active_plugins');
echo json_encode($o,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
