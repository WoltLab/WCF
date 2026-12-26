<?php

/**
 * Migrates the editor button label of bbcodes from the `buttonLabel` column of
 * `wcf1_bbcode` (literal value or language variable) into the
 * `wcf1_bbcode_l10n` table.
 *
 * Labels entered in the ACP are owned by the administrator: their values are
 * migrated and their obsolete `wcf.editor.button.button<id>` phrases are
 * removed, together with the phrases left behind by previously deleted
 * bbcodes. Bbcodes using any other phrase as their label have been delivered
 * by a package, they are linked to that phrase via `l10nIdentifier` and kept
 * in sync with it.
 *
 * IMPORTANT ordering constraints for package.xml:
 * - The database script `acp/database/update_com.woltlab.wcf_6.3_step1.php`
 *   (adding the `l10nIdentifier` column and creating the `wcf1_bbcode_l10n`
 *   table) must run BEFORE this script.
 * - The `bbcode` PIP must run AFTER this script: a bbcode created by the PIP
 *   before would be migrated from its empty `buttonLabel` column, losing the
 *   label written by the PIP.
 * - The database script `acp/database/update_com.woltlab.wcf_6.3_step3.php`
 *   (dropping the `buttonLabel` column) must run AFTER this script.
 *
 * @author    Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

use wcf\data\bbcode\BBCode;
use wcf\system\cache\builder\BBCodeCacheBuilder;
use wcf\system\l10n\L10nLanguageItemSource;
use wcf\system\l10n\L10nLanguageItemSync;
use wcf\system\language\LanguageFactory;
use wcf\system\WCF;

$sql = "SELECT  DISTINCT languageItem
        FROM    wcf1_language_item
        WHERE   languageItem IN (
                    SELECT  buttonLabel
                    FROM    wcf1_bbcode
                )";
$statement = WCF::getDB()->prepare($sql);
$statement->execute();
$existingLanguageItems = $statement->fetchAll(\PDO::FETCH_COLUMN);

// This script owns the table's content at this point (idempotency on re-runs).
WCF::getDB()->prepare("DELETE FROM wcf1_bbcode_l10n")->execute();

$ownLanguageItemPattern = '^wcf\.editor\.button\.button[0-9]+$';

$statement = WCF::getDB()->prepare("SELECT bbcodeID, buttonLabel FROM wcf1_bbcode");
$statement->execute();
$updateStatement = WCF::getDB()->prepare("UPDATE wcf1_bbcode SET l10nIdentifier = ? WHERE bbcodeID = ?");
while ($row = $statement->fetchArray()) {
    $isDelivered = \in_array($row['buttonLabel'], $existingLanguageItems, true)
        && \preg_match("~{$ownLanguageItemPattern}~", $row['buttonLabel']) !== 1;

    $updateStatement->execute([
        $isDelivered ? $row['buttonLabel'] : null,
        $row['bbcodeID'],
    ]);
}

// The phrases are removed only by the final `DELETE` below, so that a failure
// before it leaves them in place for a retry.
L10nLanguageItemSync::migrate(
    BBCode::getL10nDefinition(),
    static function (array $row) use ($existingLanguageItems): ?array {
        // Most bbcodes have no editor button.
        if ($row['buttonLabel'] === '') {
            return null;
        }

        $isLanguageItem = \in_array($row['buttonLabel'], $existingLanguageItems, true);

        return [
            'sources' => [
                'buttonLabel' => new L10nLanguageItemSource(
                    languageItem: $isLanguageItem ? $row['buttonLabel'] : null,
                    literal: $row['buttonLabel'],
                ),
            ],
        ];
    }
);

$sql = "DELETE FROM wcf1_language_item
        WHERE       languageItem REGEXP ?";
$statement = WCF::getDB()->prepare($sql);
$statement->execute([$ownLanguageItemPattern]);
if ($statement->getAffectedRows() > 0) {
    LanguageFactory::getInstance()->deleteLanguageCache();
}

// Cached bbcodes contain neither `l10nIdentifier` nor the collection.
BBCodeCacheBuilder::getInstance()->reset();
