<?php

namespace wcf\data\devtools\missing\language\item;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\language\Language;
use wcf\system\WCF;

/**
 * Builder for creating, updating and deleting missing language item log entries.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<DevtoolsMissingLanguageItem>
 */
final class DevtoolsMissingLanguageItemBuilder extends DatabaseObjectBuilder
{
    public function setLanguage(?Language $language): static
    {
        $this->properties['languageID'] = $language?->languageID;

        return $this;
    }

    public function setLanguageItem(string $languageItem): static
    {
        $this->properties['languageItem'] = $languageItem;

        return $this;
    }

    public function setLastTime(int $lastTime): static
    {
        $this->properties['lastTime'] = $lastTime;

        return $this;
    }

    /**
     * @param list<array<string, mixed>> $stackTrace
     */
    public function setStackTrace(array $stackTrace): static
    {
        $this->properties['stackTrace'] = \json_encode($stackTrace, \JSON_THROW_ON_ERROR);

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['languageItem', 'lastTime', 'stackTrace'];
    }

    /**
     * Deletes all log entries.
     */
    public static function clearAll(): void
    {
        $sql = "DELETE FROM " . DevtoolsMissingLanguageItem::getDatabaseTableName();
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
    }

    /**
     * Deletes the log entries whose language item exists by now.
     */
    public static function clearResolved(): void
    {
        $sql = "DELETE      devtools_missing_language_item
                FROM        wcf1_devtools_missing_language_item devtools_missing_language_item
                INNER JOIN  wcf1_language_item language_item
                ON          language_item.languageItem = devtools_missing_language_item.languageItem
                        AND language_item.languageID = devtools_missing_language_item.languageID";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
    }
}
