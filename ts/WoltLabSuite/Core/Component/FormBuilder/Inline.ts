/**
 * Promise-based API to submit a form builder form that is embedded directly
 * into a page to a PSR-15 controller.
 *
 * The form is expected to be the only content of the container element. The
 * controller responds with `{ form }` if the validation failed and with
 * `{ form, result }` on success, the form is re-rendered in both cases. A
 * successful response without a form (`{ result }`) destroys the form after
 * the callback has settled, which is used by forms that are only shown
 * temporarily, e.g. to edit a message. This allows the form to remain visible
 * until the caller has replaced it. The callback must replace or remove the
 * container itself and must not render into it, because the container is
 * emptied afterwards.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { prepareRequest } from "../../Ajax/Backend";
import * as DomUtil from "../../Dom/Util";
import * as FormBuilderManager from "../../Form/Builder/Manager";
import { getCkeditor } from "../Ckeditor";
import { clearQuotesForEditor } from "../Quote/Storage";
import { deleteUnsavedAttachments } from "../Attachment/List";
import { getScrollBehavior } from "../../Ui/Scroll";

type ResponseSubmitForm =
  | {
      form: string;
      formId: string;
    }
  | {
      form: string;
      formId: string;
      result: unknown;
    }
  | {
      result: unknown;
    };

type SuccessCallback<T> = (result: T) => void | Promise<void>;

export type InlineFormHandle = {
  /**
   * Destroys the editors, discards their drafts and removes the form from
   * the container.
   */
  destroy(): Promise<void>;

  /**
   * Discards the input of the editors by deleting the uploaded attachments
   * and resetting the editors, which also removes their drafts. The form
   * remains usable afterwards.
   *
   * Attachments that already belong to an existing message are preserved.
   */
  discard(): Promise<void>;
};

class InlineForm<T> implements InlineFormHandle {
  readonly #container: HTMLElement;
  readonly #endpoint: string;
  readonly #formId: string;
  readonly #onSuccess: SuccessCallback<T>;
  #isSubmitting = false;

  constructor(container: HTMLElement, formId: string, endpoint: string, onSuccess: SuccessCallback<T>) {
    this.#container = container;
    this.#formId = formId;
    this.#endpoint = endpoint;
    this.#onSuccess = onSuccess;

    this.#initSubmitButton();
  }

  #initSubmitButton(): void {
    const submitButton = this.#getSubmitButton();
    submitButton.addEventListener("click", () => {
      void this.#submit();
    });
  }

  #getSubmitButton(): HTMLButtonElement {
    const submitButton = document.getElementById(`${this.#formId}_submitButton`);
    if (!(submitButton instanceof HTMLButtonElement)) {
      throw new Error(`Unable to find the submit button of the form '${this.#formId}'.`);
    }

    return submitButton;
  }

  async #submit(): Promise<void> {
    if (this.#isSubmitting) {
      return;
    }

    this.#isSubmitting = true;
    const submitButton = this.#getSubmitButton();
    submitButton.disabled = true;

    try {
      const data = await FormBuilderManager.getData(this.#formId);
      const response = (await prepareRequest(this.#endpoint).post(data).fetchAsJson()) as ResponseSubmitForm;

      if ("result" in response) {
        if ("form" in response) {
          this.#resetEditors();
          this.#render(response.form);

          await this.#onSuccess(response.result as T);
        } else {
          try {
            await this.#onSuccess(response.result as T);
          } finally {
            await this.destroy();
          }
        }
      } else {
        this.#render(response.form);
        this.#scrollToFirstError();
      }
    } finally {
      this.#isSubmitting = false;

      // The button is replaced when the form is re-rendered.
      if (submitButton.isConnected) {
        submitButton.disabled = false;
      }
    }
  }

  /**
   * Resets the editors before the form is discarded, this removes the drafts
   * and the attachments of the editors.
   */
  #resetEditors(): void {
    this.#container.querySelectorAll<HTMLTextAreaElement>("textarea.wysiwygTextarea").forEach((textarea) => {
      const ckeditor = getCkeditor(textarea);
      if (ckeditor === undefined) {
        return;
      }

      ckeditor.reset();
      clearQuotesForEditor(textarea.id);
    });
  }

  async discard(): Promise<void> {
    for (const textarea of this.#container.querySelectorAll<HTMLTextAreaElement>("textarea.wysiwygTextarea")) {
      await deleteUnsavedAttachments(textarea.id);
    }

    this.#resetEditors();
  }

  async destroy(): Promise<void> {
    for (const textarea of this.#container.querySelectorAll<HTMLTextAreaElement>("textarea.wysiwygTextarea")) {
      const ckeditor = getCkeditor(textarea);
      if (ckeditor === undefined) {
        continue;
      }

      await ckeditor.destroy();
      ckeditor.discardDraft();
      clearQuotesForEditor(textarea.id);
    }

    if (FormBuilderManager.hasForm(this.#formId)) {
      FormBuilderManager.unregisterForm(this.#formId);
    }

    this.#container.innerHTML = "";
  }

  #render(html: string): void {
    if (FormBuilderManager.hasForm(this.#formId)) {
      FormBuilderManager.unregisterForm(this.#formId);
    }

    DomUtil.setInnerHtml(this.#container, html);

    this.#initSubmitButton();
  }

  #scrollToFirstError(): void {
    const error = this.#container.querySelector('.formField__errors, woltlab-core-notice[type="error"]');
    error?.scrollIntoView({ behavior: getScrollBehavior(), block: "center" });
  }
}

/**
 * Sets up the form with the given id that has been rendered into the given
 * container. The callback is invoked with the result of a successful
 * submission after the form has been reset or before it is destroyed. In the
 * latter case the callback must not render into the container.
 */
export function setupInlineForm<T = unknown>(
  container: HTMLElement,
  formId: string,
  endpoint: string,
  onSuccess: SuccessCallback<T>,
): InlineFormHandle {
  return new InlineForm<T>(container, formId, endpoint, onSuccess);
}
