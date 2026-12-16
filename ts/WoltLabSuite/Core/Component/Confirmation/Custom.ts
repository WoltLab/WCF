/**
 * Helper module to expose a fluent API for custom
 * prompts created through `notificationFactory()`.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */

import { dialogFactory } from "../Dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";
import WoltlabCoreDialogElement from "../../Element/woltlab-core-dialog";
import DialogControls from "../Dialog/Controls";

type CallbackWithFormElements = (dialog: WoltlabCoreDialogElement) => void;
type ResultWithFormElements = {
  result: boolean;
  dialog: WoltlabCoreDialogElement;
};

export class ConfirmationCustom {
  readonly #question: string;
  #isBackdropDismissible = true;
  #isDangerous = false;
  #primaryLabel?: string;

  constructor(question: string) {
    this.#question = question;
  }

  /**
   * Highlights the confirm button as a dangerous action.
   *
   * @since 6.3
   */
  asDangerous(): this {
    this.#isDangerous = true;

    return this;
  }

  /**
   * Replaces the generic label of the confirm button, which should
   * name the action, for example “Uninstall”.
   *
   * @since 6.3
   */
  withPrimaryLabel(label: string): this {
    this.#primaryLabel = label;

    return this;
  }

  /**
   * Keeps the dialog open when the user clicks on the backdrop.
   * It can still be canceled with the cancel button and the escape key.
   *
   * @since 6.3
   */
  withoutBackdropDismissal(): this {
    this.#isBackdropDismissible = false;

    return this;
  }

  async message(message: string): Promise<boolean> {
    if (message.trim() === "") {
      throw new Error(
        "An empty message for the delete confirmation was provided. Please use `defaultMessage()` if you do not want to provide a custom message.",
      );
    }

    const dialog = this.#createDialog(dialogFactory().fromHtml(`<p>${message}</p>`));

    dialog.show(this.#question);

    return new Promise<boolean>((resolve) => {
      dialog.addEventListener("primary", () => resolve(true));
      dialog.addEventListener("cancel", () => resolve(false));
    });
  }

  async withFormElements(callback: CallbackWithFormElements): Promise<ResultWithFormElements> {
    const dialog = this.#createDialog(dialogFactory().withoutContent());

    callback(dialog);

    dialog.show(this.#question);

    return new Promise<ResultWithFormElements>((resolve) => {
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

  async withoutMessage(): Promise<boolean> {
    const dialog = this.#createDialog(dialogFactory().withoutContent());

    dialog.show(this.#question);

    return new Promise<boolean>((resolve) => {
      dialog.addEventListener("primary", () => resolve(true));
      dialog.addEventListener("cancel", () => resolve(false));
    });
  }

  #createDialog(controls: DialogControls): WoltlabCoreDialogElement {
    const dialog = controls.asConfirmation({
      primary: this.#primaryLabel ?? getPhrase("wcf.dialog.button.primary.confirm"),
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
