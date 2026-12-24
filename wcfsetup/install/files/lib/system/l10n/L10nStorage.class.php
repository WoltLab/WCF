<?php

namespace wcf\system\l10n;

use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\language\LanguageFactory;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Reads and writes the localized values of a content type.
 *
 * Values are exchanged as a map of `languageID => value` per column. The key
 * `L10nStorage::MONOLINGUAL` (`0`) represents monolingual content which is
 * stored with `languageID = NULL`. Monolingual and multilingual values are
 * mutually exclusive per column, not per object: different columns may use
 * different language sets, so an object may hold a `languageID = NULL` row for
 * a monolingual column alongside per-language rows for a multilingual column.
 * A column that has no value for a written language id is stored as `NULL` and
 * treated as absent on read.
 *
 * All writes to a `*_l10n` table must go through this class.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @phpstan-type L10nValue array<non-negative-int, string>
 */
final class L10nStorage
{
    /**
     * pseudo language id representing the monolingual (`languageID = NULL`) row
     */
    public const MONOLINGUAL = 0;

    public function __construct(
        private readonly L10nDefinition $definition,
    ) {}

    /**
     * Returns the localized values of the given object as a map of
     * `columnName => [languageID => value]` using `MONOLINGUAL` as the key
     * for the monolingual row.
     *
     * @return array<string, L10nValue>
     */
    public function getValues(int $objectID): array
    {
        return $this->getValuesForObjects([$objectID])[$objectID] ?? [];
    }

    /**
     * Returns the localized values of the given objects as a map of
     * `columnName => [languageID => value]` using `MONOLINGUAL` as the key
     * for the monolingual row.
     *
     * @param non-empty-list<int> $objectIDs
     * @return array<int, array<string, L10nValue>>
     */
    public function getValuesForObjects(array $objectIDs): array
    {
        $columnList = \implode(', ', $this->definition->columnNames);
        $objectColumnName = $this->definition->objectColumnName;

        $conditionBuilder = new PreparedStatementConditionBuilder();
        $conditionBuilder->add("{$objectColumnName} IN (?)", [$objectIDs]);
        $sql = "SELECT  {$objectColumnName}, languageID, {$columnList}
                FROM    {$this->definition->l10nTableName}
                " . $conditionBuilder;
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditionBuilder->getParameters());

        $values = [];
        while ($row = $statement->fetchArray()) {
            $languageID = $row['languageID'] === null ? self::MONOLINGUAL : (int)$row['languageID'];
            foreach ($this->definition->columnNames as $columnName) {
                // A row exists for every language of any column, absent values are `NULL`.
                if ($row[$columnName] !== null) {
                    $values[$row[$objectColumnName]][$columnName][$languageID] = $row[$columnName];
                }
            }
        }

        return $values;
    }

    /**
     * Replaces the localized values of the given object.
     *
     * Expects a value map for every localized column. Each column may use its
     * own set of language ids; a row is written for every language id that
     * appears in any column and a column that lacks a value for that language
     * id is stored as `NULL`. Combining `MONOLINGUAL` with actual language ids
     * within the same column is invalid.
     *
     * For definitions that support the synchronization with language variables
     * the `isPristine` flag is maintained automatically: rows of a delivered
     * object (`identifier IS NOT NULL`) keep the flag for languages whose values
     * did not change, rows of user-created objects and changed values are
     * written as modified (`isPristine = 0`).
     *
     * @param array<string, L10nValue> $values `columnName => [languageID => value]`
     */
    public function setValues(int $objectID, array $values): void
    {
        $languageIDs = $this->validateValues($values);

        $supportsSync = $this->definition->supportsLanguageItemSync();
        $previousValues = [];
        $previousPristineLanguageIDs = [];
        $isDeliveredObject = false;
        if ($supportsSync) {
            $previousValues = $this->getValues($objectID);
            $previousPristineLanguageIDs = $this->getPristineLanguageIDs($objectID);
            $isDeliveredObject = $this->getIdentifier($objectID) !== null;

            if ($isDeliveredObject) {
                $values = $this->retainLanguageSpecificValues($values, $previousValues);
                $languageIDs = $this->validateValues($values);
            }
        }

        $columnList = \implode(', ', $this->definition->columnNames);
        $placeholders = \implode(', ', \array_fill(0, \count($this->definition->columnNames), '?'));
        if ($supportsSync) {
            $columnList .= ', isPristine';
            $placeholders .= ', ?';
        }

        $sql = "INSERT INTO {$this->definition->l10nTableName}
                            ({$this->definition->objectColumnName}, languageID, {$columnList})
                VALUES      (?, ?, {$placeholders})";
        $insertStatement = WCF::getDB()->prepare($sql);

        $sql = "DELETE FROM {$this->definition->l10nTableName}
                WHERE       {$this->definition->objectColumnName} = ?";
        $deleteStatement = WCF::getDB()->prepare($sql);

        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            $deleteStatement->execute([$objectID]);

            foreach ($languageIDs as $languageID) {
                $parameters = [
                    $objectID,
                    $languageID === self::MONOLINGUAL ? null : $languageID,
                ];
                foreach ($this->definition->columnNames as $columnName) {
                    $parameters[] = $values[$columnName][$languageID] ?? null;
                }
                if ($supportsSync) {
                    $parameters[] = $this->getPristineFlag(
                        $languageID,
                        $values,
                        $previousValues,
                        $previousPristineLanguageIDs,
                        $isDeliveredObject
                    );
                }

                $insertStatement->execute($parameters);
            }

            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }
    }

    /**
     * Determines the `isPristine` flag of a single row: a delivered object keeps
     * the flag for a language whose values did not change, everything else is
     * marked as modified.
     *
     * @param array<string, L10nValue> $values
     * @param array<string, L10nValue> $previousValues
     * @param list<int> $previousPristineLanguageIDs
     */
    private function getPristineFlag(
        int $languageID,
        array $values,
        array $previousValues,
        array $previousPristineLanguageIDs,
        bool $isDeliveredObject
    ): int {
        if (!$isDeliveredObject || !\in_array($languageID, $previousPristineLanguageIDs, true)) {
            return 0;
        }

        foreach ($this->definition->columnNames as $columnName) {
            $previousValue = self::normalizeValue($previousValues[$columnName][$languageID] ?? null);
            if ($previousValue !== self::normalizeValue($values[$columnName][$languageID] ?? null)) {
                return 0;
            }
        }

        return 1;
    }

    /**
     * Keeps the per-language values of a column when a monolingual value only
     * restates them. Forms submit a monolingual value whenever a single
     * language is installed, which would otherwise replace the pristine rows
     * of a delivered object and stop their synchronization for good.
     *
     * @param array<string, L10nValue> $values
     * @param array<string, L10nValue> $previousValues
     * @return array<string, L10nValue>
     */
    private function retainLanguageSpecificValues(array $values, array $previousValues): array
    {
        foreach ($this->definition->columnNames as $columnName) {
            if (\array_keys($values[$columnName]) !== [self::MONOLINGUAL]) {
                continue;
            }

            $previousColumnValues = $previousValues[$columnName] ?? [];
            if ($previousColumnValues === [] || isset($previousColumnValues[self::MONOLINGUAL])) {
                continue;
            }

            $value = self::normalizeValue($values[$columnName][self::MONOLINGUAL]);
            foreach ($previousColumnValues as $previousValue) {
                if (self::normalizeValue($previousValue) !== $value) {
                    continue 2;
                }
            }

            $values[$columnName] = $previousColumnValues;
        }

        return $values;
    }

    /**
     * Applies the normalization of `I18nHandler::readValues()`, so that a value
     * submitted unchanged through a form compares equal to the stored value.
     */
    private static function normalizeValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return StringUtil::unifyNewlines(StringUtil::trim($value));
    }

    /**
     * Synchronizes the given localized values into the table, only writing rows
     * that are still pristine (`isPristine = 1`) or missing. Rows an
     * administrator modified (`isPristine = 0`) are preserved. All written rows
     * are marked pristine.
     *
     * A monolingual value is never combined with per-language values: a modified
     * monolingual value applies to all languages and suppresses the synchronized
     * values, modified per-language values suppress a synchronized monolingual
     * value.
     *
     * Only valid for definitions that support the synchronization with language
     * variables.
     *
     * @param array<string, L10nValue> $values `columnName => [languageID => value]`
     */
    public function syncValues(int $objectID, array $values): void
    {
        if (!$this->definition->supportsLanguageItemSync()) {
            throw new \BadMethodCallException(
                "The l10n definition of '{$this->definition->l10nTableName}' does not support the synchronization with language variables."
            );
        }

        $languageIDs = $this->validateValues($values);

        // determine the language ids that were modified by an administrator and
        // must not be overwritten by the synchronization
        $sql = "SELECT  languageID, isPristine
                FROM    {$this->definition->l10nTableName}
                WHERE   {$this->definition->objectColumnName} = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$objectID]);
        $modifiedLanguageIDs = [];
        while ($row = $statement->fetchArray()) {
            if ($row['isPristine'] === 0) {
                $modifiedLanguageIDs[] = $row['languageID'] === null ? self::MONOLINGUAL : $row['languageID'];
            }
        }

        $columnList = \implode(', ', $this->definition->columnNames);
        $placeholders = \implode(', ', \array_fill(0, \count($this->definition->columnNames), '?'));
        $sql = "INSERT INTO {$this->definition->l10nTableName}
                            ({$this->definition->objectColumnName}, languageID, {$columnList}, isPristine)
                VALUES      (?, ?, {$placeholders}, 1)";
        $insertStatement = WCF::getDB()->prepare($sql);

        // only the pristine rows are replaced, administrator changes are kept
        $sql = "DELETE FROM {$this->definition->l10nTableName}
                WHERE       {$this->definition->objectColumnName} = ?
                        AND isPristine = ?";
        $deleteStatement = WCF::getDB()->prepare($sql);

        $modifiedAllLanguages = \in_array(self::MONOLINGUAL, $modifiedLanguageIDs, true);

        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            // Also removes pristine rows that were previously written next to a
            // modified monolingual value.
            $deleteStatement->execute([$objectID, 1]);

            foreach ($languageIDs as $languageID) {
                if ($modifiedAllLanguages || \in_array($languageID, $modifiedLanguageIDs, true)) {
                    continue;
                }
                if ($languageID === self::MONOLINGUAL && $modifiedLanguageIDs !== []) {
                    continue;
                }

                $parameters = [
                    $objectID,
                    $languageID === self::MONOLINGUAL ? null : $languageID,
                ];
                foreach ($this->definition->columnNames as $columnName) {
                    $parameters[] = $values[$columnName][$languageID] ?? null;
                }

                $insertStatement->execute($parameters);
            }

            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }
    }

    /**
     * Removes all localized values of the given object, including the values
     * modified by an administrator.
     *
     * Values are removed implicitly with their object. Use this method if the
     * existing values must not be retained by a following `syncValues()`.
     */
    public function deleteValues(int $objectID): void
    {
        $sql = "DELETE FROM {$this->definition->l10nTableName}
                WHERE       {$this->definition->objectColumnName} = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$objectID]);
    }

    /**
     * Resolves the effective value from a `languageID => value` map using the
     * deterministic fallback chain: monolingual value, requested language,
     * default language, lowest language id.
     *
     * @param L10nValue $values
     */
    public static function resolveValue(array $values, ?int $languageID = null): string
    {
        if ($values === []) {
            return '';
        }

        if (isset($values[self::MONOLINGUAL])) {
            return $values[self::MONOLINGUAL];
        }

        $languageID ??= WCF::getLanguage()->languageID;
        if (isset($values[$languageID])) {
            return $values[$languageID];
        }

        $defaultLanguageID = LanguageFactory::getInstance()->getDefaultLanguageID();
        if (isset($values[$defaultLanguageID])) {
            return $values[$defaultLanguageID];
        }

        return $values[\min(\array_keys($values))];
    }

    /**
     * Returns a correlated sub select that resolves the effective value of the
     * given column for use in `SELECT`, `ORDER BY` or `WHERE` clauses. The
     * fallback chain matches `resolveValue()`.
     */
    public function getSubSelect(string $columnName, string $tableAlias, ?int $languageID = null): string
    {
        if (!\in_array($columnName, $this->definition->columnNames, true)) {
            throw new \InvalidArgumentException("Unknown localized column '{$columnName}'.");
        }

        $languageID ??= WCF::getLanguage()->languageID;
        $defaultLanguageID = LanguageFactory::getInstance()->getDefaultLanguageID();

        return "(
            SELECT      {$columnName}
            FROM        {$this->definition->l10nTableName}
            WHERE       {$this->definition->objectColumnName} = {$tableAlias}.{$this->definition->objectColumnName}
                    AND {$columnName} IS NOT NULL
            ORDER BY    CASE
                            WHEN languageID IS NULL THEN -3
                            WHEN languageID = {$languageID} THEN -2
                            WHEN languageID = {$defaultLanguageID} THEN -1
                            ELSE languageID
                        END
            LIMIT       1
        )";
    }

    /**
     * Validates the given values and returns the union of language ids across
     * all columns.
     *
     * @param array<string, L10nValue> $values
     * @return list<int>
     */
    private function validateValues(array $values): array
    {
        $expectedColumns = $this->definition->columnNames;
        $givenColumns = \array_keys($values);
        \sort($expectedColumns);
        \sort($givenColumns);
        if ($expectedColumns !== $givenColumns) {
            throw new \InvalidArgumentException(\sprintf(
                "Expected values for the columns [%s], got [%s].",
                \implode(', ', $this->definition->columnNames),
                \implode(', ', \array_keys($values)),
            ));
        }

        $languageIDs = [];
        foreach ($values as $columnName => $columnValues) {
            if ($columnValues === []) {
                throw new \InvalidArgumentException("Missing values for column '{$columnName}'.");
            }

            $columnLanguageIDs = \array_keys($columnValues);
            if (\in_array(self::MONOLINGUAL, $columnLanguageIDs, true) && \count($columnLanguageIDs) > 1) {
                throw new \InvalidArgumentException(\sprintf(
                    "The monolingual value of column '%s' cannot be combined with language specific values.",
                    $columnName,
                ));
            }

            $languageIDs = [...$languageIDs, ...$columnLanguageIDs];
        }

        $languageIDs = \array_values(\array_unique($languageIDs));
        \sort($languageIDs);

        return $languageIDs;
    }

    /**
     * Returns the language variable identifier of the given object or `null`
     * for user-created objects.
     */
    private function getIdentifier(int $objectID): ?string
    {
        $sql = "SELECT  {$this->definition->identifierColumnName}
                FROM    {$this->definition->primaryTableName}
                WHERE   {$this->definition->objectColumnName} = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$objectID]);

        return $statement->fetchSingleColumn() ?: null;
    }

    /**
     * Returns the language ids of the object's rows that are still pristine.
     *
     * @return list<int>
     */
    private function getPristineLanguageIDs(int $objectID): array
    {
        $sql = "SELECT  languageID
                FROM    {$this->definition->l10nTableName}
                WHERE   {$this->definition->objectColumnName} = ?
                    AND isPristine = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$objectID, 1]);

        $languageIDs = [];
        while ($row = $statement->fetchArray()) {
            $languageIDs[] = $row['languageID'] === null ? self::MONOLINGUAL : (int)$row['languageID'];
        }

        return $languageIDs;
    }
}
