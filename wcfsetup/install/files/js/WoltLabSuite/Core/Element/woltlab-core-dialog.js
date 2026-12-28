/**
 * The web component `<woltlab-core-dialog>` represents a
 * modal dialog with a unified event access for consistent
 * interactions. This is the low-level API of dialogs, you
 * should use the `dialogFactory()` to create them.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */
define(["require", "exports", "tslib", "tabbable", "../Dom/Util", "../Helper/PageOverlay", "WoltLabSuite/Core/Language", "../Ui/Screen"], function (require, exports, tslib_1, tabbable_1, Util_1, PageOverlay_1, Language_1, Screen_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.WoltlabCoreDialogElement = void 0;
    Util_1 = tslib_1.__importDefault(Util_1);
    const dialogContainer = document.createElement("div");
    // eslint-disable-next-line @typescript-eslint/no-unsafe-declaration-merging
    class WoltlabCoreDialogElement extends HTMLElement {
        #content;
        #contentMutationObserver;
        #contentResizeObserver;
        #dialog;
        #form;
        #title;
        constructor() {
            super();
            this.#content = document.createElement("div");
            this.#dialog = document.createElement("dialog");
            this.#title = document.createElement("div");
            this.#contentResizeObserver = new ResizeObserver(() => {
                this.#updateContentFocusability();
            });
            this.#contentMutationObserver = new MutationObserver((records) => {
                if (records.some((record) => record.type === "childList" && record.target === this.#content)) {
                    this.#observeContentSize();
                }
                this.#updateContentFocusability();
            });
        }
        show(title) {
            if (title.trim().length === 0) {
                throw new Error("Cannot open the modal dialog without a title.");
            }
            this.#title.textContent = title;
            if (this.open) {
                return;
            }
            if (dialogContainer.parentElement === null) {
                document.getElementById("content").append(dialogContainer);
            }
            if (this.parentElement !== dialogContainer) {
                dialogContainer.append(this);
            }
            this.#dialog.showModal();
            (0, PageOverlay_1.adoptPageOverlayContainer)(this.#dialog);
            (0, Screen_1.scrollDisable)();
            // The primary button has `autofocus` too, but must not take precedence over
            // the first element.
            const focusCandidates = (0, tabbable_1.tabbable)(this.#dialog);
            const focusTarget = focusCandidates.find((element) => element.autofocus && this.#content.contains(element)) ?? focusCandidates[0];
            focusTarget?.focus();
            // Elements can become focusable without changing their size.
            this.#contentMutationObserver.observe(this.#content, {
                attributeFilter: ["contenteditable", "disabled", "href", "inert", "tabindex"],
                childList: true,
                subtree: true,
            });
            this.#observeContentSize();
            this.#updateContentFocusability();
        }
        /**
         * Watches the size of the content and of its children, which decides
         * whether the content scrolls.
         */
        #observeContentSize() {
            this.#contentResizeObserver.disconnect();
            this.#contentResizeObserver.observe(this.#content);
            for (const child of this.#content.children) {
                this.#contentResizeObserver.observe(child);
            }
        }
        /**
         * Makes scrolling content without focusable elements reachable with the
         * keyboard, so that it can be scrolled with the arrow keys. Chrome and
         * Firefox do this on their own, Safari does not (WebKit bug 277290).
         */
        #updateContentFocusability() {
            const isScrollable = this.#content.scrollHeight > this.#content.clientHeight;
            if (isScrollable && !this.#hasTabbableContent()) {
                // Writing an unchanged value would still notify the mutation observer.
                if (this.#content.getAttribute("tabindex") !== "0") {
                    this.#content.tabIndex = 0;
                }
            }
            else {
                this.#content.removeAttribute("tabindex");
            }
        }
        /**
         * Stops at the first match, because `tabbable()` evaluates the styles of all
         * candidates, which can block Safari for seconds if there are many of them.
         */
        #hasTabbableContent() {
            for (const element of this.#content.querySelectorAll("*")) {
                if ((0, tabbable_1.isTabbable)(element)) {
                    return true;
                }
            }
            return false;
        }
        close() {
            this.#dialog.close();
            this.#detachDialog();
        }
        #detachDialog() {
            if (this.parentNode === null) {
                return;
            }
            const event = new CustomEvent("afterClose");
            this.dispatchEvent(event);
            this.#contentMutationObserver.disconnect();
            this.#contentResizeObserver.disconnect();
            // `show()` picks the initial focus before it reevaluates the content.
            this.#content.removeAttribute("tabindex");
            (0, PageOverlay_1.releasePageOverlayContainer)(this.#dialog);
            (0, Screen_1.scrollEnable)();
            // Remove the dialog from the DOM, preventing it from
            // causing any collisions caused by elements with IDs
            // contained inside it. Will also cause the DOM element
            // to be garbage collected when there are no more
            // references to it.
            this.remove();
        }
        get dialog() {
            return this.#dialog;
        }
        get content() {
            return this.#content;
        }
        get open() {
            return this.#dialog.open;
        }
        get incomplete() {
            return this.hasAttribute("incomplete");
        }
        set incomplete(incomplete) {
            if (incomplete) {
                this.setAttribute("incomplete", "");
            }
            else {
                this.removeAttribute("incomplete");
            }
        }
        attachControls(options) {
            if (this.#form !== undefined) {
                throw new Error("There is already a form control attached to this dialog.");
            }
            if (options.extra !== undefined && options.cancel === undefined) {
                options.cancel = "";
            }
            const formControl = document.createElement("woltlab-core-dialog-control");
            formControl.primary = options.primary;
            formControl.danger = options.isDanger;
            if (options.cancel !== undefined) {
                formControl.cancel = options.cancel;
            }
            if (options.extra !== undefined) {
                formControl.extra = options.extra;
            }
            this.#form = document.createElement("form");
            this.#form.method = "dialog";
            this.#form.classList.add("dialog__form");
            this.#content.insertAdjacentElement("beforebegin", this.#form);
            this.#form.append(this.#content, formControl);
            if (options.isAlert) {
                if (options.cancel === undefined) {
                    this.#dialog.setAttribute("role", "alert");
                }
                else {
                    this.#dialog.setAttribute("role", "alertdialog");
                }
            }
            this.#form.addEventListener("submit", (event) => {
                if (this.incomplete) {
                    event.preventDefault();
                    return;
                }
                const callbacks = [];
                const evt = new CustomEvent("validate", {
                    cancelable: true,
                    detail: callbacks,
                });
                this.dispatchEvent(evt);
                // Canceling this event is interpreted as a form validation failure.
                if (evt.defaultPrevented) {
                    event.preventDefault();
                    return;
                }
                if (evt.detail.length > 0) {
                    // DOM events cannot wait for async functions. We must
                    // reject the event and then wait for the async
                    // callbacks to complete.
                    event.preventDefault();
                    // Blocking further attempts to submit the dialog
                    // while the validation is running.
                    this.incomplete = true;
                    void Promise.all(evt.detail).then((results) => {
                        this.incomplete = false;
                        const failedValidation = results.some((result) => result === false);
                        if (!failedValidation) {
                            // The `primary` event is triggered once the validation
                            // has completed. Triggering the submit again would cause
                            // `validate` to run again, causing an infinite loop.
                            this.#dispatchPrimaryEvent();
                            if (this.#shouldClose()) {
                                this.close();
                            }
                        }
                    });
                }
                // There were no validation handlers to process, so validation has passed.
                // By default the browser will close the dialog unless the submit event’s default action gets prevented.
                else if (!this.#shouldClose()) {
                    // Prevent the browser from closing the dialog
                    event.preventDefault();
                    // but dispatch the `primary` event
                    this.#dispatchPrimaryEvent();
                }
            });
            this.#dialog.addEventListener("close", () => {
                if (this.#dialog.returnValue === "") {
                    // Dialog was programmatically closed.
                }
                else {
                    this.#dispatchPrimaryEvent();
                }
                this.#detachDialog();
            });
            formControl.addEventListener("cancel", () => {
                const event = new CustomEvent("cancel", { cancelable: true });
                this.dispatchEvent(event);
                if (!event.defaultPrevented && this.#shouldClose()) {
                    this.close();
                }
            });
            if (options.extra !== undefined) {
                formControl.addEventListener("extra", () => {
                    const event = new CustomEvent("extra");
                    this.dispatchEvent(event);
                });
            }
        }
        #dispatchPrimaryEvent() {
            const evt = new CustomEvent("primary");
            this.dispatchEvent(evt);
        }
        connectedCallback() {
            if (this.#dialog.parentElement !== null) {
                return;
            }
            let closeButton;
            const dialogRole = this.#dialog.getAttribute("role");
            if (dialogRole !== "alert" && dialogRole !== "alertdialog") {
                closeButton = document.createElement("button");
                closeButton.type = "button";
                closeButton.innerHTML = '<fa-icon size="24" name="xmark"></fa-icon>';
                closeButton.classList.add("dialog__closeButton", "jsTooltip");
                closeButton.title = (0, Language_1.getPhrase)("wcf.dialog.button.close");
                closeButton.addEventListener("click", () => {
                    if (this.#shouldClose()) {
                        const evt = new CustomEvent("cancel", { cancelable: false });
                        this.dispatchEvent(evt);
                        this.close();
                    }
                });
            }
            const header = document.createElement("div");
            header.classList.add("dialog__header");
            this.#title.classList.add("dialog__title");
            header.append(this.#title);
            if (closeButton) {
                header.append(closeButton);
            }
            const doc = document.createElement("div");
            doc.classList.add("dialog__document");
            doc.setAttribute("role", "document");
            doc.append(header);
            this.#content.classList.add("dialog__content");
            if (this.#form) {
                doc.append(this.#form);
            }
            else {
                doc.append(this.#content);
            }
            this.#dialog.append(doc);
            this.#dialog.classList.add("dialog");
            this.#dialog.setAttribute("aria-labelledby", Util_1.default.identify(this.#title));
            this.#dialog.addEventListener("cancel", (event) => {
                const evt = new CustomEvent("cancel", { cancelable: true });
                this.dispatchEvent(evt);
                if (evt.defaultPrevented) {
                    event.preventDefault();
                    return;
                }
                if (this.#shouldClose()) {
                    this.close();
                }
                else {
                    // Prevent the browser from closing the dialog.
                    event.preventDefault();
                }
            });
            // Close the dialog by clicking on the backdrop.
            //
            // Using the `close` event is not an option because it will
            // also trigger when holding the mouse button inside the
            // dialog and then releasing it on the backdrop.
            this.#dialog.addEventListener("mousedown", (event) => {
                if (event.target === this.#dialog) {
                    const evt = new CustomEvent("backdrop", { cancelable: true });
                    this.dispatchEvent(evt);
                    if (evt.defaultPrevented) {
                        return;
                    }
                    if (this.#shouldClose()) {
                        this.close();
                    }
                }
            });
            this.append(this.#dialog);
        }
        #shouldClose() {
            const event = new CustomEvent("close", { cancelable: true });
            this.dispatchEvent(event);
            return event.defaultPrevented === false;
        }
    }
    exports.WoltlabCoreDialogElement = WoltlabCoreDialogElement;
    window.customElements.define("woltlab-core-dialog", WoltlabCoreDialogElement);
    exports.default = WoltlabCoreDialogElement;
});
