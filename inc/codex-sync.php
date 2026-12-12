<?php
defined('ABSPATH') || exit;
add_action('add_meta_boxes_fb_book',function(){
    if(function_exists('codex_kosync_lab_book_progress')){
        add_meta_box('bcodex-sync','Codex Sync · Xteink','bcodex_sync_panel','fb_book','side');
    }
});
function bcodex_sync_panel($post){
    if(!current_user_can('edit_post',$post->ID)) return;
    $p=codex_kosync_lab_book_progress($post->ID);
    if(!$p){echo '<p>Sin lectura vinculada.</p>';return;}
    echo '<p><strong>Progreso:</strong> '.esc_html(number_format_i18n($p['percentage'],1)).'%</p>';
    if(!empty($p['updated_at'])) echo '<p>Última sincronización: '.esc_html(wp_date('d/m/Y H:i',(int)$p['updated_at'])).'</p>';
    if(function_exists('codex_kosync_lab_book_stats')){
        $s=codex_kosync_lab_book_stats($post->ID);
        if($s){echo '<p>Tiempo de lectura: '.esc_html(sprintf('%d h %02d min',intdiv($s['seconds'],3600),intdiv($s['seconds']%3600,60))).'</p><p>Sesiones: '.esc_html((string)$s['sessions']).'</p>';}
    }
    echo '<p>Datos experimentales de solo lectura.</p>';
}
add_filter('manage_fb_book_posts_columns',function($columns){
    if(function_exists('codex_kosync_lab_book_progress')) $columns['bcodex_sync_progress']='Xteink';
    return $columns;
});
add_action('manage_fb_book_posts_custom_column',function($column,$id){
    if($column!=='bcodex_sync_progress'||!current_user_can('edit_post',$id)||!function_exists('codex_kosync_lab_book_progress')) return;
    $p=codex_kosync_lab_book_progress($id);
    echo esc_html($p?number_format_i18n($p['percentage'],1).'%':'—');
},10,2);
