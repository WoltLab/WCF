/**
 * Handles the selection of list view items.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { getStoragePrefix } from "WoltLabSuite/Core/Core";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import { getPhrase } from "WoltLabSuite/Core/Language";
import UiDropdownSimple, { getDropdownMenu, setAlignmentById } from "WoltLabSuite/Core/Ui/Dropdown/Simple";

// eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
export class Selection extends EventTarget {
  readonly #markAll: HTMLInputElement | null = null;
  readonly #viewElement: HTMLElement;
  readonly #selectionBar: HTMLElement | null = null;
  readonly #bulkInteractionButton: HTMLButtonElement | null = null;
  #bulkInteractionsPlaceholder: HTMLLIElement | null = null;
  #bulkInteractionsLoadingDelay: number | undefined = undefined;

  constructor(viewId: string, viewElement: HTMLElement) {
    super();

    this.#viewElement = viewElement;

    this.#markAll = document.getElementById(`${viewId}_selectAllItems`) as HTMLInputElement;
    this.#markAll?.addEventListener("change", () => {
      this.#change(this.#markAll!.checked);
    });

    this.#selectionBar = document.getElementById(`${viewId}_selectionBar`);
    this.#bulkInteractionButton = document.getElementById(`${viewId}_bulkInteractionButton`) as HTMLButtonElement;
    this.#bulkInteractionButton?.addEventListener("click", () => {
      this.#showBulkInteractionMenu();
    });

    document.getElementById(`${viewId}_resetSelectionButton`)?.addEventListener("click", () => {
      this.resetSelection();
    });

    wheneverFirstSeen(`#${this.#viewElement.id} .listView__selectItem`, (checkbox: HTMLInputElement) => {
      checkbox.addEventListener("change", () => {
        this.#change();
      });
    });

    this.#restoreSelection();
  }

  selectionBarVisible(): boolean {
    return this.#selectionBar !== null && this.getSelectedIds().length > 0;
  }

  refresh(): void {
    this.#restoreSelection();
  }

  getSelectedIds(): number[] {
    const json = window.localStorage.getItem(this.#getStorageKey());
    if (typeof json !== "string") {
      return [];
    }

    let selectedIds: number[] = [];
    try {
      const value = JSON.parse(json);
      if (Array.isArray(value)) {
        selectedIds = value;
      }
    } catch {
      if (window.ENABLE_DEBUG_MODE) {
        console.error("Failed to deserialize the selection.", json);
      }

      return [];
    }

    return selectedIds;
  }

  #change(forceValue?: boolean, skipStorage = false): void {
    const checkboxes = Array.from(this.#viewElement.querySelectorAll<HTMLInputElement>(".listView__selectItem"));
    if (forceValue === undefined) {
      if (this.#markAll !== null) {
        const markedCheckboxes = checkboxes.filter((checkbox) => checkbox.checked).length;
        if (markedCheckboxes === 0) {
          this.#markAll.checked = false;
          this.#markAll.indeterminate = false;
        } else if (markedCheckboxes === checkboxes.length) {
          this.#markAll.checked = true;
          this.#markAll.indeterminate = false;
        } else {
          this.#markAll.checked = false;
          this.#markAll.indeterminate = markedCheckboxes > 0 && markedCheckboxes !== checkboxes.length;
        }
      }
    } else {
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

  #saveSelection(checkboxes: HTMLInputElement[]): void {
    const selection = new Map<number, boolean>();
    checkboxes.forEach((checkbox) => {
      const item = checkbox.closest(".listView__item") as HTMLElement;
      const id = parseInt(item.dataset.objectId!);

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

  #restoreSelection(): void {
    const selectedIds = this.getSelectedIds();

    this.#viewElement.querySelectorAll(".listView__item").forEach((item: HTMLElement) => {
      const id = parseInt(item.dataset.objectId!);
      const checkbox = item.querySelector<HTMLInputElement>(".listView__selectItem");
      if (checkbox) {
        // Browsers may restore the state of checkboxes when navigating back,
        // the stored selection takes precedence.
        checkbox.checked = selectedIds.includes(id);
      }
    });

    this.#change(undefined, true);
  }

  #getStorageKey(): string {
    // The id is different for each request, it is only used as a fallback for
    // customized templates that do not provide the selection key.
    const key = this.#viewElement.dataset.selectionKey ?? this.#viewElement.id;

    return getStoragePrefix() + `listView-${key}-selection`;
  }

  #updateSelectionBar(): void {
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

    this.#bulkInteractionButton!.textContent = getPhrase("wcf.clipboard.button.numberOfSelectedItems", {
      numberOfSelectedItems: selectedIds.length,
    });
  }

  #showBulkInteractionMenu(): void {
    if (this.#bulkInteractionsPlaceholder !== null) {
      return;
    }

    this.dispatchEvent(
      new CustomEvent("list-view:get-bulk-interactions", { detail: { objectIds: this.getSelectedIds() } }),
    );

    if (this.#bulkInteractionsLoadingDelay !== undefined) {
      window.clearTimeout(this.#bulkInteractionsLoadingDelay);
    }

    // Delays the display of the available actions to prevent flicker and to
    // smooth out the UX.
    this.#bulkInteractionsLoadingDelay = window.setTimeout(() => {
      this.#bulkInteractionsLoadingDelay = undefined;
    }, 200);
  }

  setBulkInteractionContextMenuOptions(options: string): void {
    const fragment = DomUtil.createFragmentFromHtml(options);
    this.#rebuildBulkInteractions(fragment);
  }

  #rebuildBulkInteractions(fragment?: DocumentFragment): void {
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

    const menuId = this.#bulkInteractionButton!.parentElement!.id;
    const menu = getDropdownMenu(menuId);
    if (menu === undefined) {
      throw new Error("Could not find the dropdown menu for " + this.#bulkInteractionButton!.id);
    }

    const dividers = Array.from(menu.querySelectorAll<HTMLElement>(".dropdownDivider"));
    const lastDivider = dividers[dividers.length - 1];

    if (fragment === undefined) {
      while (lastDivider.previousElementSibling !== null) {
        lastDivider.previousElementSibling.remove();
      }

      menu.prepend(this.#bulkInteractionsPlaceholder!);
      this.#bulkInteractionsPlaceholder = null;
    } else {
      if (this.#bulkInteractionsPlaceholder === null) {
        this.#bulkInteractionsPlaceholder = lastDivider.previousElementSibling as HTMLLIElement;
        this.#bulkInteractionsPlaceholder.remove();
      }

      while (lastDivider.previousElementSibling !== null) {
        lastDivider.previousElementSibling.remove();
      }

      menu.prepend(fragment);

      this.#initBulkInteractions();
    }

    setAlignmentById(menuId);
  }

  resetSelection(): void {
    if (this.#markAll !== null) {
      this.#markAll.checked = false;
      this.#markAll.indeterminate = false;
    }

    this.#viewElement
      .querySelectorAll<HTMLInputElement>(".listView__selectItem")
      .forEach((checkbox) => (checkbox.checked = false));

    window.localStorage.removeItem(this.#getStorageKey());

    this.#updateSelectionBar();
  }

  selectAll(): void {
    if (this.#markAll !== null) {
      this.#markAll.checked = true;
      this.#markAll.indeterminate = false;
    }

    this.#change(true);
  }

  removeSelection(objectId: number): void {
    const selectedIds = this.getSelectedIds();
    if (selectedIds.indexOf(objectId) !== -1) {
      selectedIds.splice(selectedIds.indexOf(objectId), 1);
      window.localStorage.setItem(this.#getStorageKey(), JSON.stringify(selectedIds));
    }

    this.#change();
  }

  #initBulkInteractions(): void {
    if (!this.#bulkInteractionButton) {
      return;
    }

    const dropdown = UiDropdownSimple.getDropdownMenu(this.#bulkInteractionButton.dataset.target!);
    dropdown?.querySelectorAll<HTMLButtonElement>("[data-bulk-interaction]").forEach((element) => {
      element.addEventListener("click", () => {
        this.#viewElement.dispatchEvent(
          new CustomEvent("bulk-interaction", {
            detail: element.dataset,
          }),
        );
      });
    });
  }
}

interface SelectionEventMap {
  "list-view:get-bulk-interactions": CustomEvent<{ objectIds: number[] }>;
  "list-view:update-selection": CustomEvent<void>;
}

// eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
export interface Selection extends EventTarget {
  addEventListener: {
    <T extends keyof SelectionEventMap>(
      type: T,
      listener: (this: Selection, ev: SelectionEventMap[T]) => any,
      options?: boolean | AddEventListenerOptions,
    ): void;
  } & HTMLElement["addEventListener"];
}

export default Selection;
