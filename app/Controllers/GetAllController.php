<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\GetAllService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * API get-all: GET /get-all/{post_type}
 * Query params: limit, paged, tax, s, order, orderby, exclude, + taxonomy slugs (category=slug1,slug2)
 */
class GetAllController extends BaseController
{
    protected $getAllService;

    public function __construct()
    {
        $this->getAllService = new GetAllService();
    }

    /**
     * GET /get-all/{post_type}
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $postType = $request->get_param('post_type');
        if (empty($postType)) {
            return $this->error('post_type is required (in URL: /get-all/post, /get-all/products, ...)', 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );

        $result = $this->getAllService->getAll($postType, $params);

        return new WP_REST_Response($result, 200);
    }
}
