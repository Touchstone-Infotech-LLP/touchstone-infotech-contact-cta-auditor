<?php
// Standalone rule tests. These stubs do not reproduce WordPress integration.
define('ABSPATH', __DIR__);
function __($s,$domain='') { return $s; }
function wp_parse_url($url,$part=-1) { return parse_url($url,$part); }
function is_email($s) { return filter_var($s,FILTER_VALIDATE_EMAIL); }
function home_url($path='/') { return 'https://example.com'.$path; }
class WP_Http { public static function make_absolute_url($href,$base) { if (preg_match('~^[a-z]+:~i',$href)) return $href; if (strpos($href,'//')===0) return 'https:'.$href; if (strpos($href,'/')===0) return 'https://example.com'.$href; return rtrim(dirname($base),'/').'/'.$href; } }
require __DIR__.'/../touchstone-infotech-contact-cta-auditor/includes/class-tslg-scanner.php';
require __DIR__.'/../touchstone-infotech-contact-cta-auditor/includes/class-tslg-admin.php';
require __DIR__.'/../touchstone-infotech-contact-cta-auditor/includes/class-tslg-jobs.php';
function wp_parse_args($args,$defaults) { return array_merge($defaults,$args); }
function get_option($key,$default=false) { return $GLOBALS['test_options'][$key] ?? $default; }
function add_settings_error(...$args) { $GLOBALS['test_errors'][]=$args; }
function wp_mail($recipient,$subject,$body) { $GLOBALS['test_mail'][]=[$recipient,$subject,$body]; return $recipient !== 'fail@example.com'; }
$n=0;
function eq($actual,$expected,$msg) { global $n; if ($actual!==$expected) { fwrite(STDERR,"FAIL $msg: ".var_export($actual,true)." != ".var_export($expected,true)."\n"); exit(1); } echo "PASS $msg\n"; ++$n; }
$settings=['phone'=>['919876543210','01145678900'],'email'=>['hello@example.com','sales@example.com'],'whatsapp'=>['919876543210'],'missing'=>1];
eq(TSLG_Scanner::phone('+91 (98765) 43210'),'919876543210','formatted phone');
eq(TSLG_Scanner::phone('abc123'),'','reject letters');
eq(TSLG_Scanner::phone('0123456789',true),'','reject WhatsApp leading zero');
eq(TSLG_Scanner::contact('tel:+91-98765-43210;ext=9',$settings)['issues'],[],'approved phone with extension');
eq(TSLG_Scanner::contact('tel:01145678900',$settings)['issues'],[],'multiple approved phone values');
eq(TSLG_Scanner::contact('tel:123',$settings)['issues'][0]['code'],'invalid_phone','invalid phone');
eq(TSLG_Scanner::contact('tel:1234567890',$settings)['issues'][0]['code'],'unapproved_phone','mismatched phone');
eq(TSLG_Scanner::contact('mailto:HELLO@example.com?subject=Hi',$settings)['issues'],[],'approved mailto with query');
eq(TSLG_Scanner::contact('mailto:hello@example.com,sales@example.com',$settings)['issues'],[],'multiple mailto recipients');
eq(TSLG_Scanner::contact('mailto:not-an-email',$settings)['issues'][0]['code'],'invalid_email','invalid email');
eq(TSLG_Scanner::contact('https://wa.me/919876543210?text=private',$settings)['issues'],[],'WhatsApp direct URL');
eq(TSLG_Scanner::contact('https://api.whatsapp.com/send?phone=919876543210&text=hello',$settings)['issues'],[],'WhatsApp API URL');
eq(TSLG_Scanner::contact('whatsapp://send?phone=919876543210',$settings)['issues'],[],'WhatsApp protocol');
eq(TSLG_Scanner::contact('https://wa.me/+919876543210',$settings)['issues'][0]['code'],'invalid_whatsapp','WhatsApp plus invalid');
eq(TSLG_Scanner::contact('https://api.whatsapp.com/send?phone[]=919876543210',$settings)['issues'][0]['code'],'invalid_whatsapp','WhatsApp array rejected');
eq(TSLG_Scanner::contact('https://wa.me/message/ABCD',$settings),null,'WhatsApp short link not misclassified');
eq(TSLG_Scanner::contact('https://wa.me.evil.example/919876543210',$settings),null,'WhatsApp lookalike ignored');
eq(TSLG_Scanner::contact('https://wa.me/1234567890',['whatsapp'=>[]])['issues'],[],'empty approved list syntax only');
eq(TSLG_Scanner::same_origin('https://example.com:443/contact','https://example.com/'),true,'same default port');
eq(TSLG_Scanner::same_origin('https://example.com.evil.test/','https://example.com/'),false,'host boundary');
eq(TSLG_Scanner::same_origin('https://user@example.com/','https://example.com/'),false,'credentials rejected');
eq(TSLG_Scanner::same_origin('http://example.com/','https://example.com/'),false,'scheme boundary');
eq(TSLG_Scanner::display_url('https://example.com/a?secret=1#foo'),'https://example.com/a','query and fragment stripped');
$probes=[]; $probe=function($url)use(&$probes){$probes[]=$url;return strpos($url,'broken')!==false?404:(strpos($url,'redirect')!==false?302:200);};
$links=[]; foreach ([['tel:+919876543210','Call'],['/broken','Get a quote'],['/broken','Get a quote'],['#','Book now'],['#form','Contact us'],['https://staging.other.com/contact','Contact'],['https://external.com/contact','Contact'],['/checkout','Buy now'],['/a?action=delete','Apply'],['/redirect','Book'],['/good','Request a demo'],['/notcta','Article']] as $l) $links[]=['href'=>$l[0],'label'=>$l[1]];
$r=TSLG_Scanner::analyze($links,'https://example.com/page/',$settings,$probe);
eq($probes,['https://example.com/broken','https://example.com/redirect','https://example.com/good'],'same-origin safe probes, deduped');
eq(array_column($r['issues'],'code'),['broken_cta','placeholder_cta','staging_cta'],'expected CTA findings');
eq($r['unchecked'],6,'unverified destinations including fragments counted');
eq($r['valid'],1,'valid contact count');
eq(TSLG_Scanner::analyze([],'https://example.com/',$settings,$probe)['issues'][0]['code'],'missing_contact','optional missing contact');
$links=[];for($i=0;$i<12;$i++)$links[]=['href'=>'/contact-'.$i,'label'=>'Contact']; $probes=[];
$r=TSLG_Scanner::analyze($links,'https://example.com/',['missing'=>0],$probe);
eq(count($probes),8,'resource cap'); eq($r['unchecked'],4,'cap reflected in coverage');
eq(TSLG_Admin::csv_cell('=1+1'),"'=1+1",'CSV formula escape');
eq(TSLG_Admin::csv_cell('  +cmd'),"'  +cmd",'CSV whitespace formula escape');
eq(TSLG_Admin::csv_cell('Normal text'),'Normal text','CSV normal value');
$probes=[];
$rules=['missing'=>0];
$controls=[
 ['href'=>'#','label'=>'close register_lightbox toggle_lightbox x','class'=>'close register_lightbox toggle_lightbox','text'=>'x'],
 ['href'=>'#','label'=>'register modal-close','class'=>'modal-close','text'=>'Close'],
 ['href'=>'#','label'=>'btn menu-toggle','class'=>'btn menu-toggle','text'=>'Menu'],
 ['href'=>'#','label'=>'contact tab','role'=>'tab','text'=>'Contact'],
 ['href'=>'#','label'=>'register collapse','toggle'=>'collapse','text'=>'Register'],
 ['href'=>'/?add-to-cart=1','label'=>'buy now add_to_cart_button','class'=>'add_to_cart_button'],
 ['href'=>'#','label'=>'btn button','class'=>'btn button','text'=>'More']
];
foreach($controls as $i=>$control){$a=TSLG_Scanner::analyze([$control],'https://example.com/',$rules,$probe);eq($a['issues'],[],"UI control $i has no warning");}
eq($probes,[],'no network probes for controls');
$a=TSLG_Scanner::analyze([['href'=>'#','label'=>'book now','text'=>'Book now','toggle'=>'modal']],'https://example.com/',$rules,$probe);
eq($a['issues'],[],'modal booking CTA not a confirmed warning');eq($a['unchecked'],1,'modal booking CTA counted unverified');
$a=TSLG_Scanner::analyze([['href'=>'#','label'=>'Register now','text'=>'Register now','class'=>'button']],'https://example.com/',$rules,$probe);
eq($a['issues'][0]['code'],'placeholder_cta','real register placeholder still flagged');
$a=TSLG_Scanner::analyze([['href'=>'tel:123','label'=>'close toggle_lightbox','class'=>'close']],'https://example.com/',$rules,$probe);
eq($a['issues'][0]['code'],'invalid_phone','contact format check retained even for control classes');
$a=TSLG_Scanner::analyze([['href'=>'/broken','label'=>'Contact','role'=>'menuitem']],'https://example.com/',$rules,$probe);
eq($a['issues'][0]['code'],'broken_cta','real menu contact destination still checked');
$GLOBALS['test_options']=['tslg_settings'=>['report_recipients'=>['previous@example.com']]];
$GLOBALS['test_errors']=[]; $GLOBALS['test_mail']=[];
$old=TSLG_Jobs::config(); eq($old['report_frequency'],'new','old settings upgrade default frequency');
eq(TSLG_Jobs::recipients([], 'admin@example.com'),['admin@example.com'],'default admin fallback');
eq(TSLG_Admin::sanitize(['report_recipients'=>"a@example.com,b@example.com\nA@example.com",'report_frequency'=>'every'])['report_recipients'],['A@example.com','b@example.com'],'valid custom recipients deduplicated');
eq(TSLG_Admin::sanitize(['report_recipients'=>"a@example.com\r\nBcc: attacker@example.com"])['report_recipients'],['previous@example.com'],'header injection rejects entire list');
eq(TSLG_Admin::sanitize(['report_recipients'=>[['x']]])['report_recipients'],['previous@example.com'],'malformed settings input rejected');
eq(TSLG_Admin::sanitize(['report_recipients'=>str_repeat('x',4097)])['report_recipients'],['previous@example.com'],'oversized list rejected');
$list=[];for($i=0;$i<11;$i++)$list[]="user$i@example.com";
eq(TSLG_Admin::sanitize(['report_recipients'=>implode(',', $list)])['report_recipients'],['previous@example.com'],'recipient count capped');
eq(TSLG_Admin::sanitize(['report_recipients'=>''])['report_recipients'],[],'blank clears custom recipients');
eq(TSLG_Jobs::recipients(['report_recipients'=>['team@example.com','bad address']], 'admin@example.com'),['team@example.com'],'runtime validation and no unintended admin copy');
eq(TSLG_Jobs::valid_recipient("victim@example.com\r\nBcc: evil@example.com"),false,'direct header injection rejected');
eq(TSLG_Jobs::valid_recipient('Name <x@example.com>'),false,'display name rejected');
eq(TSLG_Jobs::recipients(['report_recipients'=>['invalid']], 'admin@example.com'),[],'invalid stored list does not fall back');
eq(TSLG_Jobs::should_report(['alerts'=>1],['alerts'=>1,'report_frequency'=>'every'],['new_count'=>0]),true,'clean scan report option');
eq(TSLG_Jobs::should_report(['alerts'=>1],['alerts'=>1,'report_frequency'=>'new'],['new_count'=>0]),false,'new only skips clean scan');
eq(TSLG_Jobs::should_report(['alerts'=>1],['alerts'=>1,'report_frequency'=>'new'],['new_count'=>2]),true,'new only sends on new finding');
eq(TSLG_Jobs::should_report(['alerts'=>1],['alerts'=>0,'report_frequency'=>'every'],['new_count'=>2]),false,'disabled alerts respected');
eq(TSLG_Jobs::send_report(['a@example.com','fail@example.com'],'Subject','Body'),'partial','partial mail result');
eq(array_column($GLOBALS['test_mail'],0),['a@example.com','fail@example.com'],'individual mail calls');
eq(TSLG_Jobs::send_report([], 'Subject','Body'),'failed','empty recipient result');
$body=TSLG_Jobs::report_body(['scanned'=>87,'complete'=>83,'clean'=>80,'critical'=>3,'warnings'=>0,'new_count'=>3,'unchecked'=>104],'https://example.com/report');
eq(strpos($body,'Contact health: 96%')!==false,true,'report health formatting');
eq(strpos($body,'Incomplete or unavailable: 4')!==false,true,'report coverage formatting');
eq(strpos($body,'https://example.com/report')!==false,true,'report link');
foreach(['all'=>[1,0,0,0],'issues'=>[0,1,1,1],'critical'=>[0,1,0,0],'warning'=>[0,0,1,0],'actionable'=>[0,1,1,0]] as $filter=>$flags)eq(TSLG_Jobs::filter_flags($filter),$flags,'SQL flag mapping '.$filter);
$issues=[['severity'=>'critical'],['severity'=>'warning'],['severity'=>'info']];
eq(array_column(TSLG_Admin::filter_findings($issues,'actionable'),'severity'),['critical','warning'],'combined findings exclude info');
eq(array_column(TSLG_Admin::filter_findings($issues,'critical'),'severity'),['critical'],'critical only');
eq(array_column(TSLG_Admin::filter_findings($issues,'warning'),'severity'),['warning'],'warning only');
eq(TSLG_Admin::resolve_filter("critical' OR 1=1",'issues'),'issues','filter allowlist fallback');
eq(TSLG_Admin::resolve_filter('warning','overview'),'warning','explicit filter retained');
eq(TSLG_Admin::csv_cell("\u{FEFF}=1+1"),"'\u{FEFF}=1+1",'CSV BOM formula defense');
eq(TSLG_Admin::csv_cell("\u{200B}+1"),"'\u{200B}+1",'CSV invisible prefix defense');
eq(TSLG_Scanner::same_origin("https://example.com/a\n",'https://example.com/'),false,'control character URL blocked');
eq(TSLG_Scanner::same_origin('https://example.com/a\\b','https://example.com/'),false,'backslash URL blocked');
$probes=[]; $r=TSLG_Scanner::analyze([['href'=>'/a/../wp-admin/','label'=>'Contact'],['href'=>'/a/%2e%2e/wp-login.php','label'=>'Contact'],['href'=>'/a/%252e%252e/','label'=>'Contact']],'https://example.com/',$settings,$probe);
eq($probes,[],'dot segments and nested path encodings not probed');
eq($r['unchecked'],3,'unsafe destinations remain unverified');
echo "\n$n assertions passed. WordPress integration not tested.\n";
