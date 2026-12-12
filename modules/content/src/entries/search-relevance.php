<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - search relevance scoring
 *
 * The relevance rules extracted from Search (GODFILE-02, the godfile split
 * campaign): how an entry scores 0–100 against a search term. The body is
 * the one Search::calculateRelevance carried, moved verbatim — the only
 * change is that the term arrives as the parameter it always pretended to
 * take (the old body read $this->term; the delegator in Search passes
 * exactly that).
 */
class SearchRelevance
{
    /**
     * Calculate relevance score (0-100) for an entry against a search term.
     *
     * @param Entry $entry The entry to score.
     * @param string $term The search term.
     * @return float Relevance score between 0 and 100.
     */
    public static function score(Entry $entry, string $term): float
    {
        if ($term === '') {
            return 0.0;
        }

        $score = 0.0;
        $searchTerm = strtolower($term);
        $terms = preg_split('/\s+/', strtolower($term));
        $terms = array_filter($terms, fn($t) => strlen($t) > 1);

        // Determine search fields from blueprint or fall back to defaults
        $collection = $entry->collection();
        $searchFields = null;
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            $blueprintSearchFields = $blueprint->searchFields();
            if (!empty($blueprintSearchFields)) {
                $searchFields = $blueprintSearchFields;
            }
        }

        if ($searchFields === null) {
            // Fallback to default fields for backward compatibility
            $searchFields = ['title', 'excerpt', 'content'];
        }

        // Dynamically get field values based on configured search fields
        $fieldValues = [];
        foreach ($searchFields as $fieldName) {
            $fieldValues[$fieldName] = (string) $entry->get($fieldName, '');
        }

        $title = $fieldValues['title'] ?? '';
        $excerpt = $fieldValues['excerpt'] ?? '';
        $content = $fieldValues['content'] ?? '';

        // Also get tags separately (always searched if present)
        $tags = implode(' ', array_map('strtolower', $entry->tags()));

        // Search additional blueprint-defined fields (beyond title/excerpt/content)
        $additionalFields = array_diff($searchFields, ['title', 'excerpt', 'content']);
        $additionalContent = '';
        foreach ($additionalFields as $fieldName) {
            $additionalContent .= ' ' . ($fieldValues[$fieldName] ?? '');
        }

        // Title matches are most valuable (up to 40 points)
        if (stripos($title, $term) !== false) {
            $score += 40;
        } elseif (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($title, $t) !== false) {
                    $score += 15;
                }
            }
        } else {
            foreach ($terms as $t) {
                if (stripos($title, $t) !== false) {
                    $score += 25;
                }
            }
        }

        // Excerpt matches are next most valuable (up to 25 points)
        if (stripos($excerpt, $term) !== false) {
            $score += 25;
        } elseif (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($excerpt, $t) !== false) {
                    $score += 10;
                }
            }
        } else {
            foreach ($terms as $t) {
                if (stripos($excerpt, $t) !== false) {
                    $score += 15;
                }
            }
        }

        // Content matches (up to 20 points)
        if (count($terms) > 1) {
            foreach ($terms as $t) {
                if (stripos($content, $t) !== false) {
                    $score += 8;
                }
            }
        } else {
            if (stripos($content, $term) !== false) {
                $score += 20;
            }
        }

        // Additional blueprint-defined field matches (up to 10 points)
        if (!empty($additionalContent)) {
            if (stripos($additionalContent, $term) !== false) {
                $score += 10;
            } elseif (count($terms) > 1) {
                foreach ($terms as $t) {
                    if (stripos($additionalContent, $t) !== false) {
                        $score += 5;
                    }
                }
            }
        }

        // Tag matches (up to 10 points)
        if (stripos($tags, $searchTerm) !== false) {
            $score += 10;
        }

        // Bonus for exact phrase match (up to 15 additional points)
        if (stripos($content, $term) !== false || stripos($title, $term) !== false) {
            $score += 15;
        }

        // Normalize to max 100
        return min(100.0, $score);
    }
}
