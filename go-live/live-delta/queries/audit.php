<?php
global $wpdb; $o=[];
$o['tagline']=get_option('blogdescription'); $o['admin_email_domain']=substr(strrchr(get_option('admin_email'),'@'),1);
$o['site_icon']=(int)get_option('site_icon'); $o['custom_logo']=get_theme_mod('custom_logo');
$pats=['lorem ipsum','dolor sit amet','placeholder','sample page','hello world','todo','tbd','tba','test ','testing','example.com','your company','your name','coming soon','insert ','xxx','asdf','dummy','click here','[edit]','{{','}}','undefined','null','nan'];
$rows=$wpdb->get_results("SELECT ID,post_type,post_status,post_name,post_title,post_content,post_excerpt,post_date,post_modified FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page','tribe_events','at_biz_dir','tribe_venue','tribe_organizer','wpcg_partner_offer')");
foreach($rows as $r){
  $html=do_shortcode($r->post_content); $txt=strtolower(wp_strip_all_tags($r->post_content.' '.$r->post_title));
  $hits=[]; foreach($pats as $p){ if(strpos($txt,$p)!==false) $hits[]=trim($p);} 
  $issues=[];
  if($hits) $issues[]='text: '.implode('|',$hits);
  if(trim($r->post_title)==='') $issues[]='empty title';
  if(preg_match('/\b(v\d|copy|draft|test|old|new)\b/i',$r->post_title)) $issues[]='odd title';
  if(preg_match('/%f0|%e2/',$r->post_name)) $issues[]='emoji slug';
  if(preg_match('/<h[1-6][^>]*>\s*<\/h[1-6]>/',$r->post_content)) $issues[]='empty heading';
  if(preg_match_all('/<p>\s*(&nbsp;)?\s*<\/p>/',$r->post_content)>2) $issues[]='many empty paragraphs';
  if(preg_match('/\[[a-z_\-]+[^\]]*\]/',wp_strip_all_tags(apply_filters('the_content',$r->post_content)),$m)) $issues[]='unrendered shortcode '.$m[0];
  if(strlen(trim(wp_strip_all_tags($r->post_content)))<40 && $r->post_type!=='page') $issues[]='very short content ('.strlen(trim(wp_strip_all_tags($r->post_content))).')';
  if(in_array($r->post_type,['post','tribe_events','at_biz_dir']) && !get_post_thumbnail_id($r->ID)) $issues[]='no featured image';
  if($r->post_type==='at_biz_dir'){ foreach(['_phone','_website','_address','_email'] as $k){ if(!trim((string)get_post_meta($r->ID,$k,true))) $issues[]="no $k"; } }
  if($r->post_type==='tribe_events'){ if(!get_post_meta($r->ID,'_EventVenueID',true)) $issues[]='no venue'; $s=get_post_meta($r->ID,'_EventStartDate',true); $issues[]='start '.$s; }
  $seo=$wpdb->get_row($wpdb->prepare("SELECT title,description FROM {$wpdb->prefix}aioseo_posts WHERE post_id=%d",$r->ID));
  if(!$seo || !trim((string)$seo->description)) $issues[]='no SEO description';
  $o['items'][]=[$r->ID,$r->post_type,$r->post_name,$r->post_title,substr($r->post_modified,0,10),$issues];
}
$o['media_no_alt']=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_wp_attachment_image_alt' WHERE p.post_type='attachment' AND p.post_mime_type LIKE 'image/%' AND (m.meta_value IS NULL OR m.meta_value='')");
$o['media_total']=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type LIKE 'image/%'");
$o['menus']=[]; foreach(wp_get_nav_menus() as $m){ foreach(wp_get_nav_menu_items($m->term_id)?:[] as $i){ $o['menus'][]=[$m->slug,$i->title,$i->url,$i->type,$i->object,$i->_invalid??0]; } }
$o['locations']=get_nav_menu_locations();
echo json_encode($o,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
