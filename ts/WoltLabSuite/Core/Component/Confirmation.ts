/**
 * The `confirmationFactory()` offers a consistent way to
 * prompt the user to confirm an action.
 *
 * The actions at minimum require you to provide the question
 * of the dialog. The question is used as the title of dialog
 * and must always be a full sentence that makes a reference
 * to the elements being affectedby the action.
 *
 * Confirmation dialogs should only be presented for actions
 * that are either destructive or that might have a severe
 * impact when executed unintentionally. You should not prompt
 * the user for actions that have no harmful impact in order
 * to prevent confirmation fatigue.
 *
 * Please see the documentation for the guidelines on
 * confirmation dialogs and the phrasing of the question.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */

import { dialogFactory } from "./Dialog";
import { getPhrase } from "../Language";
import * as DomUtil from "../Dom/Util";
import { unescapeHTML } from "../StringUtil";
import { ConfirmationCustom } from "./Confirmation/Custom";

type ResultSoftDeleteWithoutReason = {
  result: boolean;
};
type ResultConfirmationWithReason = {
  result: boolean;
  reason: string;
};

class ConfirmationPrefab {
  custom(question: string): ConfirmationCustom {
    return new ConfirmationCustom(question);
  }

  async delete(title?: string, affectedObjects: string[] = []): Promise<boolean> {
    const content = document.createDocumentFragment();
    if (affectedObjects.length > 0) {
      const text = document.createElement("p");
      text.classList.add("dialog__confirmation__text");
      text.textContent = getPhrase("wcf.dialog.confirmation.delete.affectedObjects");

      const list = document.createElement("ul");
      list.classList.add("dialog__confirmation__affectedObjects");
      for (const name of affectedObjects) {
        const item = document.createElement("li");
        item.classList.add("dialog__confirmation__affectedObject");
        item.textContent = name;
        list.append(item);
      }

      content.append(text, list);
    }

    const icon = document.createElement("fa-icon");
    icon.setIcon("circle-exclamation");

    const warningText = document.createElement("span");
    warningText.textContent = getPhrase("wcf.dialog.confirmation.cannotBeUndone");

    const warning = document.createElement("p");
    warning.classList.add("dialog__confirmation__warning");
    warning.append(icon, warningText);
    content.append(warning);

    const dialog = dialogFactory()
      .fromElement(content)
      .asConfirmation({
        primary: getPhrase("wcf.dialog.button.primary.delete"),
        isDanger: true,
      });

    let question: string;
    if (title === undefined) {
      question = getPhrase("wcf.dialog.confirmation.delete.indeterminate");
    } else {
      question = unescapeHTML(getPhrase("wcf.dialog.confirmation.delete", { title }));
    }
    dialog.show(question);

    return new Promise<boolean>((resolve) => {
      dialog.addEventListener("primary", () => resolve(true));
      dialog.addEventListener("cancel", () => resolve(false));
    });
  }

  async disable(title?: string): Promise<boolean> {
    const dialog = dialogFactory().withoutContent().asConfirmation();

    let question: string;
    if (title === undefined) {
      question = getPhrase("wcf.dialog.confirmation.disable.indeterminate");
    } else {
      question = unescapeHTML(getPhrase("wcf.dialog.confirmation.disable", { title }));
    }

    dialog.show(question);

    return new Promise<boolean>((resolve) => {
      dialog.addEventListener("primary", () => resolve(true));
      dialog.addEventListener("cancel", () => resolve(false));
    });
  }

  async restore(title?: string): Promise<boolean> {
    const dialog = dialogFactory().withoutContent().asConfirmation();

    let question: string;
    if (title === undefined) {
      question = getPhrase("wcf.dialog.confirmation.restore.indeterminate");
    } else {
      question = unescapeHTML(getPhrase("wcf.dialog.confirmation.restore", { title }));
    }

    dialog.show(question);

    return new Promise<boolean>((resolve) => {
      dialog.addEventListener("primary", () => resolve(true));
      dialog.addEventListener("cancel", () => resolve(false));
    });
  }

  async softDelete(): Promise<ResultSoftDeleteWithoutReason>;
  async softDelete(title: string | undefined): Promise<ResultSoftDeleteWithoutReason>;
  async softDelete(title: string | undefined, askForReason: false): Promise<ResultSoftDeleteWithoutReason>;
  async softDelete(title: string | undefined, askForReason: true): Promise<ResultConfirmationWithReason>;
  async softDelete(
    title?: string,
    askForReason = false,
  ): Promise<ResultConfirmationWithReason | ResultSoftDeleteWithoutReason> {
    let question: string;
    if (title === undefined) {
      question = getPhrase("wcf.dialog.confirmation.softDelete.indeterminate");
    } else {
      question = unescapeHTML(getPhrase("wcf.dialog.confirmation.softDelete", { title }));
    }

    if (askForReason) {
      return this.withReason(question, true);
    }

    const dialog = dialogFactory().withoutContent().asConfirmation();
    dialog.show(question);

    return new Promise<ResultSoftDeleteWithoutReason>((resolve) => {
      dialog.addEventListener("primary", () => {
        resolve({
          result: true,
        });
      });

      dialog.addEventListener("cancel", () => {
        resolve({
          result: false,
        });
      });
    });
  }

  async withReason(question: string, isOptional: boolean): Promise<ResultConfirmationWithReason> {
    const dialog = dialogFactory().withoutContent().asConfirmation();

    const id = DomUtil.getUniqueId();
    const label = getPhrase(isOptional ? "wcf.dialog.confirmation.reason.optional" : "wcf.dialog.confirmation.reason");

    const dl = document.createElement("dl");
    dl.innerHTML = `
      <dt><label for="${id}">${label}</label></dt>
      <dd><textarea id="${id}" cols="40" rows="3"></textarea></dd>
    `;
    const reason = dl.querySelector("textarea")!;

    dialog.content.append(dl);

    if (!isOptional) {
      dialog.addEventListener("validate", (event) => {
        if (reason.value.trim() === "") {
          event.preventDefault();

          dl.classList.add("formError");
          DomUtil.innerError(reason, getPhrase("wcf.global.form.error.empty"));
        } else {
          dl.classList.remove("formError");
          DomUtil.innerError(reason, false);
        }
      });
    }

    dialog.show(question);

    return new Promise<ResultConfirmationWithReason>((resolve) => {
      dialog.addEventListener("primary", () => {
        resolve({
          result: true,
          reason: reason.value.trim(),
        });
      });

      dialog.addEventListener("cancel", () => {
        resolve({
          result: false,
          reason: "",
        });
      });
    });
  }
}

export function confirmationFactory(): ConfirmationPrefab {
  return new ConfirmationPrefab();
}
