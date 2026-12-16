/**
 * The web component `<woltlab-core-dialog-control>` adds
 * buttons to a dialog to allow for a consistent interaction
 * with dialogs in generals and dialogs containing forms in
 * particular. This is the low-level API, the controls are
 * automatically added through the `dialogFactory()`.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */
define(["require", "exports", "WoltLabSuite/Core/Language"], function (require, exports, Language_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.WoltlabCoreDialogControlElement = void 0;
    // eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
    class WoltlabCoreDialogControlElement extends HTMLElement {
        #cancelButton;
        #extraButton;
        #primaryButton;
        constructor() {
            super();
            const observer = new ResizeObserver(() => {
                this.#checkForButtonOverflow();
            });
            observer.observe(this);
        }
        set primary(primary) {
            this.setAttribute("primary", primary);
        }
        get primary() {
            let label = this.getAttribute("primary");
            if (!label) {
                label = (0, Language_1.getPhrase)("wcf.dialog.button.primary");
            }
            return label;
        }
        set cancel(cancel) {
            if (cancel === undefined) {
                this.removeAttribute("cancel");
            }
            else {
                this.setAttribute("cancel", cancel);
            }
        }
        get cancel() {
            let label = this.getAttribute("cancel");
            if (label === null) {
                return undefined;
            }
            if (label === "") {
                label = (0, Language_1.getPhrase)("wcf.global.confirmation.cancel");
            }
            return label;
        }
        set extra(extra) {
            if (extra === undefined) {
                this.removeAttribute("extra");
            }
            else {
                this.setAttribute("extra", extra);
            }
        }
        get extra() {
            const label = this.getAttribute("extra");
            if (label === null) {
                return undefined;
            }
            return label;
        }
        set danger(danger) {
            if (danger) {
                this.setAttribute("danger", "");
            }
            else {
                this.removeAttribute("danger");
            }
        }
        get danger() {
            return this.hasAttribute("danger");
        }
        connectedCallback() {
            const dialog = this.closest("woltlab-core-dialog");
            this.classList.add("dialog__control");
            if (!this.hasAttribute("primary")) {
                this.setAttribute("primary", "");
            }
            if (this.#primaryButton === undefined) {
                this.#primaryButton = document.createElement("button");
                this.#primaryButton.type = "submit";
                this.#primaryButton.value = "primary";
                this.#primaryButton.autofocus = true;
                this.#primaryButton.classList.add("button", this.danger ? "buttonDanger" : "buttonPrimary", "dialog__control__button", "dialog__control__button--primary");
                this.#primaryButton.textContent = this.primary;
                this.append(this.#primaryButton);
                const observer = new MutationObserver(() => {
                    this.#primaryButton.disabled = dialog.incomplete;
                });
                observer.observe(dialog, {
                    attributeFilter: ["incomplete"],
                });
                if (dialog.incomplete) {
                    this.#primaryButton.disabled = true;
                }
            }
            if (this.#cancelButton === undefined && this.cancel !== undefined) {
                this.#cancelButton = document.createElement("button");
                this.#cancelButton.type = "button";
                this.#cancelButton.value = "cancel";
                this.#cancelButton.classList.add("button", "buttonGhost", "dialog__control__button", "dialog__control__button--cancel");
                this.#cancelButton.textContent = this.cancel;
                this.#cancelButton.addEventListener("click", () => {
                    const event = new CustomEvent("cancel");
                    this.dispatchEvent(event);
                });
                this.append(this.#cancelButton);
                dialog.addEventListener("backdrop", (event) => {
                    if (event.defaultPrevented) {
                        return;
                    }
                    event.preventDefault();
                    this.#cancelButton.click();
                });
            }
            if (this.#extraButton === undefined && this.extra !== undefined) {
                this.#extraButton = document.createElement("button");
                this.#extraButton.type = "button";
                this.#extraButton.value = "extra";
                this.#extraButton.classList.add("button", "dialog__control__button", "dialog__control__button--extra");
                this.#extraButton.textContent = this.extra;
                this.#extraButton.addEventListener("click", () => {
                    const event = new CustomEvent("extra");
                    this.dispatchEvent(event);
                });
                this.append(this.#extraButton);
            }
            this.#checkForButtonOverflow();
        }
        #checkForButtonOverflow() {
            const hasCancelButton = this.#cancelButton !== undefined;
            const hasExtraButton = this.#extraButton !== undefined;
            if (!hasCancelButton) {
                return;
            }
            const gap = parseInt(window.getComputedStyle(this).columnGap.replace(/^px/, ""), 10);
            const primaryAndCancelWidth = this.#primaryButton.clientWidth + gap + this.#cancelButton.clientWidth;
            const extraWidth = hasExtraButton ? gap + this.#extraButton.clientWidth : 0;
            if (hasExtraButton) {
                if (primaryAndCancelWidth > this.clientWidth) {
                    this.classList.add("dialog__control--tripple-stacked");
                    this.classList.remove("dialog__control--extra-stacked");
                }
                else if (primaryAndCancelWidth + extraWidth > this.clientWidth) {
                    this.classList.add("dialog__control--extra-stacked");
                    this.classList.remove("dialog__control--tripple-stacked");
                }
                else {
                    this.classList.remove("dialog__control--tripple-stacked", "dialog__control--extra-stacked");
                }
            }
            else {
                if (primaryAndCancelWidth > this.clientWidth) {
                    this.classList.add("dialog__control--duo-stacked");
                }
                else {
                    this.classList.remove("dialog__control--duo-stacked");
                }
            }
        }
    }
    exports.WoltlabCoreDialogControlElement = WoltlabCoreDialogControlElement;
    window.customElements.define("woltlab-core-dialog-control", WoltlabCoreDialogControlElement);
    exports.default = WoltlabCoreDialogControlElement;
});
