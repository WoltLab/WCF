/**
 * Handles the selection of list view items.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Core", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Helper/Selector", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Ui/Dropdown/Simple"], function (require, exports, tslib_1, Core_1, Util_1, Selector_1, Language_1, Simple_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.Selection = void 0;
    Util_1 = tslib_1.__importDefault(Util_1);
    Simple_1 = tslib_1.__importStar(Simple_1);
    // eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
    class Selection extends EventTarget {
        #markAll = null;
        #viewElement;
        #selectionBar = null;
        #bulkInteractionButton = null;
        #bulkInteractionsPlaceholder = null;
        #bulkInteractionsLoadingDelay = undefined;
        constructor(viewId, viewElement) {
            super();
            this.#viewElement = viewElement;
            this.#markAll = document.getElementById(`${viewId}_selectAllItems`);
            this.#markAll?.addEventListener("change", () => {
                this.#change(this.#markAll.checked);
            });
            this.#selectionBar = document.getElementById(`${viewId}_selectionBar`);
            this.#bulkInteractionButton = document.getElementById(`${viewId}_bulkInteractionButton`);
            this.#bulkInteractionButton?.addEventListener("click", () => {
                this.#showBulkInteractionMenu();
            });
            document.getElementById(`${viewId}_resetSelectionButton`)?.addEventListener("click", () => {
                this.resetSelection();
            });
            (0, Selector_1.wheneverFirstSeen)(`#${this.#viewElement.id} .listView__selectItem`, (checkbox) => {
                checkbox.addEventListener("change", () => {
                    this.#change();
                });
            });
            this.#restoreSelection();
        }
        selectionBarVisible() {
            return this.#selectionBar !== null && this.getSelectedIds().length > 0;
        }
        refresh() {
            this.#restoreSelection();
        }
        getSelectedIds() {
            const json = window.localStorage.getItem(this.#getStorageKey());
            if (typeof json !== "string") {
                return [];
            }
            let selectedIds = [];
            try {
                const value = JSON.parse(json);
                if (Array.isArray(value)) {
                    selectedIds = value;
                }
            }
            catch {
                if (window.ENABLE_DEBUG_MODE) {
                    console.error("Failed to deserialize the selection.", json);
                }
                return [];
            }
            return selectedIds;
        }
        #change(forceValue, skipStorage = false) {
            const checkboxes = Array.from(this.#viewElement.querySelectorAll(".listView__selectItem"));
            if (forceValue === undefined) {
                if (this.#markAll !== null) {
                    const markedCheckboxes = checkboxes.filter((checkbox) => checkbox.checked).length;
                    if (markedCheckboxes === 0) {
                        this.#markAll.checked = false;
                        this.#markAll.indeterminate = false;
                    }
                    else if (markedCheckboxes === checkboxes.length) {
                        this.#markAll.checked = true;
                        this.#markAll.indeterminate = false;
                    }
                    else {
                        this.#markAll.checked = false;
                        this.#markAll.indeterminate = markedCheckboxes > 0 && markedCheckboxes !== checkboxes.length;
                    }
                }
            }
            else {
                for (const checkbox of checkboxes) {
                    checkbox.checked = forceValue;
                }
            }
            if (!skipStorage) {
                this.#saveSelection(checkboxes);
            }
            this.#rebuildBulkInteractions();
            this.#updateSelectionBar();
        }
        #saveSelection(checkboxes) {
            const selection = new Map();
            checkboxes.forEach((checkbox) => {
                const item = checkbox.closest(".listView__item");
                const id = parseInt(item.dataset.objectId);
                selection.set(id, checkbox.checked);
            });
            // We support selection across pages thus we need to preserve the selection
            // of objects that are not present on the current page.
            const selectedIds = this.getSelectedIds().filter((id) => {
                const checked = selection.get(id);
                if (checked === undefined) {
                    // Object does not appear on this page, preserve the id.
                    return true;
                }
                return checked;
            });
            // Add any id that was previously not part of the stored selection.
            selection.forEach((checked, id) => {
                if (checked && !selectedIds.includes(id)) {
                    selectedIds.push(id);
                }
            });
            window.localStorage.setItem(this.#getStorageKey(), JSON.stringify(selectedIds));
        }
        #restoreSelection() {
            const selectedIds = this.getSelectedIds();
            this.#viewElement.querySelectorAll(".listView__item").forEach((item) => {
                const id = parseInt(item.dataset.objectId);
                const checkbox = item.querySelector(".listView__selectItem");
                if (checkbox) {
                    // Browsers may restore the state of checkboxes when navigating back,
                    // the stored selection takes precedence.
                    checkbox.checked = selectedIds.includes(id);
                }
            });
            this.#change(undefined, true);
        }
        #getStorageKey() {
            // The id is different for each request, it is only used as a fallback for
            // customized templates that do not provide the selection key.
            const key = this.#viewElement.dataset.selectionKey ?? this.#viewElement.id;
            return (0, Core_1.getStoragePrefix)() + `listView-${key}-selection`;
        }
        #updateSelectionBar() {
            const selectedIds = this.getSelectedIds();
            if (!this.#selectionBar) {
                return;
            }
            this.dispatchEvent(new CustomEvent("list-view:update-selection"));
            if (selectedIds.length === 0) {
                this.#selectionBar.hidden = true;
                return;
            }
            this.#selectionBar.hidden = false;
            this.#bulkInteractionButton.textContent = (0, Language_1.getPhrase)("wcf.clipboard.button.numberOfSelectedItems", {
                numberOfSelectedItems: selectedIds.length,
            });
        }
        #showBulkInteractionMenu() {
            if (this.#bulkInteractionsPlaceholder !== null) {
                return;
            }
            this.dispatchEvent(new CustomEvent("list-view:get-bulk-interactions", { detail: { objectIds: this.getSelectedIds() } }));
            if (this.#bulkInteractionsLoadingDelay !== undefined) {
                window.clearTimeout(this.#bulkInteractionsLoadingDelay);
            }
            // Delays the display of the available actions to prevent flicker and to
            // smooth out the UX.
            this.#bulkInteractionsLoadingDelay = window.setTimeout(() => {
                this.#bulkInteractionsLoadingDelay = undefined;
            }, 200);
        }
        setBulkInteractionContextMenuOptions(options) {
            const fragment = Util_1.default.createFragmentFromHtml(options);
            this.#rebuildBulkInteractions(fragment);
        }
        #rebuildBulkInteractions(fragment) {
            if (fragment === undefined && this.#bulkInteractionsPlaceholder === null) {
                // The call was made before the menu was shown for the first time.
                return;
            }
            if (this.#bulkInteractionsLoadingDelay !== undefined && fragment !== undefined) {
                // The server has already replied but the delay isn't over yet.
                window.setTimeout(() => {
                    this.#rebuildBulkInteractions(fragment);
                }, 20);
                return;
            }
            const menuId = this.#bulkInteractionButton.parentElement.id;
            const menu = (0, Simple_1.getDropdownMenu)(menuId);
            if (menu === undefined) {
                throw new Error("Could not find the dropdown menu for " + this.#bulkInteractionButton.id);
            }
            const dividers = Array.from(menu.querySelectorAll(".dropdownDivider"));
            const lastDivider = dividers[dividers.length - 1];
            if (fragment === undefined) {
                while (lastDivider.previousElementSibling !== null) {
                    lastDivider.previousElementSibling.remove();
                }
                menu.prepend(this.#bulkInteractionsPlaceholder);
                this.#bulkInteractionsPlaceholder = null;
            }
            else {
                if (this.#bulkInteractionsPlaceholder === null) {
                    this.#bulkInteractionsPlaceholder = lastDivider.previousElementSibling;
                    this.#bulkInteractionsPlaceholder.remove();
                }
                while (lastDivider.previousElementSibling !== null) {
                    lastDivider.previousElementSibling.remove();
                }
                menu.prepend(fragment);
                this.#initBulkInteractions();
            }
            (0, Simple_1.setAlignmentById)(menuId);
        }
        resetSelection() {
            if (this.#markAll !== null) {
                this.#markAll.checked = false;
                this.#markAll.indeterminate = false;
            }
            this.#viewElement
                .querySelectorAll(".listView__selectItem")
                .forEach((checkbox) => (checkbox.checked = false));
            window.localStorage.removeItem(this.#getStorageKey());
            this.#updateSelectionBar();
        }
        selectAll() {
            if (this.#markAll !== null) {
                this.#markAll.checked = true;
                this.#markAll.indeterminate = false;
            }
            this.#change(true);
        }
        removeSelection(objectId) {
            const selectedIds = this.getSelectedIds();
            if (selectedIds.indexOf(objectId) !== -1) {
                selectedIds.splice(selectedIds.indexOf(objectId), 1);
                window.localStorage.setItem(this.#getStorageKey(), JSON.stringify(selectedIds));
            }
            this.#change();
        }
        #initBulkInteractions() {
            if (!this.#bulkInteractionButton) {
                return;
            }
            const dropdown = Simple_1.default.getDropdownMenu(this.#bulkInteractionButton.dataset.target);
            dropdown?.querySelectorAll("[data-bulk-interaction]").forEach((element) => {
                element.addEventListener("click", () => {
                    this.#viewElement.dispatchEvent(new CustomEvent("bulk-interaction", {
                        detail: element.dataset,
                    }));
                });
            });
        }
    }
    exports.Selection = Selection;
    exports.default = Selection;
});
