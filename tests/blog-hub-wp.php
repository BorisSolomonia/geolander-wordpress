<?php
/** WP_CLI integration checks: mixed article types, public query, pagination and content rendering. */
defined('ABSPATH') || exit;
if(wp_get_environment_type()!=='development')throw new RuntimeException('Development database required');
$created=[];$checks=0;
$assert=static function($condition,$message)use(&$checks){if(!$condition)throw new RuntimeException($message);$checks++;};
$original_main=$GLOBALS['wp_the_query'];$original_query=$GLOBALS['wp_query'];$original_post=$GLOBALS['post']??null;
try{
 for($i=0;$i<11;$i++){
  $created[]=wp_insert_post(['post_type'=>$i%2?'post':'glc_news','post_title'=>'Blog hub fixture '.$i,'post_status'=>'publish','post_date'=>'2026-12-02 12:'.sprintf('%02d',$i).':00','post_content'=>"A plain paragraph.\n\nAnother paragraph.\n\n<h2 id=\"existing-anchor\">First section</h2><p>Text</p><h2>Second section</h2><h3>Third section</h3>"],true);
 }
 foreach(['draft','future','private']as $status)$created[]=wp_insert_post(['post_type'=>'post','post_title'=>'Excluded '.$status,'post_status'=>$status,'post_date'=>'2030-01-01 12:00:00'],true);
 $created[]=wp_insert_post(['post_type'=>'post','post_title'=>'Protected','post_status'=>'publish','post_date'=>'2026-12-03 12:00:00','post_password'=>'fixture'],true);
 $latest=glc_blog_posts(3);
 $assert(array_column($latest,'ID')===array_reverse(array_slice($created,8,3)),'Latest cards must mix types and exclude private, future, draft and password-protected content');
 $q=new WP_Query();$GLOBALS['wp_the_query']=$q;$GLOBALS['wp_query']=$q;
 $q->query(['post_type'=>'glc_news','paged'=>1]);
 $assert($q->is_post_type_archive('glc_news'),'The mixed archive must retain its blog template and SEO identity');
 $assert(count($q->posts)===9,'Hub must display nine items per page');
 $assert($q->max_num_pages>=2,'Older articles must be reachable through real pagination');
 $assert(in_array('post',array_column($q->posts,'post_type'),true)&&in_array('glc_news',array_column($q->posts,'post_type'),true),'Hub must include both post types');
 $first=array_column($q->posts,'ID');
 $q->query(['post_type'=>'glc_news','paged'=>2]);
 $assert(!array_intersect($first,array_column($q->posts,'ID')),'Pagination must not repeat page one');
 $GLOBALS['post']=get_post($created[0]);
 $content=glc_blog_content($created[0]);
 $assert(str_contains($content['html'],'<p>A plain paragraph.</p>'),'Classic editor paragraphs must receive the normal content formatting');
 $assert($content['toc'][0]['id']==='existing-anchor','Existing editorial anchors must stay intact');
 $assert(count(array_unique(array_column($content['toc'],'id')))===3,'Contents links must have distinct targets');
 foreach($content['toc']as $heading)$assert(str_contains($content['html'],'id="'.$heading['id'].'"'),'Every contents link must target a rendered heading');
 $url=get_permalink($created[0]);
 $cards=glc_blog_cards([get_post($created[0])]);
 $assert(str_contains($cards,esc_url($url)),'Cards must retain original article permalinks');
 $assert(substr_count($cards,'<a ')===1,'A card must have one keyboard focus target');
 $assert(glc_blog_posts(1,[$created[10]])[0]->ID===$created[9],'Related cards must exclude the current article');
 $protected=glc_blog_content(end($created));
 $assert(str_contains($protected['html'],'post-password-form')&&!$protected['toc'],'Password-protected article bodies must use the core password form');
 foreach(['en','ka','ru','uk','ar','zh','fr']as $locale){$catalog=require get_theme_file_path('inc/strings-'.$locale.'.php');$assert(!empty($catalog['blog_title'])&&!empty($catalog['blog_contents'])&&!empty($catalog['blog_pages']),'Every locale must have blog navigation strings');}
 echo "PASS blog hub: $checks assertions\n";
}finally{
 $GLOBALS['wp_the_query']=$original_main;$GLOBALS['wp_query']=$original_query;$GLOBALS['post']=$original_post;
 foreach($created as $id)if(is_int($id))wp_delete_post($id,true);
}
