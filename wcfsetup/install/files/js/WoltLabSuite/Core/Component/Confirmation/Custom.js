/**
 * Helper module to expose a fluent API for custom
 * prompts created through `notificationFactory()`.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */
define(["require", "exports", "../Dialog", "WoltLabSuite/Core/Language"], function (require, exports, Dialog_1, Language_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.ConfirmationCustom = void 0;
    class ConfirmationCustom {
        #question;
        #isBackdropDismissible = true;
        #isDangerous = false;
        #primaryLabel;
        constructor(question) {
            this.#question = question;
        }
        /**
         * Highlights the confirm button as a dangerous action.
         *
         * @since 6.3
         */
        asDangerous() {
            this.#isDangerous = true;
            return this;
        }
        /**
         * Replaces the generic label of the confirm button, which should
         * name the action, for example “Uninstall”.
         *
         * @since 6.3
         */
        withPrimaryLabel(label) {
            this.#primaryLabel = label;
            return this;
        }
        /**
         * Keeps the dialog open when the user clicks on the backdrop.
         * It can still be canceled with the cancel button and the escape key.
         *
         * @since 6.3
         */
        withoutBackdropDismissal() {
            this.#isBackdropDismissible = false;
            return this;
        }
        async message(message) {
            if (message.trim() === "") {
                throw new Error("An empty message for the delete confirmation was provided. Please use `defaultMessage()` if you do not want to provide a custom message.");
            }
            const dialog = this.#createDialog((0, Dialog_1.dialogFactory)().fromHtml(`<p>${message}</p>`));
            dialog.show(this.#question);
            return new Promise((resolve) => {
                dialog.addEventListener("primary", () => resolve(true));
                dialog.addEventListener("cancel", () => resolve(false));
            });
        }
        async withFormElements(callback) {
            const dialog = this.#createDialog((0, Dialog_1.dialogFactory)().withoutContent());
            callback(dialog);
            dialog.show(this.#question);
            return new Promise((resolve) => {
                dialog.addEventListener("primary", () => {
                    resolve({
                        result: true,
                        dialog,
                    });
                });
                dialog.addEventListener("cancel", () => {
                    resolve({
                        result: false,
                        dialog,
                    });
                });
            });
        }
        async withoutMessage() {
            const dialog = this.#createDialog((0, Dialog_1.dialogFactory)().withoutContent());
            dialog.show(this.#question);
            return new Promise((resolve) => {
                dialog.addEventListener("primary", () => resolve(true));
                dialog.addEventListener("cancel", () => resolve(false));
            });
        }
        #createDialog(controls) {
            const dialog = controls.asConfirmation({
                primary: this.#primaryLabel ?? (0, Language_1.getPhrase)("wcf.dialog.button.primary.confirm"),
                isDanger: this.#isDangerous,
            });
            if (!this.#isBackdropDismissible) {
                // The dialog controls turn a backdrop click into a click on the cancel
                // button, but only if no earlier listener has canceled the event.
                dialog.addEventListener("backdrop", (event) => event.preventDefault());
            }
            return dialog;
        }
    }
    exports.ConfirmationCustom = ConfirmationCustom;
});
