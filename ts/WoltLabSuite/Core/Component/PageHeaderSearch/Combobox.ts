/**
 * Keyboard navigation through the options of the search panel. The focus stays in the
 * search field, the active option is announced through `aria-activedescendant`.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import DomUtil from "WoltLabSuite/Core/Dom/Util";

export type ComboboxCallbacks = {
  /** Enter on the active option (`event` is undefined), or a click on an option. */
  activate(option: HTMLElement, event?: MouseEvent): void;
  /** ArrowRight at the end of the field on a suggestion. */
  fill(option: HTMLElement): void;
  /** Delete on a recent search. */
  remove(option: HTMLElement): void;
};

export class Combobox {
  readonly #input: HTMLInputElement;
  readonly #listbox: HTMLElement;
  readonly #callbacks: ComboboxCallbacks;
  #options: HTMLElement[] = [];
  #activeIndex = -1;

  constructor(input: HTMLInputElement, listbox: HTMLElement, callbacks: ComboboxCallbacks) {
    this.#input = input;
    this.#listbox = listbox;
    this.#callbacks = callbacks;

    input.addEventListener("keydown", (event) => this.#keydown(event));

    listbox.addEventListener("click", (event) => {
      const option = (event.target as HTMLElement).closest<HTMLElement>('[role="option"]');
      if (option !== null && listbox.contains(option)) {
        this.#callbacks.activate(option, event);
      }
    });
  }

  /**
   * Reads the options again after the listbox was rendered.
   */
  refresh(): void {
    this.#options = Array.from(this.#listbox.querySelectorAll<HTMLElement>('[role="option"]'));
    this.#options.forEach((option) => {
      DomUtil.identify(option);
      option.setAttribute("aria-selected", "false");
    });

    this.#activeIndex = -1;
    this.#input.removeAttribute("aria-activedescendant");
    this.#input.setAttribute("aria-expanded", this.#options.length > 0 ? "true" : "false");
  }

  /**
   * Marks the list as collapsed while the panel is closed.
   */
  collapse(): void {
    this.#setActive(-1);
    this.#input.setAttribute("aria-expanded", "false");
  }

  #keydown(event: KeyboardEvent): void {
    if (event.isComposing) {
      return;
    }

    switch (event.key) {
      case "ArrowDown":
      case "ArrowUp": {
        if (this.#options.length === 0) {
          return;
        }

        event.preventDefault();
        const last = this.#options.length - 1;
        let index: number;
        if (this.#activeIndex === -1) {
          index = event.key === "ArrowDown" ? 0 : last;
        } else if (event.key === "ArrowDown") {
          index = this.#activeIndex === last ? 0 : this.#activeIndex + 1;
        } else {
          index = this.#activeIndex === 0 ? last : this.#activeIndex - 1;
        }
        this.#setActive(index);
        break;
      }

      case "Enter": {
        const option = this.#getActive();
        if (option !== undefined) {
          event.preventDefault();
          this.#callbacks.activate(option);
        }
        break;
      }

      case "ArrowRight": {
        const option = this.#getActive();
        const atEnd = this.#input.selectionStart === this.#input.value.length;
        if (option !== undefined && atEnd && option.dataset.suggestion !== undefined) {
          event.preventDefault();
          this.#callbacks.fill(option);
        }
        break;
      }

      case "Delete": {
        const option = this.#getActive();
        if (option !== undefined && option.dataset.recent !== undefined) {
          event.preventDefault();
          this.#callbacks.remove(option);
        }
        break;
      }

      case "Escape": {
        // The first Escape leaves the list, the next one closes the search.
        if (this.#activeIndex !== -1) {
          event.preventDefault();
          this.#setActive(-1);
        }
        break;
      }
    }
  }

  #getActive(): HTMLElement | undefined {
    return this.#activeIndex === -1 ? undefined : this.#options[this.#activeIndex];
  }

  #setActive(index: number): void {
    this.#getActive()?.setAttribute("aria-selected", "false");

    this.#activeIndex = index;
    const option = this.#getActive();
    if (option === undefined) {
      this.#input.removeAttribute("aria-activedescendant");
      return;
    }

    option.setAttribute("aria-selected", "true");
    this.#input.setAttribute("aria-activedescendant", option.id);

    // Headings above the first option are outside of it.
    if (index === 0) {
      this.#listbox.closest(".pageHeaderSearchPanel__content")?.scrollTo({ top: 0 });
    } else {
      option.scrollIntoView({ block: "nearest" });
    }
  }
}
