<?php
if (!defined('ABSPATH')) exit;
add_action('admin_menu',function(){
    add_submenu_page('edit.php?post_type=fb_book','Copia de seguridad','Copia de seguridad','manage_options','bcodex-backup',function(){
        if(!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Copia de seguridad</h1><p>Descarga los libros de todos los usuarios, sus datos de lectura, objetivos y monederos. Las portadas se incluyen como referencias, no como archivos. No incluye contraseñas ni claves API.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('bcodex_export_backup');
        echo '<input type="hidden" name="action" value="bcodex_export_backup">';
        submit_button('Exportar copia de seguridad');
        echo '</form><p>Guarda el JSON en un lugar privado. La recuperación añade fichas desaparecidas sin sobrescribir las existentes.</p><h2>Comprobar copia de seguridad</h2><form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">'; wp_nonce_field('bcodex_validate_backup'); echo '<input type="hidden" name="action" value="bcodex_validate_backup"><input type="file" name="backup" accept=".json,application/json" required>'; submit_button('Comprobar archivo','secondary'); echo '<p><label><input type="checkbox" name="restore" value="1"> Confirmo que quiero recuperar únicamente las fichas desaparecidas.</label></p>'; submit_button('Recuperar fichas','secondary','recover'); echo '</form></div>';
    });
});
add_action('admin_post_bcodex_export_backup',function(){
    if(!current_user_can('manage_options')) wp_die('Acceso denegado','',['response'=>403]);
    check_admin_referer('bcodex_export_backup');
    $settings=get_option('bcodex_settings',[]);
    $data=['format'=>'biblioteca-codex-backup','schema'=>1,'exported_at'=>gmdate('c'),'plugin_version'=>BCODEX_VERSION,'settings'=>array_intersect_key((array)$settings,array_flip(['goal','goal_scope'])),'goal_history'=>get_option('bcodex_goal_history',[]),'books'=>[],'wallets'=>[]];
    $ids=get_posts(['post_type'=>'fb_book','post_status'=>array_values(get_post_stati()),'numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true,'orderby'=>'ID','order'=>'ASC']);
    foreach($ids as $id){
        $p=get_post($id);
        if(!$p) continue;
        $meta=[];
        foreach(get_post_meta($id) as $key=>$values){
            if(strpos($key,'_fb_book_')===0) $meta[$key]=array_map('maybe_unserialize',$values);
        }
        $data['books'][]=['id'=>$id,'owner_id'=>(int)$p->post_author,'title'=>$p->post_title,'content'=>$p->post_content,'excerpt'=>$p->post_excerpt,'status'=>$p->post_status,'created'=>$p->post_date_gmt,'modified'=>$p->post_modified_gmt,'meta'=>$meta,'cover_attachment_id'=>get_post_thumbnail_id($id),'cover_url'=>get_the_post_thumbnail_url($id,'full')?:null];
    }
    foreach(get_users(['fields'=>'ID','meta_key'=>'bcodex_wallet']) as $id){
        $data['wallets'][]=['owner_id'=>(int)$id,'wallet'=>get_user_meta($id,'bcodex_wallet',true)];
    }
    $json=wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($json===false) wp_die('No se pudo generar la copia.','',['response'=>500]);
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="biblioteca-codex-'.gmdate('Y-m-d-His').'.json"');
    header('X-Content-Type-Options: nosniff');
    echo $json;
    exit;
});

add_action('admin_post_bcodex_validate_backup',function(){
    if(!current_user_can('manage_options')) wp_die('Acceso denegado','',['response'=>403]);
    check_admin_referer('bcodex_validate_backup');
    $f=$_FILES['backup']??[];
    if(($f['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || filesize($f['tmp_name'])>20*1024*1024) wp_die('Archivo inválido o superior a 20 MB.');
    $data=json_decode(file_get_contents($f['tmp_name']),true,64);
    if(!is_array($data)||($data['format']??null)!=='biblioteca-codex-backup'||($data['schema']??null)!==1||!is_array($data['books']??null)) wp_die('Formato de copia no compatible.');
    $seen=[];
    $recover=isset($_POST['recover'],$_POST['restore']) && $_POST['restore']==='1';
    $missing=[];
    foreach($data['books'] as $book){
        if(!is_array($book)||!is_int($book['id']??null)||$book['id']<1||isset($seen[$book['id']])||!is_string($book['title']??null)||!is_array($book['meta']??null)) wp_die('La copia contiene fichas inválidas o duplicadas.');
        $seen[$book['id']]=true;
        if(!is_int($book['owner_id']??null)||!get_userdata($book['owner_id'])||!in_array($book['status']??null,['publish','private','draft','pending','trash'],true)||!is_string($book['content']??null)||!is_string($book['excerpt']??null)) wp_die('Ficha o propietario no compatible.');
        foreach($book['meta'] as $key=>$values){ if(!is_string($key)||strpos($key,'_fb_book_')!==0||!is_array($values)) wp_die('Metadatos inválidos.'); }
        if(!get_post($book['id'])) $missing[]=$book;
    }
    if($recover){
        $added=0; $skipped=0; $failed=0;
        foreach($missing as $book){
            if(get_post($book['id'])||get_posts(['post_type'=>'fb_book','post_status'=>array_values(get_post_stati()),'author'=>$book['owner_id'],'title'=>$book['title'],'numberposts'=>1,'fields'=>'ids','suppress_filters'=>true])){ $skipped++; continue; }
            $id=wp_insert_post(wp_slash(['import_id'=>$book['id'],'post_type'=>'fb_book','post_author'=>$book['owner_id'],'post_title'=>$book['title'],'post_content'=>wp_kses_post($book['content']),'post_excerpt'=>wp_kses_post($book['excerpt']),'post_status'=>$book['status']]),true);
            if(is_wp_error($id)||!$id){$failed++;continue;}
            $ok=true;
            foreach($book['meta'] as $key=>$values) foreach($values as $value) if(!add_post_meta($id,$key,wp_slash($value))) $ok=false;
            if(!$ok){wp_delete_post($id,true);$failed++;continue;}
            $cover=absint($book['cover_attachment_id']??0);
            if($cover && wp_attachment_is_image($cover) && get_the_post_thumbnail_url($id,'full')!==($book['cover_url']??null) && wp_get_attachment_image_url($cover,'full')===($book['cover_url']??null)) set_post_thumbnail($id,$cover);
            $added++;
        }
        wp_die(esc_html(sprintf('Recuperadas: %d. Omitidas: %d. Fallidas: %d. Las fichas existentes, ajustes y monederos no se han sobrescrito.',$added,count($seen)-count($missing)+$skipped,$failed)),'Recuperación',['response'=>200,'back_link'=>true]);
    }
    wp_die(esc_html(sprintf('Estructura básica válida: %d fichas. No se ha modificado ningún dato. Esta comprobación no garantiza una restauración completa.',count($seen))),'Comprobación de copia',['response'=>200,'back_link'=>true]);
});
