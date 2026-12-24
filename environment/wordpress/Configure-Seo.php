<?php
set_exception_handler(static function(Throwable $error):void {fwrite(STDERR,$error->getMessage()."\n");exit(1);});
require __DIR__.'/Bootstrap.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
$manifest=json_decode(file_get_contents(dirname(__DIR__,2).'/environment/dependencies.json'),true,512,JSON_THROW_ON_ERROR);
$plugin=get_plugin_data(WP_PLUGIN_DIR.'/all-in-one-seo-pack/all_in_one_seo_pack.php',false,false);
if(!function_exists('aioseo')||$plugin['Version']!==$manifest['aioseo']['version'])throw new RuntimeException('Нужна согласованная версия AIOSEO из манифеста.');
aioseo()->options->searchAppearance->advanced->useKeywords=true;
aioseo()->options->searchAppearance->advanced->dynamicallyGenerateKeywords=true;
aioseo()->options->advanced->usageTracking=false;
aioseo()->options->advanced->emailSummary->enable=false;
aioseo()->options->tools->seoAlerts->enable=false;
aioseo()->options->save(true);

function md_seo_save_post(WP_Post $post,string $title,string $description,array $words,string $key):void
{
    $model=\AIOSEO\Plugin\Common\Models\Post::getPost($post->ID);
    $marker=get_post_meta($post->ID,'_md_seo_import_key',true);
    if($model->exists()&&$marker!==$key&&(!empty($model->title)||!empty($model->description)||!empty($model->keywords)))throw new RuntimeException('SEO записи имеет другое происхождение; перезапись запрещена: '.$key);
    $description=trim(preg_replace('/\s+/u',' ',wp_strip_all_tags($description)));
    $description=wp_html_excerpt($description,160,'…');
    if($description==='')throw new RuntimeException('Не найдено подтверждённое описание: '.$key);
    $keywords=array_map(static fn($word)=>['label'=>$word,'value'=>$word],array_values(array_unique($words)));
    $result=\AIOSEO\Plugin\Common\Models\Post::savePost($post->ID,['title'=>$title,'description'=>$description,'keywords'=>$keywords]);
    if($result!==null)throw new RuntimeException('AIOSEO не подтвердил сохранение: '.$key);
    $saved=\AIOSEO\Plugin\Common\Models\Post::getPost($post->ID);
    if($saved->title!==$title||$saved->description!==$description||aioseo()->helpers->jsonTagsToCommaSeparatedList($saved->keywords)!==implode(',',array_column($keywords,'value')))throw new RuntimeException('Повторное чтение SEO не совпало: '.$key);
    update_post_meta($post->ID,'_md_seo_import_key',$key);
}

$brand=get_bloginfo('name');
$pages=[
    'home'=>['автомойка',null],
    'services'=>['услуги мойки, цены, ремонтный цех',null],
    'booking'=>['запись на мойку',null],
    'gallery'=>['галерея автомойки',null],
    'contacts'=>['контакты автомойки','Контактная информация автомойки «'.$brand.'»: адрес, телефоны и обратная связь.'],
    'about'=>['сотрудники, подразделения','Подразделения и сотрудники комплекса «'.$brand.'».'],
    'news'=>['новости автомойки','Новости автомойки «'.$brand.'».'],
    'cafe'=>['кафе, меню, цены','Кафе «'.$brand.'»: меню с порциями и ценами.'],
];
foreach($pages as $slug=>[$words,$fallback]) {
    $post=get_page_by_path($slug);
    if(!$post||get_post_meta($post->ID,'_md_content_import_key',true)!=='page:'.$slug)throw new RuntimeException('Не найдена принадлежащая наполнению страница: '.$slug);
    $description=$fallback??trim(preg_replace('/\s+/u',' ',wp_strip_all_tags($post->post_content)));
    $title=$slug==='home'?$brand.' — автомойка':$post->post_title.' — '.$brand;
    md_seo_save_post($post,$title,$description,array_map('trim',explode(',',$brand.', '.$words)),'page:'.$slug);
}
$records=get_posts(['post_type'=>['md_staff','md_benefit','post'],'post_status'=>'publish','meta_key'=>'_md_content_import_key','posts_per_page'=>100]);
foreach($records as$post){
    $key=get_post_meta($post->ID,'_md_content_import_key',true);$expected=['md_staff'=>'staff','md_benefit'=>'benefit','post'=>'news'][$post->post_type];
    if(!preg_match('/^'.preg_quote($expected,'/').':[1-9][0-9]*$/D',$key))throw new RuntimeException('Неожиданное происхождение записи: '.$post->ID);
    $description=$post->post_content;$topic='новости автомойки';
    if($post->post_type==='md_staff'){$description=$post->post_title.'. '.get_post_meta($post->ID,'_md_staff_position',true).'. '.get_post_meta($post->ID,'_md_staff_specialization',true);$topic='сотрудники';}
    if($post->post_type==='md_benefit'){$description=get_post_meta($post->ID,'_md_benefit_summary',true);$topic='преимущества автомойки';}
    md_seo_save_post($post,$post->post_title.' — '.$brand,$description,[$brand,$topic,$post->post_title],$key);
}
require_once __DIR__.'/Configure-Seo-Archives.php';
md_seo_configure_archives();
echo 'PASS: Title, Description и Keywords сохранены для '.(count($pages)+count($records))." страниц и карточек; настроены архивы; почтовые уведомления и сбор статистики не включены.\n";
