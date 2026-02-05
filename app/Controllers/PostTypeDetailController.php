<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\PostTypeDetailService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * API chi tiết 1 post theo slug.
 * GET /detail/{slug}
 * Params: post_type (tùy chọn), acf=true|with_acf=true, fields=field1,field2
 */
class PostTypeDetailController extends BaseController
{
    protected $detailService;

    public function __construct()
    {
        $this->detailService = new PostTypeDetailService();
    }

    /**
     * GET /detail/{slug}
     */
    public function showBySlug(WP_REST_Request $request): WP_REST_Response
    {
        $slug = $request->get_param('slug');
        if (empty($slug)) {
            return $this->error('slug is required', 400);
        }

        $params = array_merge($request->get_url_params(), $request->get_query_params());
        $postType = isset($params['post_type']) ? sanitize_key($params['post_type']) : null;

        try {
            $result = $this->detailService->getBySlug($slug, $postType, $params);
            return new WP_REST_Response($result, 200);
        } catch (\App\Core\Exceptions\NotFoundException $e) {
            return $this->notFound($e->getMessage());
        }
    }
}
