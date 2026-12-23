<?php

namespace wcf\system\gridView;

use wcf\action\ApiAction;
use wcf\action\GridViewColumnConfigurationAction;
use wcf\action\GridViewFilterAction;
use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectList;
use wcf\event\IPsr14Event;
use wcf\system\event\EventHandler;
use wcf\system\view\filter\exception\InvalidFilterValue;
use wcf\system\interaction\bulk\IBulkInteraction;
use wcf\system\interaction\bulk\IBulkInteractionProvider;
use wcf\system\interaction\Divider;
use wcf\system\interaction\IInteraction;
use wcf\system\interaction\IInteractionProvider;
use wcf\system\interaction\InteractionContextMenuComponent;
use wcf\system\interaction\InteractionContextMenuComponentConfiguration;
use wcf\system\request\LinkHandler;
use wcf\system\view\filter\IViewFilter;
use wcf\system\view\filter\ViewFilterGroup;
use wcf\system\view\ViewPrimaryButton;
use wcf\system\WCF;
use wcf\util\HtmlString;
use wcf\util\StringUtil;

/**
 * Abstract implementation of a grid view.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @template TDatabaseObject of DatabaseObject
 * @template TDatabaseObjectList of DatabaseObjectList
 */
abstract class AbstractGridView
{
    /**
     * @var GridViewColumn[]
     */
    private array $columns = [];

    /**
     * @var IInteraction[]
     */
    private array $quickInteractions = [];

    /**
     * @var TDatabaseObject[]
     */
    protected array $objects;

    protected int $objectCount;

    /**
     * @var TDatabaseObjectList
     */
    protected DatabaseObjectList $objectList;

    private IGridViewRowLink $rowLink;
    private int $rowsPerPage = 20;
    private string $baseUrl = '';
    private string $defaultSortField = '';
    private string $defaultSortOrder = 'ASC';
    private string $sortField = '';
    private string $sortOrder = 'ASC';
    private int $pageNo = 1;
    private string|int|null $objectIDFilter = null;
    private ?IInteractionProvider $interactionProvider = null;
    private ?IBulkInteractionProvider $bulkInteractionProvider = null;
    private InteractionContextMenuComponent $interactionContextMenuComponent;
    private string $markAsReadEndpoint = '';
    private bool $columnConfigurable = false;
    private ?ViewPrimaryButton $primaryButton = null;

    /**
     * @var ?list<string>
     */
    private ?array $visibleColumnIDs = null;

    /**
     * @var array<string, string|int>
     */
    private array $activeFilters = [];

    /**
     * @var array<string, IViewFilter>
     */
    private array $availableFilters = [];

    /**
     * @var array<string, array{id: string, label: HtmlString|string, filterIDs: list<string>}>
     */
    private array $filterGroups = [];

    /**
     * @var array<string, array{
     *  filter: IViewFilter,
     *  target: ?string,
     *  insertBefore: bool,
     * }>
     */
    private array $extraFilters = [];

    /**
     * unique identifier of this view to prevent collisions
     */
    private string $uniqueID;

    /**
     * Adds a new column to the grid view.
     */
    public function addColumn(GridViewColumn $column): void
    {
        $this->columns[] = $column;
    }

    /**
     * Adds a new column to the grid view at the position before the specific id.
     */
    public function addColumnBefore(GridViewColumn $column, string $beforeID): void
    {
        $position = -1;

        foreach ($this->getColumns() as $key => $existingColumn) {
            if ($existingColumn->getID() === $beforeID) {
                $position = $key;
                break;
            }
        }

        if ($position === -1) {
            throw new \InvalidArgumentException("Invalid column id '{$beforeID}' given.");
        }

        array_splice($this->columns, $position, 0, [
            $column,
        ]);
    }

    /**
     * Adds a new column to the grid view at the position after the specific id.
     */
    public function addColumnAfter(GridViewColumn $column, string $afterID): void
    {
        $position = -1;

        foreach ($this->getColumns() as $key => $existingColumn) {
            if ($existingColumn->getID() === $afterID) {
                $position = $key;
                break;
            }
        }

        if ($position === -1) {
            throw new \InvalidArgumentException("Invalid column id '{$afterID}' given.");
        }

        array_splice($this->columns, $position + 1, 0, [
            $column,
        ]);
    }

    /**
     * Adds multiple new columns to the grid view.
     *
     * @param GridViewColumn[] $columns
     */
    public function addColumns(array $columns): void
    {
        foreach ($columns as $column) {
            $this->addColumn($column);
        }
    }

    /**
     * Returns all columns of the grid view.
     *
     * @return GridViewColumn[]
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * Returns all visible (non-hidden) columns of the grid view.
     *
     * @return GridViewColumn[]
     */
    public function getVisibleColumns(): array
    {
        return \array_filter($this->getColumns(), fn($column) => $this->isColumnVisible($column));
    }

    /**
     * Returns true if the given column is visible. The title column is always
     * visible, the visibility of the other columns can be configured by the
     * user if this grid view is column configurable.
     *
     * @since 6.3
     */
    public function isColumnVisible(GridViewColumn $column): bool
    {
        if ($column->isTitleColumn()) {
            return true;
        }

        if ($this->visibleColumnIDs !== null) {
            return \in_array($column->getID(), $this->visibleColumnIDs, true);
        }

        return !$column->isHidden();
    }

    /**
     * Returns all columns whose visibility can be configured by the user.
     *
     * @return GridViewColumn[]
     * @since 6.3
     */
    public function getConfigurableColumns(): array
    {
        $this->init();

        return \array_filter($this->getColumns(), static fn($column) => !$column->isTitleColumn());
    }

    /**
     * Sets whether the user can configure the visible columns of this grid view.
     *
     * @since 6.3
     */
    public function setColumnConfigurable(bool $columnConfigurable = true): void
    {
        $this->columnConfigurable = $columnConfigurable;
    }

    /**
     * Returns true if the user can configure the visible columns of this grid view.
     *
     * @since 6.3
     */
    public function isColumnConfigurable(): bool
    {
        return $this->columnConfigurable;
    }

    /**
     * Sets the ids of the columns that are visible instead of the default
     * visibility of the columns. Has no effect unless this grid view is
     * column configurable.
     *
     * @param list<string> $columnIDs
     * @since 6.3
     */
    public function setVisibleColumnIDs(array $columnIDs): void
    {
        if (!$this->isColumnConfigurable()) {
            return;
        }

        $this->visibleColumnIDs = $columnIDs;
    }

    /**
     * Returns the ids of the visible columns or null if the default
     * visibility of the columns is used.
     *
     * @return ?list<string>
     * @since 6.3
     */
    public function getVisibleColumnIDs(): ?array
    {
        if ($this->visibleColumnIDs === null) {
            return null;
        }

        return \array_values(\array_map(
            static fn($column) => $column->getID(),
            $this->getVisibleColumns()
        ));
    }

    /**
     * Returns the endpoint for the column configuration action.
     *
     * @since 6.3
     */
    public function getColumnConfigurationEndpoint(): string
    {
        return LinkHandler::getInstance()->getControllerLink(
            GridViewColumnConfigurationAction::class,
            ['gridView' => \get_class($this), 'gridViewParameters' => $this->getParameters()]
        );
    }

    /**
     * Returns the column with the given id or null if no such column exists.
     */
    public function getColumn(string $id): ?GridViewColumn
    {
        foreach ($this->getColumns() as $column) {
            if ($column->getID() === $id) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Returns all columns that are sortable.
     *
     * @return GridViewColumn[]
     */
    public function getSortableColumns(): array
    {
        return \array_filter($this->getColumns(), fn($column) => $column->isSortable());
    }

    /**
     * Returns true, if this grid view has at least one sortable column.
     *
     * @since 6.3
     */
    public function isSortable(): bool
    {
        return $this->getSortableColumns() !== [];
    }

    /**
     * Sets the interaction provider that is used to render the interaction context menu.
     */
    public function setInteractionProvider(IInteractionProvider $provider): void
    {
        $this->interactionProvider = $provider;
    }

    /**
     * Returns the interaction provider of the grid view.
     */
    public function getInteractionProvider(): ?IInteractionProvider
    {
        return $this->interactionProvider;
    }

    /**
     * Sets the bulk interaction provider for this grid view.
     */
    public function setBulkInteractionProvider(IBulkInteractionProvider $provider): void
    {
        $this->bulkInteractionProvider = $provider;
    }

    /**
     * Returns the bulk interaction provider of the grid view.
     */
    public function getBulkInteractionProvider(): ?IBulkInteractionProvider
    {
        return $this->bulkInteractionProvider;
    }

    public function getBulkInteractionProviderClassName(): string
    {
        if (!$this->hasBulkInteractions()) {
            return '';
        }

        return \get_class($this->getBulkInteractionProvider());
    }

    /**
     * Returns true, if this grid view has interactions.
     */
    public function hasInteractions(): bool
    {
        return $this->interactionProvider !== null || $this->quickInteractions !== [];
    }

    /**
     * Adds a quick interaction.
     */
    public function addQuickInteraction(IInteraction $interaction): void
    {
        $this->quickInteractions[] = $interaction;
    }

    /**
     * Returns true if this grid view has bulk interactions.
     */
    public function hasBulkInteractions(): bool
    {
        return $this->getBulkInteractionProvider() !== null
            && $this->getBulkInteractionProvider()->getInteractions() !== [];
    }

    /**
     * Returns the quick interactions.
     *
     * @return IInteraction[]
     */
    public function getQuickInteractions(): array
    {
        return $this->quickInteractions;
    }

    /**
     * Renders the grid view and returns the HTML code.
     */
    public function render(): string
    {
        $this->init();

        return WCF::getTPL()->render('wcf', 'shared_gridView', ['view' => $this]);
    }

    /**
     * Renders the header columns and returns the HTML code.
     *
     * @since 6.3
     */
    public function renderHeaderColumns(): string
    {
        $this->init();

        return WCF::getTPL()->render('wcf', 'shared_gridViewHeaderColumns', ['view' => $this]);
    }

    /**
     * Renders the rows and returns the HTML code.
     */
    public function renderRows(): string
    {
        $this->init();
        $this->prepareRenderers();

        return WCF::getTPL()->render('wcf', 'shared_gridViewRows', ['view' => $this]);
    }

    /**
     * Renders the given grid view column.
     *
     * @param TDatabaseObject $row
     */
    public function renderColumn(GridViewColumn $column, DatabaseObject $row): string
    {
        $value = $this->getData($row, $column->getID());
        if ($value !== null && $column->encodeValue()) {
            $value = StringUtil::encodeHTML($value);
        }

        $value = $column->render($value, $row);

        if (
            isset($this->rowLink)
            && $column->applyRowLink()
            && $this->rowLink->isAvailable($row)
        ) {
            $value = $this->rowLink->render($value, $row, $column->isTitleColumn());
        }

        if ($column->hasMarkAsReadButton() && $this->rowIsNew($row)) {
            $value = $this->renderMarkAsReadButton($row) . $value;
        }

        return $value;
    }

    /**
     * Returns the view of the interaction context menu.
     */
    public function getInteractionContextMenuComponent(): InteractionContextMenuComponent
    {
        if ($this->interactionProvider === null) {
            throw new \BadMethodCallException("Missing interaction provider.");
        }

        if (!isset($this->interactionContextMenuComponent)) {
            $this->interactionContextMenuComponent = new InteractionContextMenuComponent(
                $this->interactionProvider,
                InteractionContextMenuComponentConfiguration::forGhost(),
            );
        }

        return $this->interactionContextMenuComponent;
    }

    /**
     * Renders the initialization code for the interactions of the grid view.
     */
    public function renderInteractionInitialization(): string
    {
        $code = '';
        if ($this->interactionProvider !== null) {
            $code = $this->getInteractionContextMenuComponent()->renderInitialization($this->getID() . '_table');
        }

        if ($this->quickInteractions !== []) {
            $code .= "\n";
            $code .= \implode("\n", \array_map(
                fn($interaction) => $interaction->renderInitialization($this->getID() . '_table'),
                $this->getQuickInteractions()
            ));
        }

        if (isset($this->rowLink)) {
            $code .= "\n";
            $code .= $this->rowLink->renderInitialization($this->getID() . '_table');
        }

        return $code;
    }

    /**
     * Renders the initialization code for the bulk interactions of the grid view.
     */
    public function renderBulkInteractionInitialization(): string
    {
        if (!$this->hasBulkInteractions()) {
            return '';
        }

        return \implode("\n", \array_map(
            fn(IBulkInteraction $interaction) => $interaction->renderInitialization($this->getID() . '_table'),
            \array_filter(
                $this->getBulkInteractionProvider()->getInteractions(),
                static fn(IBulkInteraction|Divider $interaction) => $interaction instanceof IBulkInteraction
            )
        ));
    }

    /**
     * Renders the interactions for the given row.
     *
     * @param TDatabaseObject $row
     */
    public function renderInteractionContextMenuButton(DatabaseObject $row): string
    {
        if ($this->interactionProvider === null) {
            return '';
        }

        return $this->getInteractionContextMenuComponent()->renderButton($row);
    }

    /**
     * Renders the interactions for the given row.
     *
     * @param TDatabaseObject $row
     */
    public function renderQuickInteractions(DatabaseObject $row): string
    {
        $availableInteractions = \array_filter(
            $this->getQuickInteractions(),
            static fn($interaction) => $interaction->isAvailable($row)
        );

        return \implode("\n", \array_map(
            static fn($interaction) => $interaction->render($row),
            $availableInteractions
        ));
    }

    /**
     * Returns the row data for the given identifier.
     *
     * @param TDatabaseObject $row
     */
    protected function getData(DatabaseObject $row, string $identifier): mixed
    {
        return $row->__get($identifier);
    }

    /**
     * Counts the pages of the grid view.
     */
    public function countPages(): int
    {
        return (int)\ceil($this->countRows() / $this->getRowsPerPage());
    }

    /**
     * Returns the class name of this grid view.
     */
    public function getClassName(): string
    {
        return \get_class($this);
    }

    /**
     * Returns true, if this grid view is accessible for the active user.
     *
     * @deprecated 6.3 The default implementation exists for backwards compatibility only and will be
     *             removed with 6.4, this method becomes abstract. Implement it in your grid view.
     */
    public function isAccessible(): bool
    {
        if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
            throw new \BadMethodCallException(
                \sprintf(
                    "'%s' does not implement 'isAccessible()' which grants everybody access to this grid view. This method becomes abstract with version 6.4, please implement it and return whether the active user is allowed to see this grid view.",
                    $this->getClassName(),
                )
            );
        }

        return true;
    }

    /**
     * Returns the id of this grid view.
     */
    public function getID(): string
    {
        if (!isset($this->uniqueID)) {
            // This must be as unique as possible to avoid collisions with
            // list views generated for the same class and parameters within
            // the same page. This can happen when an identically configured
            // view in a box appears on the page.
            $this->uniqueID = \sprintf(
                '%s_%s',
                \str_replace('\\', '_', static::class),
                \bin2hex(\random_bytes(20)),
            );
        }

        return $this->uniqueID;
    }

    /**
     * Returns the key used to store the selected items in the browser.
     *
     * Unlike `getID()` this value must be stable across requests, otherwise the
     * selection is lost whenever the page is loaded again.
     */
    public function getSelectionKey(): string
    {
        $key = \str_replace('\\', '_', static::class);

        $parameters = $this->getParameters();
        if ($parameters !== []) {
            $key .= '_' . \sha1(\serialize($parameters));
        }

        return $key;
    }

    /**
     * Sets the base url of the grid view.
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = $url;
    }

    /**
     * Returns the base url of the grid view.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Sets the default sort field of the grid view.
     */
    public function setDefaultSortField(string $sortField): void
    {
        $this->defaultSortField = $sortField;
        $this->setSortField($sortField);
    }

    /**
     * Sets the default sort order of the grid view.
     */
    public function setDefaultSortOrder(string $sortOrder): void
    {
        if ($sortOrder !== 'ASC' && $sortOrder !== 'DESC') {
            throw new \InvalidArgumentException("Invalid value '{$sortOrder}' as default sort order given.");
        }

        $this->defaultSortOrder = $sortOrder;
        $this->setSortOrder($sortOrder);
    }

    /**
     * Returns the default sort field of the grid view.
     */
    public function getDefaultSortField(): string
    {
        return $this->defaultSortField;
    }

    /**
     * Returns the sort order of the grid view.
     */
    public function getDefaultSortOrder(): string
    {
        return $this->defaultSortOrder;
    }

    /**
     * Sets the sort field of the grid view.
     */
    public function setSortField(string $sortField): void
    {
        $this->sortField = $sortField;
    }

    /**
     * Sets the sort order of the grid view.
     */
    public function setSortOrder(string $sortOrder): void
    {
        if ($sortOrder !== 'ASC' && $sortOrder !== 'DESC') {
            throw new \InvalidArgumentException("Invalid value '{$sortOrder}' as sort order given.");
        }

        $this->sortOrder = $sortOrder;
    }

    /**
     * Returns the sort field of the grid view.
     */
    public function getSortField(): string
    {
        return $this->sortField;
    }

    /**
     * Returns the sort order of the grid view.
     */
    public function getSortOrder(): string
    {
        return $this->sortOrder;
    }

    /**
     * Returns the page number.
     */
    public function getPageNo(): int
    {
        return $this->pageNo;
    }

    /**
     * Sets the page number.
     */
    public function setPageNo(int $pageNo): void
    {
        $this->pageNo = $pageNo;
    }

    /**
     * Returns the number of rows per page.
     */
    public function getRowsPerPage(): int
    {
        return $this->rowsPerPage;
    }

    /**
     * Sets the number of rows per page.
     */
    public function setRowsPerPage(int $rowsPerPage): void
    {
        $this->rowsPerPage = $rowsPerPage;
    }

    /**
     * Returns true, if the grid view is filterable.
     */
    public function isFilterable(): bool
    {
        return $this->getAvailableFilters() !== [];
    }

    /**
     * Returns the endpoint for the filter action.
     */
    public function getFilterActionEndpoint(): string
    {
        return LinkHandler::getInstance()->getControllerLink(
            GridViewFilterAction::class,
            ['gridView' => \get_class($this), 'gridViewParameters' => $this->getParameters()]
        );
    }

    /**
     * Sets the active filter values.
     *
     * @param array<string, string|int> $filters
     */
    public function setActiveFilters(array $filters): void
    {
        $this->activeFilters = $filters;
    }

    /**
     * Returns the active filter values.
     *
     * @return array<string, string|int>
     */
    public function getActiveFilters(): array
    {
        return $this->activeFilters;
    }

    /**
     * Returns the label for the given filter.
     */
    public function getFilterLabel(string $id): string
    {
        if (!isset($this->availableFilters[$id])) {
            throw new \LogicException("Unknown filter '" . $id . "'.");
        }

        if (!isset($this->activeFilters[$id])) {
            throw new \LogicException("No value for filter '" . $id . "' found.");
        }

        $value = $this->availableFilters[$id]->renderValue($this->activeFilters[$id]);

        return $this->availableFilters[$id]->getLabel() . ($value !== '' ? ': ' . $value : '');
    }

    /**
     * Gets the additional parameters of the grid view.
     *
     * @return mixed[]
     */
    public function getParameters(): array
    {
        return [];
    }

    /**
     * Adds the given row link to the grid view.
     */
    public function addRowLink(IGridViewRowLink $rowLink): void
    {
        $this->rowLink = $rowLink;
    }

    /**
     * Returns the id for the given row.
     *
     * @param TDatabaseObject $row
     */
    public function getObjectID(DatabaseObject $row): string|int
    {
        return $row->getObjectID();
    }

    /**
     * Filters the grid view by the given object id.
     */
    public function setObjectIDFilter(string|int|null $objectID): void
    {
        $this->objectIDFilter = $objectID;
    }

    /**
     * Returns the object id by which the grid view is filtered.
     */
    public function getObjectIDFilter(): string|int|null
    {
        return $this->objectIDFilter;
    }

    /**
     * Fires the initialized event.
     */
    protected function fireInitializedEvent(): void
    {
        $event = $this->getInitializedEvent();
        if ($event === null) {
            return;
        }

        EventHandler::getInstance()->fire($event);
    }

    private function buildAvailableFilters(): void
    {
        $filters = [];
        foreach ($this->getColumns() as $column) {
            if ($column->getFilter() !== null) {
                $filters[] = $column->getFilter();
            }
        }

        foreach ($this->extraFilters as $filterData) {
            $filter = $filterData['filter'];

            if ($filterData['target'] === null) {
                if ($filterData['insertBefore']) {
                    \array_unshift($filters, $filter);
                } else {
                    $filters[] = $filter;
                }
            } else {
                $index = \array_find_key(
                    $filters,
                    static fn($filterObj) => $filterObj->getId() === $filterData['target']
                );
                if ($index === null) {
                    throw new \RuntimeException("Cannot find the target '{$filterData['target']}' for filter '{$filter->getId()}'.");
                }

                if (!$filterData['insertBefore']) {
                    $index++;
                }

                \array_splice($filters, $index, 0, [$filter]);
            }
        }

        foreach ($filters as $filter) {
            $this->availableFilters[$filter->getId()] = $filter;
        }
    }

    /**
     * Validates the configuration of this grid view.
     */
    protected function validate(): void
    {
        $this->buildAvailableFilters();

        if ($this->isSortable()) {
            if ($this->getDefaultSortField() === '') {
                throw new \InvalidArgumentException("Undefined default sort field.");
            }
        } elseif ($this->getDefaultSortField() !== '') {
            if (\ENABLE_DEBUG_MODE !== 0) {
                throw new \InvalidArgumentException(
                    "A default sort field has been set, but the grid view with id '{$this->getID()}' has no sortable columns."
                );
            }

            $this->setDefaultSortField('');
        }

        if ($this->getSortField() !== '') {
            $sortableColumnIDs = \array_map(static fn($column) => $column->getID(), $this->getSortableColumns());
            if (!\in_array($this->getSortField(), $sortableColumnIDs, true)) {
                if (\ENABLE_DEBUG_MODE !== 0) {
                    throw new \InvalidArgumentException("Invalid value '{$this->getSortField()}' as sort field given.");
                } else {
                    $this->setSortField('');
                }
            }
        }

        $titleColumn = null;

        foreach ($this->getColumns() as $column) {
            if ($column->isTitleColumn()) {
                if ($titleColumn !== null) {
                    throw new \InvalidArgumentException("More than one title column defined in grid view with id '{$this->getID()}'.");
                }

                $titleColumn = $column;
            }
        }

        if ($titleColumn === null) {
            throw new \InvalidArgumentException("Missing title column in grid view with id '{$this->getID()}'.");
        }
    }

    /**
     * Returns the initialized event or null if there is no such event for this grid view.
     */
    protected function getInitializedEvent(): ?IPsr14Event
    {
        return null;
    }

    /**
     * Prepares the column renderers.
     */
    protected function prepareRenderers(): void
    {
        foreach ($this->getVisibleColumns() as $column) {
            foreach ($column->getRenderers() as $renderer) {
                foreach ($this->getRows() as $row) {
                    $renderer->prepare($this->getData($row, $column->getID()), $row);
                }
            }
        }
    }

    /**
     * Returns the rows for the active page.
     *
     * @return TDatabaseObject[]
     */
    public function getRows(): array
    {
        if (!isset($this->objects)) {
            $this->getObjectList()->readObjects();
            $this->objects = $this->getObjectList()->getObjects();
        }

        return $this->objects;
    }

    /**
     * Returns the total number of rows.
     */
    public function countRows(): int
    {
        // Initializing the object list already counts the rows if the page number must be validated.
        $objectList = $this->getObjectList();

        if (!isset($this->objectCount)) {
            $this->objectCount = $objectList->countObjects();
        }

        return $this->objectCount;
    }

    /**
     * Returns the database object list.
     *
     * @return TDatabaseObjectList
     */
    public function getObjectList(): DatabaseObjectList
    {
        $this->init();

        return $this->objectList;
    }

    /**
     * Returns true if the rows are currently sorted by the provided column.
     */
    public function isSortedBy(GridViewColumn $column): bool
    {
        return $this->getSortField() === $column->getID();
    }

    /**
     * Initializes the database object list.
     */
    protected function initObjectList(): void
    {
        $this->objectList = $this->createObjectList();
        $this->fireInitializedEvent();
        $this->validate();

        if ($this->getObjectIDFilter() !== null) {
            $this->objectList->getConditionBuilder()->add(
                $this->objectList->getDatabaseTableAlias() . '.' . $this->objectList->getDatabaseTableIndexName() . ' = ?',
                [$this->getObjectIDFilter()]
            );
        }

        $this->applyFilters();

        if ($this->getPageNo() > 1 && $this->getPageNo() > $this->countPages()) {
            $this->setPageNo($this->countPages() ?: 1);
        }

        $this->objectList->sqlLimit = $this->getRowsPerPage();
        $this->objectList->sqlOffset = ($this->getPageNo() - 1) * $this->getRowsPerPage();
        if ($this->getSortField() !== '') {
            $column = $this->getColumn($this->getSortField());
            if ($column !== null && $column->getSortByDatabaseColumn() !== '') {
                $this->objectList->sqlOrderBy = $column->getSortByDatabaseColumn() . ' ' . $this->getSortOrder();
            } else {
                $this->objectList->sqlOrderBy = $this->objectList->getDatabaseTableAlias() .
                    '.' . $this->getSortField() . ' ' . $this->getSortOrder();
            }

            $this->objectList->sqlOrderBy .= ',' . $this->objectList->getDatabaseTableAlias() .
                '.' . $this->objectList->getDatabaseTableIndexName() . ' ' . $this->getSortOrder();
        } elseif ($this->objectList->sqlOrderBy === '') {
            // Grid views without sortable columns must still be read in a deterministic
            // order, otherwise the pagination can yield duplicated or missing rows.
            $this->objectList->sqlOrderBy = $this->objectList->getDatabaseTableAlias() .
                '.' . $this->objectList->getDatabaseTableIndexName() . ' ASC';
        }
    }

    /**
     * Applies the active filters.
     */
    protected function applyFilters(): void
    {
        $this->activeFilters = \array_filter($this->activeFilters, function ($value, $key) {
            if (!isset($this->availableFilters[$key])) {
                if (\ENABLE_DEBUG_MODE !== 0) {
                    throw new \LogicException("Filter applied for unknown column '{$key}'.");
                } else {
                    return false;
                }
            }

            try {
                $this->availableFilters[$key]->applyFilter($this->getObjectList(), $value);
            } catch (InvalidFilterValue $e) {
                if (\ENABLE_DEBUG_MODE !== 0) {
                    throw $e;
                } else {
                    return false;
                }
            }

            return true;
        }, \ARRAY_FILTER_USE_BOTH);
    }

    public function addAvailableFilter(IViewFilter $filter): void
    {
        $this->extraFilters[$filter->getId()] = [
            'filter' => $filter,
            'target' => null,
            'insertBefore' => false,
        ];
    }

    public function addAvailableFilterBefore(IViewFilter $filter, ?string $targetFilterID = null): void
    {
        $this->extraFilters[$filter->getId()] = [
            'filter' => $filter,
            'target' => $targetFilterID,
            'insertBefore' => true,
        ];
    }

    public function addAvailableFilterAfter(IViewFilter $filter, ?string $targetFilterID = null): void
    {
        $this->extraFilters[$filter->getId()] = [
            'filter' => $filter,
            'target' => $targetFilterID,
            'insertBefore' => false,
        ];
    }

    /**
     * @param IViewFilter[] $filters
     */
    public function addAvailableFilters(array $filters): void
    {
        foreach ($filters as $filter) {
            $this->addAvailableFilter($filter);
        }
    }

    /**
     * @return array<string, IViewFilter>
     */
    public function getAvailableFilters(): array
    {
        $this->init();

        return $this->availableFilters;
    }

    /**
     * Adds the given filters as a group that is displayed as a separate section with the given label
     * in the filter dialog.
     *
     * @param IViewFilter[] $filters
     * @since 6.3
     */
    public function addAvailableFilterGroup(string $id, HtmlString|string $label, array $filters): void
    {
        if (isset($this->filterGroups[$id])) {
            throw new \InvalidArgumentException("A filter group with the id '{$id}' already exists.");
        }

        $this->filterGroups[$id] = [
            'id' => $id,
            'label' => $label,
            'filterIDs' => [],
        ];

        foreach ($filters as $filter) {
            $this->addAvailableFilter($filter);
            $this->filterGroups[$id]['filterIDs'][] = $filter->getId();
        }
    }

    /**
     * Returns the available filters grouped by their filter group. Filters that do not belong to a group
     * are returned first as a group without a label, followed by the groups in the order they were added.
     * Groups without any available filters are omitted.
     *
     * @return list<ViewFilterGroup>
     * @since 6.3
     */
    public function getAvailableFilterGroups(): array
    {
        $groupIDs = [];
        foreach ($this->filterGroups as $group) {
            foreach ($group['filterIDs'] as $filterID) {
                $groupIDs[$filterID] = $group['id'];
            }
        }

        $ungroupedFilters = [];
        $groupedFilters = [];
        foreach ($this->getAvailableFilters() as $filterID => $filter) {
            if (isset($groupIDs[$filterID])) {
                $groupedFilters[$groupIDs[$filterID]][] = $filter;
            } else {
                $ungroupedFilters[] = $filter;
            }
        }

        $groups = [];
        if ($ungroupedFilters !== []) {
            $groups[] = new ViewFilterGroup('', null, $ungroupedFilters);
        }

        foreach ($this->filterGroups as $group) {
            if (!isset($groupedFilters[$group['id']])) {
                continue;
            }

            $groups[] = new ViewFilterGroup($group['id'], $group['label'], $groupedFilters[$group['id']]);
        }

        return $groups;
    }

    /**
     * @since 6.3
     */
    public function setMarkAsReadEndpoint(string $endpoint): void
    {
        $this->markAsReadEndpoint = $endpoint;
    }

    /**
     * @since 6.3
     */
    public function renderMarkAsReadButton(DatabaseObject $object): string
    {
        if ($this->markAsReadEndpoint === '') {
            throw new \BadMethodCallException("No mark as read endpoint has been specified.");
        }

        $endpoint = StringUtil::encodeHTML(
            LinkHandler::getInstance()->getControllerLink(ApiAction::class, ['id' => 'rpc']) .
                \sprintf($this->markAsReadEndpoint, $object->getObjectID())
        );
        $title = WCF::getLanguage()->get('wcf.global.button.markAsRead');

        return <<<HTML
            <button
                type="button"
                class="gridView__row__markAsRead jsTooltip"
                title="{$title}"
                data-endpoint="{$endpoint}"
            >
                <span class="gridView__row__unread__indicator" aria-hidden="true"></span>
            </button>
            HTML;
    }

    /**
     * @since 6.3
     */
    public function rowIsNew(DatabaseObject $row): bool
    {
        return false;
    }

    /**
     * @since 6.3
     */
    public function setPrimaryButton(ViewPrimaryButton $button): void
    {
        $this->primaryButton = $button;
    }

    /**
     * @since 6.3
     */
    public function getPrimaryButton(): ?ViewPrimaryButton
    {
        return $this->primaryButton;
    }

    private function init(): void
    {
        if (!isset($this->objectList)) {
            $this->initObjectList();
        }
    }

    /**
     * Creates the database object list of this grid view.
     *
     * @return TDatabaseObjectList
     */
    protected abstract function createObjectList(): DatabaseObjectList;
}
