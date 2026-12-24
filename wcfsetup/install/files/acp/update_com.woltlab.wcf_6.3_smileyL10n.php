<?php

/**
 * Migrates the title of smilies from the `smileyTitle` column of `wcf1_smiley`
 * (literal value or language variable) into the `wcf1_smiley_l10n` table.
 *
 * Titles entered in the ACP are owned by the administrator: their values are
 * migrated and their obsolete `wcf.smiley.title<id>` phrases are removed,
 * together with the phrases left behind by previously deleted smilies. Smilies
 * using any other phrase as their title have been delivered by a package, they
 * are linked to that phrase via `l10nIdentifier` and kept in sync with it.
 *
 * IMPORTANT ordering constraints for package.xml:
 * - The database script `acp/database/update_com.woltlab.wcf_6.3_step1.php`
 *   (adding the `l10nIdentifier` column and creating the `wcf1_smiley_l10n`
 *   table) must run BEFORE this script.
 * - The `smiley` PIP must run AFTER this script: a smiley created by the PIP
 *   before would be migrated from its empty `smileyTitle` column, losing the
 *   title written by the PIP.
 * - The database script `acp/database/update_com.woltlab.wcf_6.3_step3.php`
 *   (dropping the `smileyTitle` column) must run AFTER this script.
 *
 * @author    Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

use wcf\data\smiley\Smiley;
use wcf\system\cache\builder\SmileyCacheBuilder;
use wcf\system\l10n\L10nLanguageItemSource;
use wcf\system\l10n\L10nLanguageItemSync;
use wcf\system\language\LanguageFactory;
use wcf\system\WCF;

$sql = "SELECT  DISTINCT languageItem
        FROM    wcf1_language_item
        WHERE   languageItem IN (
                    SELECT  smileyTitle
                    FROM    wcf1_smiley
                )";
$statement = WCF::getDB()->prepare($sql);
$statement->execute();
$existingLanguageItems = $statement->fetchAll(\PDO::FETCH_COLUMN);

// This script owns the table's content at this point (idempotency on re-runs).
WCF::getDB()->prepare("DELETE FROM wcf1_smiley_l10n")->execute();

$ownLanguageItemPattern = '^wcf\.smiley\.title[0-9]+$';

$statement = WCF::getDB()->prepare("SELECT smileyID, smileyTitle FROM wcf1_smiley");
$statement->execute();
$updateStatement = WCF::getDB()->prepare("UPDATE wcf1_smiley SET l10nIdentifier = ? WHERE smileyID = ?");
while ($row = $statement->fetchArray()) {
    $isDelivered = \in_array($row['smileyTitle'], $existingLanguageItems, true)
        && \preg_match("~{$ownLanguageItemPattern}~", $row['smileyTitle']) !== 1;

    $updateStatement->execute([
        $isDelivered ? $row['smileyTitle'] : null,
        $row['smileyID'],
    ]);
}

// The phrases are removed only by the final `DELETE` below, so that a failure
// before it leaves them in place for a retry.
L10nLanguageItemSync::migrate(
    Smiley::getL10nDefinition(),
    static function (array $row) use ($existingLanguageItems): array {
        $isLanguageItem = \in_array($row['smileyTitle'], $existingLanguageItems, true);

        return [
            'sources' => [
                'smileyTitle' => new L10nLanguageItemSource(
                    languageItem: $isLanguageItem ? $row['smileyTitle'] : null,
                    literal: $row['smileyTitle'],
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

// Cached smilies were created without their localized values.
SmileyCacheBuilder::getInstance()->reset();
