<?php

namespace App\Services;

/**
 * Options Service - Handle ACF options fields
 */
class OptionsService
{
    private const CACHE_GROUP = 'options_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get ACF options fields
     *
     * @param array $fields Array of field names to retrieve (optional)
     * @param string|null $lang Language code for Polylang options
     * @return array
     */
    public function getOptions($fields = null, ?string $lang = null)
    {
        // Check if ACF is available
        if (!function_exists('get_field')) {
            return [];
        }

        // Build cache key from fields and lang
        $cacheKey = $this->buildCacheKey($fields, $lang);

        // Try to get cached data
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // If no fields specified, get all ACF options
        if (empty($fields)) {
            $result = $this->getAllOptions($lang);
        } else {
            // Get each field using get_field
            $result = [];
            foreach ($fields as $fieldName) {
                $fieldName = trim($fieldName);
                if (!empty($fieldName)) {
                    // Use get_field with 'option' context
                    // For Polylang, we can use language-specific options if configured
                    $value = $this->getOptionField($fieldName, $lang);

                    // Always include the field in result
                    $result[$fieldName] = ($value === false || $value === null) ? null : $value;
                }
            }
        }

        // Cache the result
        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get a single option field with language support
     *
     * @param string $fieldName
     * @param string|null $lang
     * @return mixed
     */
    private function getOptionField(string $fieldName, ?string $lang = null)
    {
        // If no language specified, just get the field normally
        if (empty($lang) || !function_exists('pll_get_post_translations')) {
            return get_field($fieldName, 'option-' . $lang);
        }

        // For Polylang, try to get language-specific option
        // ACF + Polylang typically uses post_meta for language-specific options
        // Try getting the option with language suffix
        $langValue = get_field($fieldName, 'option-' . $lang);

        // If language-specific value exists, return it
        if ($langValue !== null && $langValue !== false) {
            return $langValue;
        }

        // Fallback to default
        return get_field($fieldName, 'option-' . $lang);
    }

    /**
     * Get all ACF options
     *
     * @param string|null $lang Language code
     * @return array
     */
    private function getAllOptions(?string $lang = null)
    {
        if (!function_exists('get_fields')) {
            return [];
        }

        // If language is specified and Polylang is active
        if (!empty($lang) && function_exists('pll_get_post_translations')) {
            // Get all fields with language suffix approach
            $allFields = get_fields('option-' . $lang);

            if (!$allFields || !is_array($allFields)) {
                return [];
            }

            // Try to get language-specific version of each field
            $result = [];
            foreach ($allFields as $key => $value) {
                $langKey = $key . '_' . $lang;
                $langValue = get_field($langKey, 'option-' . $lang);

                if ($langValue !== null && $langValue !== false) {
                    $result[$key] = $langValue;
                } else {
                    $result[$key] = $value;
                }
            }

            return $result;
        }

        // No language specified, return all fields normally
        $allFields = get_fields('option-' . $lang);

        if (!$allFields || !is_array($allFields)) {
            return [];
        }

        return $allFields;
    }

    /**
     * Build cache key from fields
     *
     * @param array|null $fields
     * @param string|null $lang
     * @return string
     */
    private function buildCacheKey($fields, ?string $lang = null): string
    {
        $keyParts = [];

        if (!empty($lang)) {
            $keyParts[] = 'lang_' . $lang;
        }

        if (!empty($fields) && is_array($fields)) {
            // Sort fields to ensure consistent cache key
            sort($fields);
            $keyParts[] = 'fields_' . md5(implode(',', $fields));
        } else {
            $keyParts[] = 'all';
        }

        return 'options_' . md5(implode('|', $keyParts));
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
     * Invalidate all options API cache
     *
     * @return void
     */
    public function invalidateAllOptionsCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }
}