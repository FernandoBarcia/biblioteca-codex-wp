<?php
if (!defined('ABSPATH')) exit;
add_action('admin_menu',function(){
    add_submenu_page('edit.php?post_type=fb_book','Copia de seguridad','Copia de seguridad','manage_options','bcodex-backup',function(){
        if(!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Copia de seguridad</h1><p>Descarga los libros de todos los usuarios, sus datos de lectura, objetivos y monederos. Las portadas se incluyen como referencias, no como archivos. No incluye contraseñas ni claves API.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('bcodex_export_backup');
        echo '<input type="hidden" name="action" value="bcodex_export_backup">';
        submit_button('Exportar copia de seguridad');
        echo '</form><p>Guarda el JSON en un lugar privado. La restauración automática aún no está disponible.</p></div>';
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
