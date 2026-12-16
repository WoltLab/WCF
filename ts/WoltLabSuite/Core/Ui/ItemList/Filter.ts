/**
 * Provides a filter input for checkbox lists.
 *
 * @author  Alexander Ebert
 * @copyright  2001-2019 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @woltlabExcludeBundle tiny
 */

import * as Core from "../../Core";
import DomUtil from "../../Dom/Util";
import { getPhrase } from "WoltLabSuite/Core/Language";
import * as StringUtil from "../../StringUtil";
import UiDropdownSimple from "../Dropdown/Simple";

interface ItemMetaData {
  item: HTMLLIElement;
  span: HTMLSpanElement;
  text: string;
}

interface FilterOptions {
  callbackPrepareItem: (listItem: HTMLLIElement) => ItemMetaData;
  enableVisibilityFilter: boolean;
  filterPosition: "bottom" | "top";
}

class UiItemListFilter {
  protected readonly _container: HTMLDivElement;
  protected _dropdownId = "";
  protected _dropdown?: HTMLUListElement = undefined;
  protected readonly _element: HTMLElement;
  protected _fragment?: DocumentFragment = undefined;
  protected readonly _input: HTMLInputElement;
  protected readonly _items = new Set<ItemMetaData>();
  protected readonly _options: FilterOptions;
  protected _value = "";
  protected _clearButton: HTMLAnchorElement;

  /**
   * Creates a new filter input.
   *
   * @param       {string}        elementId       list element id
   * @param       {Object=}       options         options
   */
  constructor(elementId: string, options: Partial<FilterOptions>) {
    this._options = Core.extend(
      {
        callbackPrepareItem: undefined,
        enableVisibilityFilter: true,
        filterPosition: "top",
      },
      options,
    ) as FilterOptions;

    if (this._options.filterPosition !== "top") {
      this._options.filterPosition = "bottom";
    }

    const element = document.getElementById(elementId);
    if (element === null) {
      throw new Error("Expected a valid element id, '" + elementId + "' does not match anything.");
    } else if (
      !element.classList.contains("scrollableCheckboxList") &&
      typeof this._options.callbackPrepareItem !== "function"
    ) {
      throw new Error("Filter only works with elements with the CSS class 'scrollableCheckboxList'.");
    }

    if (typeof this._options.callbackPrepareItem !== "function") {
      this._options.callbackPrepareItem = (item) => this._prepareItem(item);
    }

    element.dataset.filter = "showAll";

    const container = document.createElement("div");
    container.className = "itemListFilter";

    element.insertAdjacentElement("beforebegin", container);
    container.appendChild(element);

    const inputAddon = document.createElement("div");
    inputAddon.className = "inputAddon";

    const input = document.createElement("input");
    input.className = "long";
    input.type = "text";
    input.placeholder = getPhrase("wcf.global.filter.placeholder");
    input.addEventListener("keydown", (event) => {
      if (event.key === "Enter") {
        event.preventDefault();
      }
    });
    input.addEventListener("keyup", () => this._keyup());

    this._clearButton = document.createElement("a");
    this._clearButton.href = "#";
    this._clearButton.className = "button inputSuffix disabled jsTooltip";
    this._clearButton.title = getPhrase("wcf.global.filter.button.clear");
    this._clearButton.innerHTML = '<fa-icon name="xmark" solid></fa-icon>';
    this._clearButton.addEventListener("click", (event) => {
      event.preventDefault();

      this.reset();
    });

    inputAddon.appendChild(input);
    inputAddon.appendChild(this._clearButton);

    if (this._options.enableVisibilityFilter) {
      const visibilityButton = document.createElement("a");
      visibilityButton.href = "#";
      visibilityButton.className = "button inputSuffix jsTooltip";
      visibilityButton.title = getPhrase("wcf.global.filter.button.visibility");
      visibilityButton.innerHTML = '<fa-icon name="eye"></fa-icon>';
      visibilityButton.addEventListener("click", (ev) => this._toggleVisibility(ev));
      inputAddon.appendChild(visibilityButton);
    }

    if (this._options.filterPosition === "bottom") {
      container.appendChild(inputAddon);
    } else {
      container.insertBefore(inputAddon, element);
    }

    this._container = container;
    this._element = element;
    this._input = input;

    // set fixed height to avoid layout jumps
    const fixedHeight = Math.max(this._element.offsetHeight, 200);
    this._element.style.setProperty("min-height", `${fixedHeight}px`, "");
  }

  /**
   * Resets the filter.
   */
  reset(): void {
    this._input.value = "";
    this._keyup();
  }

  /**
   * Builds the item list and rebuilds the items' DOM for easier manipulation.
   *
   * @protected
   */
  protected _buildItems(): void {
    this._items.clear();

    Array.from(this._element.children).forEach((item: HTMLLIElement) => {
      this._items.add(this._options.callbackPrepareItem(item));
    });
  }

  /**
   * Processes an item and returns the meta data.
   */
  protected _prepareItem(item: HTMLLIElement): ItemMetaData {
    const label = item.children[0] as HTMLElement;
    const text = label.textContent.trim();

    const checkbox = label.children[0];
    while (checkbox.nextSibling) {
      label.removeChild(checkbox.nextSibling);
    }

    label.appendChild(document.createTextNode(" "));

    const span = document.createElement("span");
    span.textContent = text;
    label.appendChild(span);

    return {
      item,
      span,
      text,
    };
  }

  /**
   * The container is as wide as its longest item, so hiding items while
   * filtering would shrink it with every keystroke.
   */
  protected _lockWidth(): void {
    if (this._container.style.width !== "") {
      return;
    }

    // `offsetWidth` rounds, which can wrap the longest label by a fraction of a pixel.
    const width = this._container.getBoundingClientRect().width;
    if (width > 0) {
      this._container.style.setProperty("width", `${Math.ceil(width)}px`, "");
    }
  }

  /**
   * Rebuilds the list on keyup, uses case-insensitive matching.
   */
  protected _keyup(): void {
    const value = this._input.value.trim();
    if (this._value === value) {
      return;
    }

    this._lockWidth();

    if (value) {
      this._clearButton.classList.remove("disabled");
    } else {
      this._clearButton.classList.add("disabled");
    }

    if (!this._fragment) {
      this._fragment = document.createDocumentFragment();
    }

    // move list into fragment before editing items, increases performance
    // by avoiding the browser to perform repaint/layout over and over again
    this._fragment.appendChild(this._element);

    if (!this._items.size) {
      this._buildItems();
    }

    const regexp = new RegExp("(" + StringUtil.escapeRegExp(value) + ")", "i");
    let hasVisibleItems = value === "";
    this._items.forEach((item) => {
      if (value === "") {
        item.span.textContent = item.text;

        DomUtil.show(item.item);
      } else {
        const match = regexp.exec(item.text);
        if (match !== null) {
          const highlight = document.createElement("u");
          highlight.textContent = match[0];

          item.span.replaceChildren(
            item.text.slice(0, match.index),
            highlight,
            item.text.slice(match.index + match[0].length),
          );

          DomUtil.show(item.item);
          hasVisibleItems = true;
        } else {
          DomUtil.hide(item.item);
        }
      }
    });

    if (this._options.filterPosition === "bottom") {
      this._container.insertAdjacentElement("afterbegin", this._element);
    } else {
      this._container.insertAdjacentElement("beforeend", this._element);
    }

    this._value = value;

    DomUtil.innerError(this._container, hasVisibleItems ? false : getPhrase("wcf.global.filter.error.noMatches"));

    this._element.dispatchEvent(new CustomEvent("itemListFilter:change"));
  }

  /**
   * Toggles the visibility mode for marked items.
   */
  protected _toggleVisibility(event: MouseEvent): void {
    event.preventDefault();
    event.stopPropagation();

    const button = event.currentTarget as HTMLElement;
    if (!this._dropdown) {
      const dropdown = document.createElement("ul");
      dropdown.className = "dropdownMenu";

      ["activeOnly", "highlightActive", "showAll"].forEach((type) => {
        const link = document.createElement("a");
        link.dataset.type = type;
        link.href = "#";
        link.textContent = getPhrase(`wcf.global.filter.visibility.${type}`);
        link.addEventListener("click", (ev) => this._setVisibility(ev));

        const li = document.createElement("li");
        li.appendChild(link);

        if (type === "showAll") {
          li.className = "active";

          const divider = document.createElement("li");
          divider.className = "dropdownDivider";
          dropdown.appendChild(divider);
        }

        dropdown.appendChild(li);
      });

      UiDropdownSimple.initFragment(button, dropdown);

      // add `active` classes required for the visibility filter
      this._setupVisibilityFilter();

      this._dropdown = dropdown;
      this._dropdownId = button.id;
    }

    UiDropdownSimple.toggleDropdown(button.id, button);
  }

  /**
   * Set-ups the visibility filter by assigning an active class to the
   * list items that hold the checkboxes and observing the checkboxes
   * for any changes.
   *
   * This process involves quite a few DOM changes and new event listeners,
   * therefore we'll delay this until the filter has been accessed for
   * the first time, because none of these changes matter before that.
   */
  protected _setupVisibilityFilter(): void {
    const nextSibling = this._element.nextSibling;
    const parent = this._element.parentElement!;
    const scrollTop = this._element.scrollTop;

    // mass-editing of DOM elements is slow while they're part of the document
    const fragment = document.createDocumentFragment();
    fragment.appendChild(this._element);

    this._element.querySelectorAll("li").forEach((li) => {
      const checkbox = li.querySelector('input[type="checkbox"]') as HTMLInputElement;
      if (checkbox) {
        if (checkbox.checked) {
          li.classList.add("active");
        }

        checkbox.addEventListener("change", () => {
          if (checkbox.checked) {
            li.classList.add("active");
          } else {
            li.classList.remove("active");
          }
        });
      } else {
        const radioButton = li.querySelector('input[type="radio"]') as HTMLInputElement;
        if (radioButton) {
          if (radioButton.checked) {
            li.classList.add("active");
          }

          radioButton.addEventListener("change", () => {
            this._element.querySelectorAll("li").forEach((el) => el.classList.remove("active"));

            if (radioButton.checked) {
              li.classList.add("active");
            } else {
              li.classList.remove("active");
            }
          });
        }
      }
    });

    // re-insert the modified DOM
    parent.insertBefore(this._element, nextSibling);
    this._element.scrollTop = scrollTop;
  }

  /**
   * Sets the visibility of marked items.
   */
  protected _setVisibility(event: MouseEvent): void {
    event.preventDefault();

    const link = event.currentTarget as HTMLElement;
    const type = link.dataset.type;

    UiDropdownSimple.close(this._dropdownId);

    if (this._element.dataset.filter === type) {
      // filter did not change
      return;
    }

    this._lockWidth();

    this._element.dataset.filter = type;

    const activeElement = this._dropdown!.querySelector(".active")!;
    activeElement.classList.remove("active");
    link.parentElement!.classList.add("active");

    const button = document.getElementById(this._dropdownId) as HTMLElement;
    if (type === "showAll") {
      button.classList.remove("active");
    } else {
      button.classList.add("active");
    }

    const icon = button.querySelector("fa-icon")!;
    if (type === "showAll") {
      icon.setIcon("eye");
    } else {
      icon.setIcon("eye-slash");
    }

    this._element.dispatchEvent(new CustomEvent("itemListFilter:change"));
  }
}

export = UiItemListFilter;
