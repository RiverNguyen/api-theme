<?php

/**
 * API Theme - Hooks File
 *
 * Contains all WordPress filter hooks and action hooks.
 * This file is loaded by bootstrap.php.
 */

// ============================================================================
// Security Hooks
// ============================================================================

// Disable XML RPC
add_filter('xmlrpc_enabled', '__return_false');

// Remove WordPress version from headers
remove_action('wp_head', 'wp_generator');

// Remove REST API info from headers
add_action('rest_api_init', function () {
    remove_action('wp_head', 'rest_output_link_wp_head', 10);
    remove_action('template_redirect', 'rest_output_link_header', 11);
    header_remove('X-Powered-By');
});

// Set security headers for REST responses
add_filter('rest_pre_serve_request', function ($response) {
    if (defined('REST_REQUEST') && REST_REQUEST) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
    return $response;
});

// ============================================================================
// Theme Setup Hooks
// ============================================================================

function api_theme_setup()
{
    add_filter('wpcf7_autop_or_not', '__return_false');
    add_filter('use_block_editor_for_post', '__return_false');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
}
add_action('after_setup_theme', 'api_theme_setup');

// Remove editor support from pages
add_action('init', function () {
    remove_post_type_support('page', 'editor');
}, 99);

// ============================================================================
// REST API Hooks
// ============================================================================

// Load routes
require_once __DIR__ . '/routes/api.php';

// ============================================================================
// Admin Menu Hooks
// ============================================================================

$GLOBALS['okhub_jwt_admin_menu'] = null;

add_action('admin_init', function () {
    if (is_admin() && class_exists('App\Admin\AdminMenu')) {
        if (!isset($GLOBALS['okhub_jwt_admin_menu'])) {
            $GLOBALS['okhub_jwt_admin_menu'] = new \App\Admin\AdminMenu(false);
        }
        $GLOBALS['okhub_jwt_admin_menu']->initSettings();
    }
}, 10);

add_action('admin_menu', function () {
    if (is_admin() && class_exists('App\Admin\AdminMenu')) {
        if (!isset($GLOBALS['okhub_jwt_admin_menu'])) {
            $GLOBALS['okhub_jwt_admin_menu'] = new \App\Admin\AdminMenu(false);
        }
        $GLOBALS['okhub_jwt_admin_menu']->addAdminMenu();
    }
}, 10);

// ============================================================================
// Cache Invalidation Hooks
// ============================================================================

// Clear API cache when post is updated
add_action('save_post', function ($post_id, $post, $update) {
    // Only trigger for our post types
    if (!in_array($post->post_type, ['post', 'page'])) {
        return;
    }

    // Skip if this is an autosave
    if (wp_is_post_autosave($post_id)) {
        return;
    }

    // Skip if this is a revision
    if (wp_is_post_revision($post_id)) {
        return;
    }

    // Clear cache based on post type
    if ($post->post_type === 'post' && class_exists('App\Services\BlogService')) {
        $blogService = new \App\Services\BlogService();
        $blogService->invalidateBlogCacheByPostId($post_id);
    }

    if ($post->post_type === 'page' && class_exists('App\Services\PageService')) {
        $pageService = new \App\Services\PageService();
        $pageService->invalidatePageCacheById($post_id);
    }
}, 10, 3);

// Clear cache when post is deleted
add_action('before_delete_post', function ($post_id, $post) {
    if (!in_array($post->post_type, ['post', 'page'])) {
        return;
    }

    if ($post->post_type === 'post' && class_exists('App\Services\BlogService')) {
        $blogService = new \App\Services\BlogService();
        $blogService->invalidateBlogCacheByPostId($post_id);
    }

    if ($post->post_type === 'page' && class_exists('App\Services\PageService')) {
        $pageService = new \App\Services\PageService();
        $pageService->invalidatePageCacheById($post_id);
    }
}, 10, 2);

// Clear options cache when options are updated
add_action('acf/save_post', function ($post_id) {
    // Only trigger for options page
    if ($post_id === 'options') {
        if (class_exists('App\Services\OptionsService')) {
            $optionsService = new \App\Services\OptionsService();
            $optionsService->invalidateAllOptionsCache();
        }
    }
}, 10, 1);

// Clear all API cache when term is updated
add_action('edited_term', function ($term_id, $tt_id, $taxonomy) {
    if (in_array($taxonomy, ['category', 'post_tag'])) {
        if (class_exists('App\Services\BlogService')) {
            $blogService = new \App\Services\BlogService();
            $blogService->invalidateAllBlogCache();
        }
    }
}, 10, 3);

// Clear all API cache when term is deleted
add_action('delete_term', function ($term_id, $tt_id, $taxonomy) {
    if (in_array($taxonomy, ['category', 'post_tag'])) {
        if (class_exists('App\Services\BlogService')) {
            $blogService = new \App\Services\BlogService();
            $blogService->invalidateAllBlogCache();
        }
    }
}, 10, 3);

// ============================================================================
// CORS Headers (if needed)
// ============================================================================

// Add CORS headers for REST API
add_action('rest_api_init', function () {
    add_filter('rest_pre_serve_request', function ($response) {
        // Get origin from request or allow all
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Language');

        // Handle preflight requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            header('Access-Control-Max-Age: 86400');
            status_header(200);
            exit;
        }

        return $response;
    }, 15);
});

// ============================================================================
// JWT Authentication Hooks
// ============================================================================

// Add user info to REST API response
add_filter('jwt_auth_token_before_dispatch', function ($token, $user) {
    $token['user'] = [
        'id' => $user->ID,
        'username' => $user->user_login,
        'email' => $user->user_email,
        'display_name' => $user->display_name,
    ];
    return $token;
}, 10, 2);

// ============================================================================
// ACF Custom Hooks
// ============================================================================

// Format ACF field values before returning
add_filter('acf/format_value/type=text', function ($value, $post_id, $field) {
    return $value;
}, 10, 3);

add_filter('acf/format_value/type=wysiwyg', function ($value, $post_id, $field) {
    return $value;
}, 10, 3);

// ============================================================================
// Response Formatting Hooks
// ============================================================================

// Remove unnecessary data from REST responses
add_filter('rest_prepare_post', function ($response, $post) {
    // Remove GUID
    $response->data['guid'] = null;

    // Remove rendered content if not needed
    // unset($response->data['content']['rendered']);

    return $response;
}, 10, 2);

add_filter('rest_prepare_page', function ($response, $post) {
    $response->data['guid'] = null;
    return $response;
}, 10, 2);
