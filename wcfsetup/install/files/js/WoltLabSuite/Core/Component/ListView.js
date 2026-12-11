/**
 * Provides the program logic for list views.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "tslib", "./ListView/State", "../Dom/Change/Listener", "../Dom/Util", "../Api/ListViews/GetItems", "WoltLabSuite/Core/Ui/Scroll", "../Helper/Selector", "../Ui/Dropdown/Simple", "../Api/ListViews/GetItem", "../Api/Interactions/GetBulkContextMenuOptions", "../Helper/PromiseMutex", "./Interaction/Container"], function (require, exports, tslib_1, State_1, Listener_1, Util_1, GetItems_1, Scroll_1, Selector_1, Simple_1, GetItem_1, GetBulkContextMenuOptions_1, PromiseMutex_1, Container_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.ListView = void 0;
    State_1 = tslib_1.__importDefault(State_1);
    Simple_1 = tslib_1.__importDefault(Simple_1);
    class ListView {
        #viewClassName;
        #viewElement;
        #state;
        #noItemsNotice;
        #bulkInteractionProviderClassName;
        #allowFiltering;
        #allowSorting;
        #allowInteractions;
        #allowBulkInteractions;
        #listViewParameters;
        #reloadEmptyList = (0, PromiseMutex_1.promiseMutex)(() => this.#loadItems(0 /* StateChangeCause.Change */));
        constructor(viewId, viewClassName, pageNo, baseUrl = "", sortField = "", sortOrder = "ASC", defaultSortField = "", defaultSortOrder = "ASC", bulkInteractionProviderClassName, allowFiltering = true, allowSorting = true, allowInteractions = true, allowBulkInteractions = true, listViewParameters) {
            this.#viewClassName = viewClassName;
            this.#viewElement = document.getElementById(`${viewId}_items`);
            this.#noItemsNotice = document.getElementById(`${viewId}_noItemsNotice`);
            this.#bulkInteractionProviderClassName = bulkInteractionProviderClassName;
            this.#allowFiltering = allowFiltering;
            this.#allowSorting = allowSorting;
            this.#allowInteractions = allowInteractions;
            this.#allowBulkInteractions = allowBulkInteractions;
            this.#listViewParameters = listViewParameters;
            this.#initInteractions();
            this.#state = this.#setupState(viewId, pageNo, baseUrl, sortField, sortOrder, defaultSortField, defaultSortOrder);
            this.#initEventListeners();
        }
        async #loadItems(cause) {
            const response = await (0, GetItems_1.getItems)(this.#viewClassName, this.#state.getPageNo(), this.#state.getSortField(), this.#state.getSortOrder(), this.#state.getActiveFilters(), this.#listViewParameters, this.#allowFiltering, this.#allowSorting, this.#allowInteractions, this.#allowBulkInteractions);
            (0, Util_1.setInnerHtml)(this.#viewElement, response.template);
            this.#viewElement.hidden = response.totalItems === 0;
            this.#noItemsNotice.hidden = response.totalItems !== 0;
            this.#state.updateFromResponse(cause, response.pages, response.filterLabels);
            if (cause === 2 /* StateChangeCause.Pagination */) {
                (0, Scroll_1.element)(this.#viewElement.closest(".listView"));
            }
            (0, Listener_1.trigger)();
            this.#viewElement.dispatchEvent(new CustomEvent("list-view:items-loaded"));
        }
        async #refreshItem(item) {
            const { template } = await (0, GetItem_1.getItem)(this.#viewClassName, item.dataset.objectId, this.#state.getActiveFilters(), this.#listViewParameters, this.#allowInteractions, this.#allowBulkInteractions);
            item.replaceWith((0, Util_1.createFragmentFromHtml)(template));
            this.#state.refreshSelection();
            (0, Listener_1.trigger)();
            this.#checkEmptyList();
        }
        #initInteractions() {
            (0, Selector_1.wheneverFirstSeen)(`#${this.#viewElement.id} .listView__item`, (item) => {
                item.querySelectorAll(".dropdownToggle").forEach((element) => {
                    if (!(0, Container_1.isOwnInteraction)(item, element)) {
                        return;
                    }
                    let dropdown = Simple_1.default.getDropdownMenu(element.dataset.target);
                    if (!dropdown) {
                        dropdown = element.closest(".dropdown").querySelector(".dropdownMenu");
                    }
                    dropdown?.querySelectorAll("[data-interaction]").forEach((element) => {
                        element.addEventListener("click", () => {
                            item.dispatchEvent(new CustomEvent("interaction:execute", {
                                detail: element.dataset,
                                bubbles: true,
                            }));
                        });
                    });
                });
            });
            const listView = this.#viewElement.closest(".listView");
            listView.querySelector(".listView__editMode__toggle")?.addEventListener("click", () => {
                listView.classList.add("listView--editMode");
            });
        }
        #initEventListeners() {
            this.#viewElement.addEventListener("interaction:invalidate-all", () => {
                void this.#loadItems(0 /* StateChangeCause.Change */);
            });
            this.#viewElement.addEventListener("interaction:invalidate", (event) => {
                void this.#refreshItem(event.target);
            });
            this.#viewElement.addEventListener("interaction:remove", (event) => {
                event.target.remove();
                this.#state.removeSelection(parseInt(event.target.dataset.objectId));
                this.#checkEmptyList();
            });
            this.#viewElement.addEventListener("interaction:reset-selection", () => {
                this.#state.resetSelection();
            });
            this.#viewElement.addEventListener("interaction:refresh-selection", () => {
                this.#state.refreshSelection();
            });
            this.#viewElement.addEventListener("interaction:select-all", () => {
                // The checkboxes are only visible in the edit mode on small screens.
                this.#viewElement.closest(".listView").classList.add("listView--editMode");
                this.#state.selectAll();
            });
            this.#viewElement.addEventListener("interaction:bulk-completed", () => {
                this.#checkEmptyList();
            });
            this.#viewElement.addEventListener("interaction:set-parameters", (event) => {
                for (const key of Object.keys(event.detail)) {
                    if (this.#listViewParameters === undefined) {
                        this.#listViewParameters = new Map();
                    }
                    if (event.detail[key] === undefined) {
                        this.#listViewParameters.delete(key);
                    }
                    else {
                        this.#listViewParameters.set(key, event.detail[key]);
                    }
                }
                this.#state.resetPageNo();
            });
            this.#viewElement.addEventListener("interaction:switch-page", (event) => {
                this.#state.switchPage(event.detail.pageNo);
            });
            this.#viewElement.addEventListener("interaction:update-page-count", (event) => {
                this.#state.updatePageCount(event.detail.count);
            });
        }
        #setupState(viewId, pageNo, baseUrl, sortField, sortOrder, defaultSortField, defaultSortOrder) {
            const state = new State_1.default(viewId, this.#viewElement, pageNo, baseUrl, sortField, sortOrder, defaultSortField, defaultSortOrder);
            state.addEventListener("list-view:change", (event) => {
                void this.#loadItems(event.detail.source);
            });
            state.addEventListener("list-view:get-bulk-interactions", (0, PromiseMutex_1.promiseMutex)((event) => this.#loadBulkInteractions(event.detail.objectIds)));
            return state;
        }
        async #loadBulkInteractions(objectIds) {
            const { template } = await (0, GetBulkContextMenuOptions_1.getBulkContextMenuOptions)(this.#bulkInteractionProviderClassName, objectIds);
            this.#state.setBulkInteractionContextMenuOptions(template);
        }
        #checkEmptyList() {
            if (this.#viewElement.querySelectorAll(".listView__item").length > 0) {
                return;
            }
            this.#reloadEmptyList();
        }
    }
    exports.ListView = ListView;
});
