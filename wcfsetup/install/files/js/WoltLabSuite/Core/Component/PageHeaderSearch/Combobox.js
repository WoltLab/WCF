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
define(["require", "exports", "tslib", "WoltLabSuite/Core/Dom/Util"], function (require, exports, tslib_1, Util_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.Combobox = void 0;
    Util_1 = tslib_1.__importDefault(Util_1);
    class Combobox {
        #input;
        #listbox;
        #callbacks;
        #options = [];
        #activeIndex = -1;
        constructor(input, listbox, callbacks) {
            this.#input = input;
            this.#listbox = listbox;
            this.#callbacks = callbacks;
            input.addEventListener("keydown", (event) => this.#keydown(event));
            listbox.addEventListener("click", (event) => {
                const option = event.target.closest('[role="option"]');
                if (option !== null && listbox.contains(option)) {
                    this.#callbacks.activate(option, event);
                }
            });
        }
        /**
         * Reads the options again after the listbox was rendered.
         */
        refresh() {
            this.#options = Array.from(this.#listbox.querySelectorAll('[role="option"]'));
            this.#options.forEach((option) => {
                Util_1.default.identify(option);
                option.setAttribute("aria-selected", "false");
            });
            this.#activeIndex = -1;
            this.#input.removeAttribute("aria-activedescendant");
            this.#input.setAttribute("aria-expanded", this.#options.length > 0 ? "true" : "false");
        }
        /**
         * Marks the list as collapsed while the panel is closed.
         */
        collapse() {
            this.#setActive(-1);
            this.#input.setAttribute("aria-expanded", "false");
        }
        #keydown(event) {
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
                    let index;
                    if (this.#activeIndex === -1) {
                        index = event.key === "ArrowDown" ? 0 : last;
                    }
                    else if (event.key === "ArrowDown") {
                        index = this.#activeIndex === last ? 0 : this.#activeIndex + 1;
                    }
                    else {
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
        #getActive() {
            return this.#activeIndex === -1 ? undefined : this.#options[this.#activeIndex];
        }
        #setActive(index) {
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
            }
            else {
                option.scrollIntoView({ block: "nearest" });
            }
        }
    }
    exports.Combobox = Combobox;
});
