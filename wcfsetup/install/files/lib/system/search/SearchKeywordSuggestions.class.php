<?php

namespace wcf\system\search;

use wcf\system\WCF;

/**
 * Suggests search keywords from the keywords of earlier searches. A keyword is only
 * recorded when its search had results.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class SearchKeywordSuggestions
{
    /**
     * Number of keywords that are compared when looking for a similar keyword.
     */
    private const CANDIDATE_LIMIT = 200;

    /**
     * Returns the most popular keywords that start with the query, the query itself excluded.
     *
     * @return list<string>
     */
    public function getCompletions(string $query, int $limit = 3): array
    {
        $query = \trim($query);
        if ($query === '') {
            return [];
        }

        $sql = "SELECT    keyword
                FROM      wcf1_search_keyword
                WHERE     keyword LIKE ?
                      AND keyword <> ?
                ORDER BY  searches DESC";
        $statement = WCF::getDB()->prepare($sql, $limit);
        $statement->execute([
            WCF::getDB()->escapeLikeValue($query) . '%',
            $query,
        ]);

        return $statement->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Returns keywords that differ from the query by a typo, the closest first. Queries of
     * up to four characters allow one edit, longer ones two.
     *
     * @return list<string>
     */
    public function getClosestKeywords(string $query, int $limit = 3): array
    {
        $query = \mb_strtolower(\trim($query));
        $length = \mb_strlen($query);
        if ($length < 3) {
            return [];
        }

        $maxDistance = $length <= 4 ? 1 : 2;

        $sql = "SELECT    keyword
                FROM      wcf1_search_keyword
                WHERE     keyword LIKE ?
                      AND CHAR_LENGTH(keyword) BETWEEN ? AND ?
                      AND keyword <> ?
                ORDER BY  searches DESC";
        $statement = WCF::getDB()->prepare($sql, self::CANDIDATE_LIMIT);
        $statement->execute([
            WCF::getDB()->escapeLikeValue(\mb_substr($query, 0, 1)) . '%',
            $length - $maxDistance,
            $length + $maxDistance,
            $query,
        ]);

        $queryCharacters = \mb_str_split($query);
        $candidates = [];
        $position = 0;
        while (($keyword = $statement->fetchColumn()) !== false) {
            $distance = self::getDistance($queryCharacters, \mb_str_split(\mb_strtolower($keyword)), $maxDistance);
            if ($distance <= $maxDistance) {
                // The keywords are sorted by popularity, the position breaks ties.
                $candidates[] = ['keyword' => $keyword, 'distance' => $distance, 'position' => $position];
            }
            $position++;
        }

        \usort(
            $candidates,
            static fn ($a, $b) => [$a['distance'], $a['position']] <=> [$b['distance'], $b['position']]
        );

        return \array_slice(\array_column($candidates, 'keyword'), 0, $limit);
    }

    /**
     * Levenshtein distance between two lists of characters. Unlike `levenshtein()`, this
     * counts characters, not bytes. Stops early once the distance exceeds the maximum.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function getDistance(array $a, array $b, int $maxDistance): int
    {
        $lengthA = \count($a);
        $lengthB = \count($b);
        if (\abs($lengthA - $lengthB) > $maxDistance) {
            return $maxDistance + 1;
        }

        $previous = \range(0, $lengthB);
        for ($i = 1; $i <= $lengthA; $i++) {
            $current = [$i];
            $rowMinimum = $i;
            for ($j = 1; $j <= $lengthB; $j++) {
                $current[$j] = \min(
                    $previous[$j] + 1,
                    $current[$j - 1] + 1,
                    $previous[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1)
                );
                $rowMinimum = \min($rowMinimum, $current[$j]);
            }

            if ($rowMinimum > $maxDistance) {
                return $maxDistance + 1;
            }

            $previous = $current;
        }

        return $previous[$lengthB];
    }
}
