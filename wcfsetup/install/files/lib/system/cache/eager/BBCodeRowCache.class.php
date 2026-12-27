<?php

namespace wcf\system\cache\eager;

use wcf\system\WCF;

/**
 * Eager cache of the database rows of the bbcodes and their attributes. It
 * consists of plain arrays only, which allows the OPcache to keep it in shared
 * memory, the `BBCode` objects are created by `BBCodeCache`.
 *
 * The localized button labels are deliberately not part of this cache, because
 * the bbcodes are already read during the bootstrap to merge the permissions,
 * including requests during the update to 6.3 that precede the creation of
 * `wcf1_bbcode_l10n`.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 *
 * @extends AbstractEagerCache<array{
 *     bbcodes: array<string, array<string, mixed>>,
 *     attributes: array<string, array<int, array<string, mixed>>>,
 * }>
 */
final class BBCodeRowCache extends AbstractEagerCache
{
    #[\Override]
    protected function getCacheData(): array
    {
        $data = [
            'bbcodes' => [],
            'attributes' => [],
        ];

        $sql = "SELECT  *
                FROM    wcf1_bbcode";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
        while ($row = $statement->fetchArray()) {
            $data['bbcodes'][$row['bbcodeTag']] = $row;
        }

        $sql = "SELECT      attribute.*, bbcode.bbcodeTag
                FROM        wcf1_bbcode_attribute attribute
                INNER JOIN  wcf1_bbcode bbcode
                ON          bbcode.bbcodeID = attribute.bbcodeID
                ORDER BY    attribute.attributeNo";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
        while ($row = $statement->fetchArray()) {
            $data['attributes'][$row['bbcodeTag']][$row['attributeNo']] = $row;
        }

        return $data;
    }
}
