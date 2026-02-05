<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\TaxonomyService;
use App\Services\LanguageService;
use WP_REST_Request;

class TaxonomyController extends BaseController
{
    protected $taxonomyService;
    private $languageService;

    public function __construct()
    {
        $this->taxonomyService = new TaxonomyService();
        $this->languageService = new LanguageService();
    }

    /**
     * Detect language from request (simple, no middleware)
     */
    private function getLanguageFromRequest(WP_REST_Request $request): string
    {
        // 1. Check URL parameter 'lang'
        $langParam = $request->get_param('lang');
        if (!empty($langParam)) {
            return $langParam;
        }

        // 2. Check X-Language header
        $langHeader = $request->get_header('X-Language');
        if (!empty($langHeader)) {
            return $langHeader;
        }

        // 3. Return default language
        return $this->languageService->getDefaultLanguage();
    }

    /**
     * Get all taxonomies or terms for a specific taxonomy
     *
     * GET /wp-json/api/v1/taxonomies
     * GET /wp-json/api/v1/taxonomies?taxonomy=category
     * GET /wp-json/api/v1/taxonomies?taxonomy=category&limit=10&hide_empty=true
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request)
    {
        try {
            $taxonomy = $request->get_param('taxonomy');

            // If no specific taxonomy requested, return all taxonomies
            if (empty($taxonomy)) {
                $taxonomies = $this->taxonomyService->getAllTaxonomies();
                $response = $this->success([
                    'items' => $taxonomies,
                    'count' => count($taxonomies),
                ]);
                $cacheStatus = $this->taxonomyService->getCacheStatus();
                return $this->addCacheStatusHeader($response, $cacheStatus);
            }

            // Get terms for specific taxonomy
            $params = $request->get_params();
            $lang = $this->getLanguageFromRequest($request);

            // Add language to params
            $params['lang'] = $lang;

            // Filter out non-valid params
            $validParams = [
                'taxonomy' => $taxonomy,
                'lang' => $lang,
                'limit' => isset($params['limit']) ? (int) $params['limit'] : 100,
                'hide_empty' => isset($params['hide_empty']) && filter_var($params['hide_empty'], FILTER_VALIDATE_BOOLEAN),
                'offset' => isset($params['offset']) ? (int) $params['offset'] : 0,
                'orderby' => isset($params['orderby']) ? sanitize_text_field($params['orderby']) : 'name',
                'order' => isset($params['order']) ? strtoupper(sanitize_text_field($params['order'])) : 'ASC',
                'parent' => isset($params['parent']) ? (int) $params['parent'] : null,
            ];

            $result = $this->taxonomyService->getTerms($taxonomy, $validParams);

            $response = new \WP_REST_Response([
                'success' => true,
                'data' => $result['items'] ?? [],
                'meta' => $result['meta'] ?? [],
            ], 200);

            $cacheStatus = $this->taxonomyService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}
