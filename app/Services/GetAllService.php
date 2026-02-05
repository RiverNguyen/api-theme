<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Utils\QueryBuilder;

/**
 * Service cho API get-all: lấy danh sách post theo post_type với query params.
 * Response mapping: mỗi post_type có thể format khác nhau (products, awards, post...).
 */
class GetAllService extends BaseService
{
    /** Map post_type -> method format trong class này (hoặc override bằng filter) */
    private const RESPONSE_MAPPING = [
        'products' => 'formatProduct',
        'awards' => 'formatAward',
        'post' => 'formatPost2nd',
    ];

    /**
     * Danh sách theo post_type với phân trang, search, tax, order...
     *
     * @param string $postType từ URL: get-all/{post_type}
     * @param array $request query params: limit, paged, tax, s, order, orderby, exclude
     * @return array ['data' => [], 'args' => [], 'total', 'totalPages', 'page', 'limit']
     */
    public function getAll(string $postType, array $request): array
    {
        $postType = sanitize_key($postType) ?: 'post';
        $request['post_type'] = $postType;

        $args = QueryBuilder::build_query_args($request);
        $args['post_status'] = 'publish';

        if (!empty($args['s'])) {
            $args['search_columns'] = ['post_title'];
        }

        // Lọc theo ngôn ngữ (Polylang)
        if (!empty($request['lang']) && function_exists('pll_current_language')) {
            $args['lang'] = sanitize_text_field($request['lang']);
        }

        $query = new \WP_Query($args);

        $data = [];
        $formatter = $this->getFormatter($postType);

        while ($query->have_posts()) {
            $query->the_post();
            $post = get_post();
            $item = $formatter($post);
            $item['taxonomies'] = $this->getPostTaxonomiesData($post);
            $data[] = $item;
        }
        wp_reset_postdata();

        $page = (int) ($request['paged'] ?? 1);
        $limit = (int) ($request['limit'] ?? 10);

        return [
            'success' => true,
            'total' => (int) $query->found_posts,
            'totalPages' => (int) $query->max_num_pages,
            'page' => $page,
            'limit' => $limit,
            'data' => $data,
            'args' => $args,
        ];
    }

    /**
     * Lấy taxonomies của post (tất cả taxonomy gắn với post_type đó) và terms của post.
     * Trả về dạng: [ 'category' => [ ['id'=>1,'name'=>'...','slug'=>'...'], ... ], 'post_tag' => [...] ]
     *
     * @param \WP_Post $post
     * @return array<string, array>
     */
    protected function getPostTaxonomiesData(\WP_Post $post): array
    {
        $taxonomies = get_object_taxonomies($post->post_type, 'objects');
        $result = [];

        foreach ($taxonomies as $tax) {
            $terms = $this->getPostTerms($post->ID, $tax->name, ['id', 'name', 'slug', 'description']);
            $result[$tax->name] = $terms;
        }

        return $result;
    }

    /**
     * Lấy callable format theo post_type (từ mapping hoặc filter).
     */
    private function getFormatter(string $postType): callable
    {
        $method = self::RESPONSE_MAPPING[$postType] ?? null;

        if ($method && method_exists($this, $method)) {
            return [$this, $method];
        }

        return function (\WP_Post $post) {
            return $this->formatPostData($post);
        };
    }

    /**
     * Format cho products. Tùy chỉnh theo ACF/field của bạn.
     */
    protected function formatProduct(\WP_Post $post): array
    {
        $base = $this->formatPostData($post);
        // Thêm field riêng cho product nếu cần (ACF, meta...)
        return $base;
    }

    /**
     * Format cho awards.
     */
    protected function formatAward(\WP_Post $post): array
    {
        $base = $this->formatPostData($post);
        return $base;
    }

    /**
     * Format cho post (phiên bản 2).
     */
    protected function formatPost2nd(\WP_Post $post): array
    {
        return $this->formatPostData($post);
    }
}
