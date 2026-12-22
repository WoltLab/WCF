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
}
