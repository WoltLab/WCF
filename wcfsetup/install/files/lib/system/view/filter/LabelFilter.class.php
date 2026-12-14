<?php

namespace wcf\system\view\filter;

use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectList;
use wcf\data\label\group\ViewableLabelGroup;
use wcf\system\form\builder\field\AbstractFormField;
use wcf\system\form\builder\field\label\LabelFormField;
use wcf\system\view\filter\exception\InvalidFilterValue;
use wcf\system\WCF;
use wcf\util\HtmlString;

/**
 * Filter that allows to filter a list view by labels.
 *
 * @author      Marcel Werk
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
class LabelFilter extends AbstractFilter
{
    public function __construct(
        private readonly ViewableLabelGroup $labelGroup,
        private readonly int $objectTypeID,
        string $id,
        string $databaseColumn = ''
    ) {
        parent::__construct($id, '', $databaseColumn);
    }

    #[\Override]
    public function getFormField(): AbstractFormField
    {
        return LabelFormField::create($this->id)
            ->label(HtmlString::fromText($this->getLabel()))
            ->objectProperty('labelIDs')
            ->labelGroup($this->labelGroup)
            ->maxSelection(\max(1, \count($this->labelGroup->getLabelIDs())))
            ->invertible();
    }

    #[\Override]
    public function getLabel(): string
    {
        return $this->labelGroup->getTitle();
    }

    /**
     * Restricts the list to objects with any of the selected labels. The value `-1` matches
     * objects without any label of the label group.
     */
    #[\Override]
    public function applyFilter(DatabaseObjectList $list, string $value): void
    {
        $values = $this->parseValues($value);
        if ($values === []) {
            throw new InvalidFilterValue("Invalid value '{$value}' for filter '{$this->id}' given.");
        }

        $labelIDs = [];
        foreach ($values as $labelID) {
            if ($labelID === -1) {
                continue;
            }

            if ($this->labelGroup->getLabel($labelID) === null) {
                throw new InvalidFilterValue("Invalid value '{$value}' for filter '{$this->id}' given.");
            }

            $labelIDs[] = $labelID;
        }

        $objectIDColumn = $this->getObjectIDColumnName($list);
        $conditions = [];
        $parameters = [];

        if ($labelIDs !== []) {
            $conditions[] = "{$objectIDColumn} IN (
                SELECT  objectID
                FROM    wcf1_label_object
                WHERE   objectTypeID = ?
                    AND labelID IN (?)
            )";
            $parameters[] = $this->objectTypeID;
            $parameters[] = $labelIDs;
        }

        if (\in_array(-1, $values, true)) {
            $groupLabelIDs = $this->labelGroup->getLabelIDs();

            // Every object lacks the labels of a group without any labels.
            if ($groupLabelIDs === []) {
                return;
            }

            $conditions[] = "{$objectIDColumn} NOT IN (
                SELECT  objectID
                FROM    wcf1_label_object
                WHERE   objectTypeID = ?
                    AND labelID IN (?)
            )";
            $parameters[] = $this->objectTypeID;
            $parameters[] = $groupLabelIDs;
        }

        $list->getConditionBuilder()->add('(' . \implode(' OR ', $conditions) . ')', $parameters);
    }

    /**
     * Returns the column that holds the id of the labeled object. This is the
     * primary key of the list unless a database column has been given, e.g.
     * if the labels are assigned to a parent object.
     *
     * @param DatabaseObjectList<DatabaseObject> $list
     */
    private function getObjectIDColumnName(DatabaseObjectList $list): string
    {
        return $this->databaseColumn ?: $list->getDatabaseTableAlias() . '.' . $list->getDatabaseTableIndexName();
    }

    #[\Override]
    public function renderValue(string $value): string
    {
        $titles = \array_map(
            fn(int $labelID): string => $labelID === -1
                ? WCF::getLanguage()->get('wcf.label.withoutSelection')
                : $this->labelGroup->getLabel($labelID)->getTitle(),
            $this->parseValues($value)
        );

        return \implode(', ', $titles);
    }

    #[\Override]
    public function serializeValue(mixed $value): string
    {
        if (\is_array($value) && isset($value[$this->labelGroup->groupID])) {
            return \implode(',', (array)$value[$this->labelGroup->groupID]);
        }

        return '';
    }

    /**
     * Returns the selected label ids, which may contain `-1`, as a list if more than one label
     * can be selected, otherwise as a single value.
     *
     * @return int|list<int>
     */
    #[\Override]
    public function unserializeValue(string $value): int|array
    {
        $values = $this->parseValues($value);
        if (\count($this->labelGroup->getLabelIDs()) > 1) {
            return $values;
        }

        return $values[0] ?? 0;
    }

    /**
     * @return list<int>
     */
    private function parseValues(string $value): array
    {
        if ($value === '') {
            return [];
        }

        return \array_values(\array_unique(\array_map(
            static fn(string $labelID) => (int)$labelID,
            \explode(',', $value)
        )));
    }

    #[\Override]
    public function getFormDataId(): string
    {
        // `LabelFormField` stores form data values always under the key `labelIDs`.
        return 'labelIDs';
    }
}
