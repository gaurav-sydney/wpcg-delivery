<?php
global $wpdb;
$pat="n8n|windmill|robinreach|hooks\\.slack|webhook|sendfox|brevo|sendinblue|mailchimp|api\\.stripe|sk_live|pk_live|rk_live|whsec_|paypal|square|activepieces|zapier|make\\.com|graph\\.facebook|fbq\\(|gtag\\(|googletagmanager|G-[A-Z0-9]{6,}";
$rows=$wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' AND option_value REGEXP '$pat'");
foreach($rows as $r){ preg_match_all("/.{0,40}($pat).{0,40}/i",$r->option_value,$m); $s=array_unique(array_map(fn($x)=>preg_replace('/(sk|rk|pk)_live_[A-Za-z0-9]{4}[A-Za-z0-9]+/','$1_live_****',preg_replace('/whsec_[A-Za-z0-9]+/','whsec_****',$x)),$m[0]));
  echo "OPT {$r->option_name} (".strlen($r->option_value)."): ".substr(implode(' ¦ ',array_slice($s,0,3)),0,300)."\n"; }
$n=$wpdb->get_results("SELECT meta_key, COUNT(*) c FROM {$wpdb->postmeta} WHERE meta_value REGEXP 'n8n|windmill|robinreach|hooks\\.slack' GROUP BY meta_key"); foreach($n as $r) echo "META {$r->meta_key} x{$r->c}\n";
$p=get_option('ppress_payment_methods'); echo "ppress keys: ".implode(',',array_keys((array)$p))."\n";
$s=get_option('ppress_settings_data'); foreach(['payment_mode','test_mode','ppress_payment_mode','stripe_mode','enable_test_mode'] as $k) if(isset($s[$k])) echo "ppress $k=".json_encode($s[$k])."\n";
foreach((array)$p as $k=>$v) if(preg_match('/mode|test|enabled|sandbox/i',$k)) echo "ppress_pm $k=".json_encode($v)."\n";
$g=get_option('give_settings'); foreach((array)$g as $k=>$v) if(preg_match('/test_mode|gateways|stripe_.*(key|mode)|paypal.*(mode|email)/i',$k)) echo "give $k=".(is_scalar($v)?(preg_match('/key/',$k)?'(set)':$v):json_encode(array_keys(array_filter((array)$v))))."\n";
foreach(['tec_tickets_commerce_test_mode','tickets-commerce-enabled','tec_tickets_commerce_gateways_stripe_connected','tribe_tickets_commerce_test_mode'] as $o){ $v=get_option($o,'(none)'); echo "tec $o=".json_encode($v)."\n"; }
$t=get_option('tribe_events_calendar_options'); foreach((array)$t as $k=>$v) if(preg_match('/tickets-commerce|sandbox|test-mode|paypal/i',$k)) echo "tribe opt $k=".(is_scalar($v)?$v:json_encode($v))."\n";
echo "updraft_service=".json_encode(get_option('updraft_service'))." interval=".get_option('updraft_interval')." db_interval=".get_option('updraft_interval_database')."\n";
echo "blog_public=".get_option('blog_public')."\n";
$hf=get_option('shfs_insert_header'); echo "hfs header len=".strlen((string)$hf)." ".substr(preg_replace('/\s+/',' ',(string)$hf),0,200)."\n";
foreach(['shfs_insert_body','shfs_insert_footer'] as $o) echo "$o len=".strlen((string)get_option($o))."\n";
echo "smtp opts: ".implode(',',$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name REGEXP 'smtp|mail_from|mailer' LIMIT 20"))."\n";
echo "cron hooks: ".implode(',',array_unique(array_merge(...array_map(fn($x)=>array_keys($x),array_values(array_filter(_get_cron_array(),'is_array'))))))."\n";
