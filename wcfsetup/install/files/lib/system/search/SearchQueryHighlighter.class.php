<?php

namespace wcf\system\search;

use wcf\util\StringUtil;

/**
 * Highlights the terms of a search query in plain text. The search engines match the
 * beginning of words, so does the highlighting.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class SearchQueryHighlighter
{
    /**
     * Characters with a special meaning in search queries.
     */
    private const OPERATORS = ['+', '-', '"', '*', '(', ')', '<', '>', '~', '@'];

    private readonly ?string $pattern;

    public function __construct(string $query)
    {
        $terms = [];
        foreach (\preg_split('/\s+/u', $query, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            // Excluded terms do not appear in the results.
            if (\str_starts_with($word, '-')) {
                continue;
            }

            foreach (\preg_split('/\s+/u', \str_replace(self::OPERATORS, ' ', $word), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
                if (\mb_strlen($term) >= 2) {
                    $terms[] = \preg_quote($term, '/');
                }
            }
        }

        if ($terms === []) {
            $this->pattern = null;
        } else {
            // Longer terms first, so that “upgrade” wins over “up”.
            \usort($terms, static fn ($a, $b) => \mb_strlen($b) <=> \mb_strlen($a));
            $this->pattern = '/(?<![\p{L}\p{N}])(' . \implode('|', \array_unique($terms)) . ')/iu';
        }
    }

    /**
     * Returns the text as HTML with the terms of the query wrapped in `<mark>`.
     */
    public function highlight(string $plainText): string
    {
        if ($this->pattern === null) {
            return StringUtil::encodeHTML($plainText);
        }

        $parts = \preg_split($this->pattern, $plainText, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return StringUtil::encodeHTML($plainText);
        }

        $html = '';
        foreach ($parts as $index => $part) {
            // Odd indices hold the captured terms.
            if ($index % 2 === 1) {
                $html .= '<mark class="pageHeaderSearchHighlight">' . StringUtil::encodeHTML($part) . '</mark>';
            } else {
                $html .= StringUtil::encodeHTML($part);
            }
        }

        return $html;
    }
}
