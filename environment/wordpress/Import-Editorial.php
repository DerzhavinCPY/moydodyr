<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/Import-Content.php';

function md_editorial_read_imports(string $root):array
{
    $data=[];
    foreach(['benefits'=>15,'news'=>3]as$kind=>$count){
        $set=json_decode(file_get_contents($root.'/content/imports/'.$kind.'.json'),true,512,JSON_THROW_ON_ERROR);
        if(($set['status']??'')!=='утверждено'||($set['media_policy']??'')!=='reuse_approved_gallery'||!is_array($set['items']??null)||count($set['items'])!==$count)throw new RuntimeException('Нужен полный утверждённый набор '.$kind);
        $data[$kind]=$set;
    }
    return md_editorial_validate_imports($root,$data);
}

function md_editorial_validate_imports(string $root,array $data):array
{
    $categories=$data['benefits']['categories']??[];$slugs=[];$names=[];
    if(count($categories)!==3)throw new RuntimeException('Нужны три утверждённых раздела преимуществ.');
    foreach($categories as$category){
        if(!is_string($category['slug']??null)||$category['slug']===''||sanitize_title($category['slug'])!==$category['slug']||!is_string($category['name']??null)||trim($category['name'])===''||$category['name']!==wp_strip_all_tags($category['name'])||isset($slugs[$category['slug']])||isset($names[$category['name']]))throw new RuntimeException('Неверный раздел преимуществ.');
        $slugs[$category['slug']]=true;$names[$category['name']]=true;
    }
    if(($data['news']['author']??'')!=='Данил Державин'||!is_array($data['news']['category']??null)||($data['news']['category']['name']??'')!=='Новости'||($data['news']['category']['slug']??'')!=='news')throw new RuntimeException('Автор или рубрика не совпадают с утверждением.');
    $gallery=md_content_json($root.'/content/imports/gallery.json','images');$allowed=array_column($gallery,null,'image');
    foreach(['benefits'=>15,'news'=>3]as$kind=>$count){
        md_content_require_id_set($data[$kind]['items'],$count,$kind);
        $ids=[];$titles=[];
        foreach($data[$kind]['items']as$item){
            if(!is_int($item['id']??null)||$item['id']<1||isset($ids[$item['id']])||!is_string($item['title']??null)||trim($item['title'])===''||$item['title']!==wp_strip_all_tags($item['title'])||isset($titles[$item['title']])||!is_string($item['content']??null)||trim(wp_strip_all_tags($item['content']))===''||$item['content']!==wp_kses_post($item['content']))throw new RuntimeException('Неверный текст или ID записи '.$kind);
            if(!is_string($item['image']??null)||!isset($allowed[$item['image']]))throw new RuntimeException('Изображение не входит в утверждённую галерею.');
            md_content_image_path($root,$item['image'],'gallery');$ids[$item['id']]=true;$titles[$item['title']]=true;
            if($kind==='benefits'){
                foreach(['summary'=>'_md_benefit_summary','order'=>'_md_benefit_order','service'=>'_md_benefit_service']as$key=>$meta)if(!md_benefits_validate_field($meta,$item[$key]??null)['valid'])throw new RuntimeException('Неверное поле преимущества: '.$key);
                if(!is_array($item['category_slugs']??null)||!$item['category_slugs'])throw new RuntimeException('Неверные разделы карточки.');
                foreach($item['category_slugs']as$slug)if(!is_string($slug)||!isset($slugs[$slug]))throw new RuntimeException('Неизвестный раздел карточки.');
                if(count(array_unique($item['category_slugs']))!==count($item['category_slugs']))throw new RuntimeException('Повтор раздела карточки.');
            }
        }
    }
    return $data;
}

function md_editorial_find_term(string $taxonomy,array $definition,string $key):?WP_Term
{
    $term=get_term_by('slug',$definition['slug'],$taxonomy);$named=get_term_by('name',$definition['name'],$taxonomy);
    if(($named&&(!$term||$named->term_id!==$term->term_id))||($term&&($term->name!==$definition['name']||get_term_meta($term->term_id,'_md_content_import_key',true)!==$key)))throw new RuntimeException('Коллизия раздела: '.$definition['name']);
    return $term?:null;
}

function md_editorial_term(string $taxonomy,array $definition,string $key):int
{
    $existing=md_editorial_find_term($taxonomy,$definition,$key);
    if($existing)return $existing->term_id;
    $term=wp_insert_term($definition['name'],$taxonomy,['slug'=>$definition['slug']]);
    if(is_wp_error($term))throw new RuntimeException($term->get_error_message());
    update_term_meta($term['term_id'],'_md_content_import_key',$key);return(int)$term['term_id'];
}

function md_editorial_widgets(int $benefit,int $staff,bool $save):void
{
    $definitions=[
        ['md_benefits_terms',['title'=>'Разделы преимуществ','hide_empty'=>1],'md-benefit-detail'],
        ['md_staff_item',['title'=>'Мастер участка мойки','id'=>$staff],'md-benefit-detail'],
        ['md_benefits_item',['title'=>'О комплексе','id'=>$benefit],'md-staff-detail'],
    ];
    $sidebars=wp_get_sidebars_widgets();
    foreach($definitions as[$base,$instance,$area]){
        $option=get_option('widget_'.$base,[]);
        if(isset($option[2])&&$option[2]!==$instance)throw new RuntimeException('Настройка виджета имеет другое содержимое: '.$base);
        if(!$save)continue;
        $option[2]=$instance;$option['_multiwidget']=1;update_option('widget_'.$base,$option);
        $sidebars[$area]=array_values(array_unique(array_merge($sidebars[$area]??[],[$base.'-2'])));
    }
    if($save)wp_set_sidebars_widgets($sidebars);
}

function md_editorial_import(string $root):array
{
    if(!current_user_can('manage_options')||!post_type_exists('md_benefit')||!post_type_exists('md_staff'))throw new RuntimeException('Нужны администратор и оба собственных типа записей.');
    $data=md_editorial_read_imports($root);$existing=[];$media=[];
    foreach(['benefits'=>'md_benefit','news'=>'post']as$kind=>$type)foreach($data[$kind]['items']as$item){
        $prefix=$kind==='benefits'?'benefit':'news';$existing[$kind][$item['id']]=md_content_find_post($type,$prefix.'-'.$item['id'],$prefix.':'.$item['id']);
        $media[$item['image']]=md_content_find_media($root,$item['image'],'gallery');if(!$media[$item['image']])throw new RuntimeException('Сначала выполните базовый импорт галереи.');
    }
    foreach($data['benefits']['categories']as$category)md_editorial_find_term('md_benefit_category',$category,'benefit-category:'.$category['slug']);
    md_editorial_find_term('category',$data['news']['category'],'news-category:news');
    $authors=get_users(['search'=>$data['news']['author'],'search_columns'=>['display_name'],'number'=>3]);$authors=array_values(array_filter($authors,static fn($user)=>$user->display_name===$data['news']['author']));
    if(count($authors)!==1)throw new RuntimeException('Нужна одна существующая учётная запись подтверждённого автора.');
    $staff=md_content_find_post('md_staff','staff-1','staff:1');if(!$staff)throw new RuntimeException('Сначала импортируйте утверждённых сотрудников.');
    $first_benefit=$existing['benefits'][$data['benefits']['items'][0]['id']];md_editorial_widgets($first_benefit?->ID??0,$staff->ID,false);
    // All predictable collisions are checked before the first write.
    $result=['benefits'=>[],'news'=>[],'categories'=>[],'news_category'=>0,'staff_featured'=>$staff->ID];
    foreach($data['benefits']['categories']as$category)$result['categories'][$category['slug']]=md_editorial_term('md_benefit_category',$category,'benefit-category:'.$category['slug']);
    $result['news_category']=md_editorial_term('category',$data['news']['category'],'news-category:news');update_option('default_category',$result['news_category']);
    foreach(['benefits'=>'md_benefit','news'=>'post']as$kind=>$type)foreach($data[$kind]['items']as$item){
        $prefix=$kind==='benefits'?'benefit':'news';$fields=['post_type'=>$type,'post_name'=>$prefix.'-'.$item['id'],'post_title'=>$item['title'],'post_content'=>$item['content'],'post_status'=>'publish','comment_status'=>$kind==='news'?'open':'closed'];
        if($kind==='news'){$fields['post_author']=$authors[0]->ID;$fields['post_category']=[$result['news_category']];}
        if($existing[$kind][$item['id']]){$fields['post_date']=$existing[$kind][$item['id']]->post_date;$fields['post_date_gmt']=$existing[$kind][$item['id']]->post_date_gmt;}
        $id=md_content_save_post($fields,$prefix.':'.$item['id']);$result[$kind][$item['id']]=$id;
        if($kind==='benefits'){
            foreach(['summary'=>'_md_benefit_summary','order'=>'_md_benefit_order','service'=>'_md_benefit_service']as$key=>$meta)update_post_meta($id,$meta,is_string($item[$key])?wp_slash($item[$key]):$item[$key]);
            $assigned=wp_set_object_terms($id,array_map(static fn($slug)=>(int)$result['categories'][$slug],$item['category_slugs']),'md_benefit_category',false);if(is_wp_error($assigned))throw new RuntimeException('Не назначен раздел преимущества.');
        }
        set_post_thumbnail($id,$media[$item['image']]);if(get_post_thumbnail_id($id)!==$media[$item['image']])throw new RuntimeException('Не назначено изображение записи.');
    }
    md_editorial_widgets(reset($result['benefits']),$staff->ID,true);flush_rewrite_rules(false);return $result;
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){require __DIR__.'/Bootstrap.php';echo json_encode(md_editorial_import(dirname(__DIR__,2)),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";}
