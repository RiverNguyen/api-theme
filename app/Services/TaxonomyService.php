<?php

namespace App\Services;

use App\Core\Base\BaseService;

/**
 * Taxonomy Service - Handle taxonomy and term operations
 */
class TaxonomyService extends BaseService
{
    private const CACHE_GROUP = 'taxonomy_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get all registered public taxonomies
     *
     * @return array
     */
    public function getAllTaxonomies(): array
    {
        $cacheKey = 'all_taxonomies';

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $taxonomies = get_taxonomies([
            'public' => true,
        ], 'objects');

        $result = [];
        foreach ($taxonomies as $taxonomy) {
            $result[] = [
                'name' => $taxonomy->name,
                'label' => $taxonomy->label,
                'hierarchical' => $taxonomy->hierarchical,
                'rest_base' => $taxonomy->rest_base,
                'supports' => [
                    'hierarchical' => $taxonomy->hierarchical,
                ],
            ];
        }

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get terms for a specific taxonomy
     *
     * @param string $taxonomy Taxonomy name (e.g., 'category', 'post_tag')
     * @param array $args Additional arguments (hide_empty, limit, etc.)
     * @return array
     */
    public function getTerms(string $taxonomy, array $args = []): array
    {
        // Build cache key from taxonomy and args
        $cacheKey = $this->buildCacheKey('terms_' . $taxonomy, [$args]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // Validate taxonomy
        if (!taxonomy_exists($taxonomy)) {
            return [
                'items' => [],
                'meta' => [
                    'taxonomy' => $taxonomy,
                    'total' => 0,
                ],
            ];
        }

        // Build query args
        $queryArgs = [
            'taxonomy' => $taxonomy,
            'hide_empty' => $args['hide_empty'] ?? false,
            'number' => $args['limit'] ?? 100,
            'offset' => $args['offset'] ?? 0,
            'orderby' => $args['orderby'] ?? 'name',
            'order' => $args['order'] ?? 'ASC',
        ];

        // Handle language filter for Polylang
        $lang = $args['lang'] ?? null;
        if (!empty($lang) && function_exists('pll_get_term_translations')) {
            $queryArgs['lang'] = $lang;
        }

        // Handle parent parameter
        if (isset($args['parent'])) {
            $queryArgs['parent'] = $args['parent'];
        }

        $query = new \WP_Term_Query($queryArgs);

        $terms = $query->get_terms();

        $items = [];
        if (!empty($terms)) {
            foreach ($terms as $term) {
                $items[] = $this->formatTermData($term, $taxonomy, $lang);
            }
        }

        $result = [
            'items' => $items,
            'meta' => [
                'taxonomy' => $taxonomy,
                'total' => $query->found_posts,
                'count' => count($terms),
            ],
        ];

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get a single term by ID
     *
     * @param int $termId
     * @param string $taxonomy
     * @param string|null $lang
     * @return array|null
     */
    public function getTermById(int $termId, string $taxonomy, ?string $lang = null): ?array
    {
        $cacheKey = $this->buildCacheKey('term_id', [$termId, $taxonomy, $lang]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $term = get_term($termId, $taxonomy);

        if (is_wp_error($term) || empty($term)) {
            return null;
        }

        $result = $this->formatTermData($term, $taxonomy, $lang);

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get a single term by slug
     *
     * @param string $slug
     * @param string $taxonomy
     * @param string|null $lang
     * @return array|null
     */
    public function getTermBySlug(string $slug, string $taxonomy, ?string $lang = null): ?array
    {
        $cacheKey = $this->buildCacheKey('term_slug', [$slug, $taxonomy, $lang]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $term = get_term_by('slug', $slug, $taxonomy);

        if (is_wp_error($term) || empty($term)) {
            return null;
        }

        $result = $this->formatTermData($term, $taxonomy, $lang);

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Format term data for API response
     *
     * @param \WP_Term $term
     * @param string $taxonomy
     * @param string|null $lang
     * @return array
     */
    private function formatTermData(\WP_Term $term, string $taxonomy, ?string $lang = null): array
    {
        // Get Polylang translations if available
        $translations = [];
        if (function_exists('pll_get_term_translations')) {
            $pllTranslations = pll_get_term_translations($term->term_id);
            foreach ($pllTranslations as $code => $translatedTermId) {
                if ($translatedTermId != $term->term_id) {
                    $translatedTerm = get_term($translatedTermId, $taxonomy);
                    if ($translatedTerm && !is_wp_error($translatedTerm)) {
                        $translations[$code] = [
                            'id' => $translatedTermId,
                            'slug' => $translatedTerm->slug,
                            'name' => $translatedTerm->name,
                        ];
                    }
                }
            }
        }

        return [
            'id' => $term->term_id,
            'name' => $term->name,
            'slug' => $term->slug,
            'taxonomy' => $term->taxonomy,
            'description' => $term->description,
            'count' => $term->count,
            'parent' => $term->parent ?: null,
            'link' => get_term_link($term),
            'translations' => $translations,
        ];
    }

    /**
     * Build cache key
     *
     * @param string $prefix
     * @param array $parts
     * @return string
     */
    private function buildCacheKey(string $prefix, array $parts): string
    {
        $normalizedParts = array_map(function ($part) {
            if (is_scalar($part) || $part === null) {
                return (string) $part;
            }
            return serialize($part);
        }, $parts);

        return $prefix . '_' . md5(implode('|', $normalizedParts));
    }

    /**
     * Get cache status from last operation
     *
     * @return string|null 'HIT', 'MISS', or null if no cache operation performed
     */
    public function getCacheStatus(): ?string
    {
        return $this->lastCacheStatus;
    }

    /**
     * Invalidate all taxonomy API cache
     *
     * @return void
     */
    public function invalidateAllCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }
}
