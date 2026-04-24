<?php
require_once('wp-load.php');

// 1. Setup CSV Headers
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=missing-assets-with-occurrences.csv');

$output = fopen('php://output', 'w');
fputcsv($output, array('URL', 'Path', 'Instances'));

$upload_dir = wp_upload_dir();
$base_url = rtrim($upload_dir['baseurl'], '/'); 
$base_dir = rtrim($upload_dir['basedir'], '/'); 

$missing_assets = array();

// --- STEP 1: Scan all posts/pages ---
$posts = get_posts(array(
    'post_type'      => 'any', 
    'post_status'    => 'publish',
    'posts_per_page' => -1
));

foreach ($posts as $post) {
    $permalink = get_permalink($post->ID);
    
    // Strict Regex (ignores srcset spaces, quotes, commas)
    preg_match_all('/https?:\/\/[^\s"\'\>,]+\/wp-content\/uploads\/[^\s"\'\>,]+\.(?:jpg|jpeg|png|gif|webp|pdf|docx|zip|svg)/i', $post->post_content, $matches);
    
    foreach ($matches[0] as $url) {
        // Record the actual filename the page is trying to load
        $found_basename = basename($url);
        
        // Convert the URL back to the original format (strip dimensions)
        $original_url = preg_replace('/-\d+x\d+\.(jpg|jpeg|png|gif|webp)$/i', '.$1', $url);
        $is_thumbnail = ($url !== $original_url); // Flag if it's a non-original occurrence
        
        $upload_pos = strpos($original_url, '/wp-content/uploads/');
        if ($upload_pos === false) continue;

        $relative_path = substr($original_url, $upload_pos + strlen('/wp-content/uploads/'));
        $relative_path = ltrim($relative_path, '/');
        
        $absolute_path = $base_dir . '/' . $relative_path;
        $standardized_url = $base_url . '/' . $relative_path;

        // Check if the ORIGINAL file is missing
        if (!file_exists($absolute_path)) {
            if (!isset($missing_assets[$standardized_url])) {
                $missing_assets[$standardized_url] = array(
                    'path'      => $absolute_path,
                    'instances' => array()
                );
            }
            
            // Construct the instance entry for Column C
            $instance_entry = $permalink;
            if ($is_thumbnail) {
                // If a non-original was found, append it to the page URL
                $instance_entry .= " [Uses non-original: " . $found_basename . "]";
            }
            
            // Add to the list if not already logged
            if (!in_array($instance_entry, $missing_assets[$standardized_url]['instances'])) {
                $missing_assets[$standardized_url]['instances'][] = $instance_entry;
            }
        }
    }
}

// --- STEP 2: Check Media Library orphans (DB entries) ---
$attachments = get_posts(array(
    'post_type'      => 'attachment',
    'post_status'    => 'inherit',
    'posts_per_page' => -1
));

foreach ($attachments as $att) {
    $relative_path = get_post_meta($att->ID, '_wp_attached_file', true);
    if (!$relative_path) continue;

    $absolute_path = $base_dir . '/' . ltrim($relative_path, '/');
    $standardized_url = $base_url . '/' . ltrim($relative_path, '/');

    if (!file_exists($absolute_path)) {
        if (!isset($missing_assets[$standardized_url])) {
            $missing_assets[$standardized_url] = array(
                'path'      => $absolute_path,
                'instances' => array()
            );
        }
        
        if (empty($missing_assets[$standardized_url]['instances'])) {
             $missing_assets[$standardized_url]['instances'][] = 'Media Library Entry Only';
        }
    }
}

// --- STEP 3: Write to CSV ---
foreach ($missing_assets as $url => $data) {
    fputcsv($output, array(
        $url, 
        $data['path'], 
        implode(" | ", $data['instances']) 
    ));
}

fclose($output);
