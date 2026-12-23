<?php

namespace wcf\system\listView;

use wcf\action\ApiAction;
use wcf\action\ListViewFilterAction;
use wcf\data\DatabaseObject;
use wcf\data\DatabaseObjectDecorator;
use wcf\data\DatabaseObjectList;
use wcf\event\IPsr14Event;
use wcf\system\event\EventHandler;
use wcf\system\interaction\bulk\IBulkInteraction;
use wcf\system\interaction\bulk\IBulkInteractionProvider;
use wcf\system\interaction\Divider;
use wcf\system\interaction\IInteractionProvider;
use wcf\system\interaction\InteractionContextMenuComponent;
use wcf\system\interaction\InteractionContextMenuComponentConfiguration;
use wcf\system\view\filter\IViewFilter;
use wcf\system\view\filter\exception\InvalidFilterValue;
use wcf\system\request\LinkHandler;
use wcf\system\view\filter\ViewFilterGroup;
use wcf\system\view\ViewPrimaryButton;
use wcf\system\WCF;
use wcf\util\HtmlString;
use wcf\util\StringUtil;

/**
 * Abstract implementation of a list view.
 *
 * @author      Marcel Werk
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 *
 * @template TDatabaseObject of DatabaseObject|DatabaseObjectDecorator
 * @template TDatabaseObjectList of DatabaseObjectList
 */
abstract class AbstractListView
{
    protected int $objectCount;
    private int $itemsPerPage = 20;
    private string $baseUrl = '';
    private string $defaultSortField = '';
    private string $defaultSortOrder = 'ASC';
    private string $sortField = '';
    private string $sortOrder = 'ASC';
    private string $cssClassName = '';
    private string $containerCssClassName = '';
    private int $pageNo = 1;
    private string|int|null $objectIDFilter = null;
    private ?IInteractionProvider $interactionProvider = null;
    private ?IBulkInteractionProvider $bulkInteractionProvider = null;
    private InteractionContextMenuComponent $interactionContextMenuComponent;
    private ?InteractionContextMenuComponentConfiguration $interactionContextMenuComponentConfiguration = null;
    protected bool $allowFiltering = true;
    protected bool $allowSorting = true;
    protected bool $allowInteractions = true;
    protected bool $allowBulkInteractions = true;
    private bool $showHeader = true;
    private int $fixedNumberOfItems = 0;
    private string $markAsReadEndpoint = '';
    private ?ViewPrimaryButton $primaryButton = null;
    private string $additionalHeaderContent = '';

    /**
     * @var array<string, string>
     */
    private array $activeFilters = [];

    /**
     * @var array<string, ListViewSortField>
     */
    private array $availableSortFields = [];

    /**
     * @var array<string, IViewFilter>
     */
    private array $availableFilters = [];

    /**
     * @var array<string, array{id: string, label: HtmlString|string, filterIDs: list<string>}>
     */
    private array $filterGroups = [];

    /**
     * @var TDatabaseObject[]
     */
    protected array $objects;

    /**
     * @var TDatabaseObjectList
     */
    protected DatabaseObjectList $objectList;

    /**
     * unique identifier of this view to prevent collisions
     */
    private string $uniqueID;

    /**
     * Rendered interaction buttons by object id, `hasAvailableInteractions()`
     * requires them before the items are rendered.
     *
     * @var array<int|string, string>
     */
    private array $interactionContextMenuButtons = [];

    /**
     * Returns the number of items per page.
     */
    public function getItemsPerPage(): int
    {
        return $this->itemsPerPage;
    }

    /**
     * Sets the number of items per page.
     */
    public function setItemsPerPage(int $itemsPerPage): void
    {
        $this->itemsPerPage = $itemsPerPage;
    }

    /**
     * Gets the fixed number of items shown.
     */
    public function getFixedNumberOfItems(): int
    {
        return $this->fixedNumberOfItems;
    }

    /**
     * Sets the maximum number of items shown.
     */
    public function setFixedNumberOfItems(int $fixedNumberOfItems): void
    {
        $this->fixedNumberOfItems = $fixedNumberOfItems;
    }

    /**
     * Sets the default sort field of the list view.
     */
    public function setDefaultSortField(string $sortField): void
    {
        $this->defaultSortField = $sortField;
        $this->setSortField($sortField);
    }

    /**
     * Sets the default sort order of the list view.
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
     * Returns the default sort field of the list view.
     */
    public function getDefaultSortField(): string
    {
        return $this->defaultSortField;
    }

    /**
     * Returns the sort order of the list view.
     */
    public function getDefaultSortOrder(): string
    {
        return $this->defaultSortOrder;
    }

    /**
     * Sets the sort field of the list view.
     */
    public function setSortField(string $sortField): void
    {
        $this->sortField = $sortField;
    }

    /**
     * Sets the sort order of the list view.
     */
    public function setSortOrder(string $sortOrder): void
    {
        if ($sortOrder !== 'ASC' && $sortOrder !== 'DESC') {
            throw new \InvalidArgumentException("Invalid value '{$sortOrder}' as sort order given.");
        }

        $this->sortOrder = $sortOrder;
    }

    /**
     * Returns the sort field of the list view.
     */
    public function getSortField(): string
    {
        return $this->sortField;
    }

    /**
     * Returns the sort order of the list view.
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
     * Sets the active filter values.
     *
     * @param mixed[] $filters
     */
    public function setActiveFilters(array $filters): void
    {
        $this->activeFilters = $filters;
    }

    /**
     * Returns the active filter values.
     *
     * @return mixed[]
     */
    public function getActiveFilters(): array
    {
        return $this->activeFilters;
    }

    /**
     * Sets the base url of the list view.
     */
    public function setBaseUrl(string $url): void
    {
        $this->baseUrl = $url;
    }

    /**
     * Returns the base url of the list view.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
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

        $this->objectList->sqlLimit = $this->getFixedNumberOfItems() ?: $this->getItemsPerPage();
        if ($this->getFixedNumberOfItems() === 0) {
            $this->objectList->sqlOffset = ($this->getPageNo() - 1) * $this->getItemsPerPage();
        }
        $this->objectList->sqlOrderBy = $this->getSqlOrderBy();
    }

    protected function validate(): void
    {
        if ($this->getDefaultSortField() === '') {
            throw new \InvalidArgumentException("Undefined default sort field.");
        }

        if ($this->getSortField() !== '') {
            if (!isset($this->availableSortFields[$this->getSortField()])) {
                if (\ENABLE_DEBUG_MODE !== 0) {
                    throw new \LogicException("Invalid value '{$this->getSortField()}' as sort field given.");
                } else {
                    $this->setSortField('');
                }
            }
        }
    }

    protected function getSqlOrderBy(): string
    {
        $sqlOrderBy = '';

        if ($this->getSortField() !== '') {
            $sortFieldObject = $this->availableSortFields[$this->getSortField()];
            if ($sortFieldObject->sortByDatabaseColumn !== '') {
                $sqlOrderBy = $sortFieldObject->sortByDatabaseColumn . ' ' . $this->getSortOrder();
            } else {
                $sqlOrderBy = $this->objectList->getDatabaseTableAlias() .
                    '.' . $sortFieldObject->id . ' ' . $this->getSortOrder();
            }

            $sqlOrderBy .= ',';
        }

        $sqlOrderBy .= $this->objectList->getDatabaseTableAlias() .
            '.' . $this->objectList->getDatabaseTableIndexName() . ' ' . $this->getSortOrder();

        return $sqlOrderBy;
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

    /**
     * Returns the items for the active page.
     *
     * @return TDatabaseObject[]
     */
    public function getItems(): array
    {
        if (!isset($this->objects)) {
            $this->getObjectList()->readObjects();
            $this->objects = $this->getObjectList()->getObjects();
        }

        return $this->objects;
    }

    /**
     * Returns the total number of items.
     */
    public function countItems(): int
    {
        // Initializing the object list already counts the items if the page number must be validated.
        $objectList = $this->getObjectList();

        if (!isset($this->objectCount)) {
            if ($this->getFixedNumberOfItems() !== 0 && isset($this->objects)) {
                // A fixed number of items has no further pages, the loaded items are the total.
                $this->objectCount = \count($this->objects);
            } else {
                $this->objectCount = $objectList->countObjects();
                if ($this->getFixedNumberOfItems() !== 0 && $this->getFixedNumberOfItems() < $this->objectCount) {
                    $this->objectCount = $this->getFixedNumberOfItems();
                }
            }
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
     * Counts the pages of the list view.
     */
    public function countPages(): int
    {
        return (int)\ceil($this->countItems() / $this->getItemsPerPage());
    }

    /**
     * Returns the class name of this list view.
     */
    public function getClassName(): string
    {
        return \get_class($this);
    }

    /**
     * Returns true, if this list view is accessible for the active user.
     *
     * @deprecated 6.3 The default implementation exists for backwards compatibility only and will be
     *             removed with 6.4, this method becomes abstract. Implement it in your list view.
     */
    public function isAccessible(): bool
    {
        if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
            throw new \BadMethodCallException(
                \sprintf(
                    "'%s' does not implement 'isAccessible()' which grants everybody access to this list view. This method becomes abstract with version 6.4, please implement it and return whether the active user is allowed to see this list view.",
                    $this->getClassName(),
                )
            );
        }

        return true;
    }

    /**
     * Returns the id of this list view.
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
     * Returns true, if the list view is filterable.
     */
    public function isFilterable(): bool
    {
        return $this->getAvailableFilters() !== []
            && $this->allowFiltering;
    }

    /**
     * Returns the endpoint for the filter action.
     */
    public function getFilterActionEndpoint(): string
    {
        return LinkHandler::getInstance()->getControllerLink(
            ListViewFilterAction::class,
            ['listView' => \get_class($this), 'listViewParameters' => $this->getParameters()]
        );
    }

    /**
     * Returns true, if the list view is sortable.
     */
    public function isSortable(): bool
    {
        return $this->allowSorting
            && $this->availableSortFields !== [];
    }

    public function addAvailableSortField(ListViewSortField $sortField): void
    {
        $this->availableSortFields[$sortField->id] = $sortField;
    }

    /**
     * @param ListViewSortField[] $sortFields
     */
    public function addAvailableSortFields(array $sortFields): void
    {
        foreach ($sortFields as $sortField) {
            $this->addAvailableSortField($sortField);
        }
    }

    public function setAllowSorting(bool $allowSorting): void
    {
        $this->allowSorting = $allowSorting;
    }

    public function getAllowSorting(): bool
    {
        return $this->allowSorting;
    }

    /**
     * @return ListViewSortField[]
     */
    public function getAvailableSortFields(): array
    {
        return $this->availableSortFields;
    }

    public function addAvailableFilter(IViewFilter $filter): void
    {
        $this->availableFilters[$filter->getId()] = $filter;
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

    public function setAllowFiltering(bool $allowFiltering): void
    {
        $this->allowFiltering = $allowFiltering;
    }

    public function getAllowFiltering(): bool
    {
        return $this->allowFiltering;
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
     * Gets the additional parameters of the list view.
     *
     * @return mixed[]
     */
    public function getParameters(): array
    {
        return [];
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
     * Sets the interaction provider that is used to render the interaction context menu.
     */
    public function setInteractionProvider(IInteractionProvider $provider): void
    {
        $this->interactionProvider = $provider;
    }

    /**
     * Returns the interaction provider of the list view.
     */
    public function getInteractionProvider(): ?IInteractionProvider
    {
        return $this->interactionProvider;
    }

    /**
     * Sets the bulk interaction provider for this list view.
     */
    public function setBulkInteractionProvider(IBulkInteractionProvider $provider): void
    {
        $this->bulkInteractionProvider = $provider;
    }

    /**
     * Returns the bulk interaction provider of the list view.
     */
    public function getBulkInteractionProvider(): ?IBulkInteractionProvider
    {
        return $this->bulkInteractionProvider;
    }

    /**
     * Returns true if this list view has bulk interactions.
     */
    public function hasBulkInteractions(): bool
    {
        return $this->allowBulkInteractions
            && $this->getBulkInteractionProvider() !== null
            && $this->getBulkInteractionProvider()->getInteractions() !== [];
    }

    public function getBulkInteractionProviderClassName(): string
    {
        if (!$this->hasBulkInteractions()) {
            return '';
        }

        return \get_class($this->getBulkInteractionProvider());
    }

    public function setAllowInteractions(bool $allowInteractions): void
    {
        $this->allowInteractions = $allowInteractions;
    }

    public function getAllowInteractions(): bool
    {
        return $this->allowInteractions;
    }

    public function setAllowBulkInteractions(bool $allowBulkInteractions): void
    {
        $this->allowBulkInteractions = $allowBulkInteractions;
    }

    public function getAllowBulkInteractions(): bool
    {
        return $this->allowBulkInteractions;
    }

    /**
     * Sets whether the header of the list view is shown, which contains the
     * sorting, filters and the controls to select items.
     *
     * @since 6.3
     */
    public function setShowHeader(bool $showHeader): void
    {
        $this->showHeader = $showHeader;
    }

    /**
     * @since 6.3
     */
    public function getShowHeader(): bool
    {
        return $this->showHeader;
    }

    /**
     * Returns true, if this list view has interactions.
     */
    public function hasInteractions(): bool
    {
        return $this->allowInteractions
            && $this->interactionProvider !== null;
    }

    /**
     * Returns true if there is at least one kind of interaction available to
     * the current user.
     */
    public function hasAvailableInteractions(): bool
    {
        if ($this->hasBulkInteractions()) {
            return true;
        }

        if ($this->hasInteractions()) {
            foreach ($this->getItems() as $item) {
                if ($this->renderInteractionContextMenuButton($item) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Renders the initialization code for the interactions of the list view.
     */
    public function renderInteractionInitialization(): string
    {
        if ($this->interactionProvider === null) {
            return '';
        }

        return $this->getInteractionContextMenuComponent()->renderInitialization($this->getID() . '_items');
    }

    /**
     * Renders the initialization code for the bulk interactions of the list view.
     */
    public function renderBulkInteractionInitialization(): string
    {
        if (!$this->hasBulkInteractions()) {
            return '';
        }

        return \implode("\n", \array_map(
            fn(IBulkInteraction $interaction) => $interaction->renderInitialization($this->getID() . '_items'),
            \array_filter(
                $this->getBulkInteractionProvider()->getInteractions(),
                static fn(IBulkInteraction|Divider $interaction) => $interaction instanceof IBulkInteraction
            )
        ));
    }

    /**
     * Allows to define a custom configuration for the interaction context menu.
     * If no configuration is set, a small ghost button will be used.
     */
    public function setInteractionContextMenuComponentConfiguration(InteractionContextMenuComponentConfiguration $configuration): void
    {
        $this->interactionContextMenuComponentConfiguration = $configuration;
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
                $this->interactionContextMenuComponentConfiguration
                    ?? InteractionContextMenuComponentConfiguration::forGhost(),
            );
        }

        return $this->interactionContextMenuComponent;
    }

    /**
     * Renders the interactions for the given item.
     *
     * @param TDatabaseObject $item
     */
    public function renderInteractionContextMenuButton(DatabaseObject $item): string
    {
        if (!$this->hasInteractions()) {
            return '';
        }

        return $this->interactionContextMenuButtons[$item->getObjectID()]
            ??= $this->getInteractionContextMenuComponent()->renderButton($this->getInteractionObject($item));
    }

    /**
     * Returns the object that the interactions of the given item apply to.
     *
     * @param TDatabaseObject $item
     * @since 6.3
     */
    protected function getInteractionObject(DatabaseObject $item): DatabaseObject
    {
        return $item;
    }

    /**
     * Filters the list view by the given object id.
     */
    public function setObjectIDFilter(string|int|null $objectID): void
    {
        $this->objectIDFilter = $objectID;
    }

    /**
     * Returns the object id by which the list view is filtered.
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

    /**
     * Returns the initialized event or null if there is no such event for this list view.
     */
    protected function getInitializedEvent(): ?IPsr14Event
    {
        return null;
    }

    public function setCssClassName(string $cssClassName): void
    {
        $this->cssClassName = $cssClassName;
    }

    public function getCssClassName(): string
    {
        return $this->cssClassName;
    }

    public function render(): string
    {
        $this->init();

        return WCF::getTPL()->render('wcf', 'shared_listView', ['view' => $this]);
    }

    public function setContainerCssClassName(string $cssClassName): void
    {
        $this->containerCssClassName = $cssClassName;
    }

    public function getContainerCssClassName(): string
    {
        return $this->containerCssClassName;
    }

    /**
     * @deprecared 6.2 Use `setMarkAsReadEndpoint()` instead.
     */
    public function setMarkAsReadEndpoints(string $endpoint): void
    {
        $this->setMarkAsReadEndpoint($endpoint);
    }

    public function setMarkAsReadEndpoint(string $endpoint): void
    {
        $this->markAsReadEndpoint = $endpoint;
    }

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
                class="listView__item__markAsRead jsTooltip"
                title="{$title}"
                data-endpoint="{$endpoint}"
            >
                <span class="listView__item__unread__indicator" aria-hidden="true"></span>
            </button>
            HTML;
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
     * @since 6.3
     */
    public function setAdditionalHeaderContent(string $content): void
    {
        $this->additionalHeaderContent = $content;
    }

    /**
     * @since 6.3
     */
    public function getAdditionalHeaderContent(): string
    {
        return $this->additionalHeaderContent;
    }

    /**
     * @return TDatabaseObjectList
     */
    protected abstract function createObjectList(): DatabaseObjectList;

    public abstract function renderItems(): string;
}
