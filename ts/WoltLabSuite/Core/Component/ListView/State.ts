/**
 * Handles the state of a list view.
 *
 * @author Marcel Werk
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import Filter from "./Filter";
import Selection from "./Selection";
import Sorting from "./Sorting";
import { postObject } from "WoltLabSuite/Core/Api/PostObject";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";

export const enum StateChangeCause {
  Change,
  History,
  Pagination,
}

// eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
export class State extends EventTarget {
  readonly #baseUrl: string;
  readonly #filter: Filter;
  readonly #pagination: WoltlabCorePaginationElement;
  readonly #selection: Selection;
  readonly #sorting: Sorting;
  readonly #listViewFooter: HTMLElement;
  #lastUrl: string;
  #pageNo: number;

  constructor(
    viewId: string,
    viewElement: HTMLElement,
    pageNo: number,
    baseUrl: string,
    sortField: string,
    sortOrder: string,
    defaultSortField: string,
    defaultSortOrder: string,
  ) {
    super();

    this.#baseUrl = baseUrl;
    this.#pageNo = pageNo;

    this.#listViewFooter = document.getElementById(`${viewId}_footer`) as HTMLElement;

    this.#pagination = document.getElementById(`${viewId}_pagination`) as WoltlabCorePaginationElement;
    this.#pagination.addEventListener("switchPage", (event: CustomEvent) => {
      void this.#switchPage(event.detail, StateChangeCause.Pagination);
    });

    this.#filter = new Filter(viewId);
    this.#filter.addEventListener("list-view:change", () => {
      this.#switchPage(1, StateChangeCause.Change);
    });

    this.#sorting = new Sorting(
      document.getElementById(`${viewId}_sorting`) ?? undefined,
      sortField,
      sortOrder,
      defaultSortField,
      defaultSortOrder,
    );
    this.#sorting.addEventListener("list-view:change", () => {
      this.#switchPage(1, StateChangeCause.Change);
    });

    this.#selection = new Selection(viewId, viewElement);
    this.#selection.addEventListener("list-view:get-bulk-interactions", (event) => {
      this.dispatchEvent(
        new CustomEvent("list-view:get-bulk-interactions", { detail: { objectIds: event.detail.objectIds } }),
      );
    });
    this.#selection.addEventListener("list-view:update-selection", () => {
      this.#updateListViewFooter();
    });

    if (this.#baseUrl) {
      window.addEventListener("popstate", () => {
        this.#handlePopState();
      });
    }

    wheneverFirstSeen(`#${viewId}_items .listView__item__markAsRead`, (button: HTMLButtonElement) => {
      button.addEventListener(
        "click",
        promiseMutex(async () => {
          await postObject(button.dataset.endpoint!);
          button
            .closest(".listView__item")
            ?.dispatchEvent(new CustomEvent("interaction:invalidate", { bubbles: true }));
        }),
      );
    });

    this.#updateLastUrl();
    this.#updatePaginationUrl();
    this.#updateListViewFooter();
  }

  getPageNo(): number {
    return this.#pageNo;
  }

  /**
   * Reloads the list starting from the first page, the previous page may
   * no longer exist after the parameters of the list view have changed.
   */
  resetPageNo(): void {
    this.#switchPage(1, StateChangeCause.Change);
  }

  /**
   * Switches to the given page and reloads the list.
   */
  switchPage(pageNo: number): void {
    this.#switchPage(pageNo, StateChangeCause.Change);
  }

  getSortField(): string {
    return this.#sorting.getSortField();
  }

  getSortOrder(): string {
    return this.#sorting.getSortOrder();
  }

  getActiveFilters(): Map<string, string> {
    return this.#filter.getActiveFilters();
  }

  getSelectedIds(): number[] {
    return this.#selection.getSelectedIds();
  }

  updateFromResponse(cause: StateChangeCause, count: number, filterLabels: ArrayLike<string>): void {
    this.#filter.setFilterLabels(filterLabels);
    this.#selection.refresh();
    this.updatePageCount(count);
    this.#updateLastUrl();

    if (cause === StateChangeCause.Change || cause === StateChangeCause.Pagination) {
      this.#updateQueryString();
    }
  }

  /**
   * Updates the number of pages without reloading the list, for example
   * after items have been appended to the active page.
   */
  updatePageCount(count: number): void {
    this.#pagination.count = count;
    this.#updatePaginationUrl();
    this.#updateListViewFooter();
  }

  #switchPage(pageNo: number, source: StateChangeCause): void {
    this.#pagination.page = pageNo;
    this.#pageNo = pageNo;

    this.dispatchEvent(new CustomEvent("list-view:change", { detail: { source } }));
  }

  #updateQueryString(): void {
    if (!this.#baseUrl) {
      return;
    }

    const url = this.#getUrl();
    window.history.pushState({}, document.title, url.toString());
  }

  #updatePaginationUrl(): void {
    if (!this.#baseUrl) {
      return;
    }

    const url = this.#getUrl(false);
    this.#pagination.url = url.toString();
  }

  #getUrl(withPageNo: boolean = true): URL {
    const url = new URL(this.#baseUrl);

    const parameters: [string, string][] = [];
    if (withPageNo && this.#pageNo > 1) {
      parameters.push(["pageNo", this.#pageNo.toString()]);
    }

    for (const parameter of this.#sorting.getQueryParameters()) {
      parameters.push(parameter);
    }

    for (const parameter of this.#filter.getQueryParameters()) {
      parameters.push(parameter);
    }

    if (parameters.length > 0) {
      url.search += url.search !== "" ? "&" : "?";
      url.search += new URLSearchParams(parameters).toString();
    }

    return url;
  }

  #handlePopState(): void {
    const url = new URL(window.location.href);

    if (this.#isOnlyHashChange(url)) {
      return;
    }

    let pageNo = 1;

    const value = url.searchParams.get("pageNo");
    if (value !== null) {
      pageNo = parseInt(value);
      if (Number.isNaN(pageNo) || pageNo < 1) {
        pageNo = 1;
      }
    }

    this.#filter.updateFromSearchParams(url.searchParams);
    this.#sorting.updateFromSearchParams(url.searchParams);

    this.#switchPage(pageNo, StateChangeCause.History);
  }

  #updateLastUrl(): void {
    if (!this.#baseUrl) {
      return;
    }

    const url = this.#getUrl();
    this.#lastUrl = url.pathname + url.search;
  }

  #isOnlyHashChange(url: URL): boolean {
    return url.pathname + url.search === this.#lastUrl;
  }

  #updateListViewFooter(): void {
    const hasPagination = this.#pagination.count > 1;
    this.#listViewFooter.hidden = !hasPagination && !this.#selection.selectionBarVisible();

    const paginationContainer = this.#pagination.closest<HTMLElement>(".listView__pagination");
    if (paginationContainer !== null) {
      paginationContainer.hidden = !hasPagination;
    }
  }

  setBulkInteractionContextMenuOptions(options: string): void {
    this.#selection.setBulkInteractionContextMenuOptions(options);
  }

  resetSelection(): void {
    this.#selection.resetSelection();
  }

  selectAll(): void {
    this.#selection.selectAll();
  }

  removeSelection(objectId: number): void {
    this.#selection.removeSelection(objectId);
  }

  refreshSelection(): void {
    this.#selection.refresh();
  }
}

interface StateEventMap {
  "list-view:change": CustomEvent<{ source: StateChangeCause }>;
  "list-view:get-bulk-interactions": CustomEvent<{ objectIds: number[] }>;
}

// eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
export interface State extends EventTarget {
  addEventListener: {
    <T extends keyof StateEventMap>(
      type: T,
      listener: (this: State, ev: StateEventMap[T]) => any,
      options?: boolean | AddEventListenerOptions,
    ): void;
  } & HTMLElement["addEventListener"];
}

export default State;
