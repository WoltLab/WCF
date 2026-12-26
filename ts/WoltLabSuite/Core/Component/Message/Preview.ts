/**
 * Provides previews for CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { renderMessagePreview } from "WoltLabSuite/Core/Api/Messages/RenderMessagePreview";
import { listenToCkeditor } from "WoltLabSuite/Core/Component/Ckeditor/Event";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import { CKEditor } from "WoltLabSuite/Core/Component/Ckeditor";
import { setFieldError } from "WoltLabSuite/Core/Form/Builder/Field/Error";

function setMessageError(messageFieldId: string, ckeditor: CKEditor, message: string | null): void {
  if (document.getElementById(messageFieldId + "Container")?.classList.contains("formField")) {
    setFieldError(messageFieldId, message);
  } else {
    DomUtil.innerError(ckeditor.element, message);
  }
}

/**
 * Displays or removes the error for an empty message, using the form builder error markup
 * if the editor belongs to a form builder field.
 */
export function setEmptyMessageError(messageFieldId: string, ckeditor: CKEditor, hasError: boolean): void {
  setMessageError(messageFieldId, ckeditor, hasError ? getPhrase("wcf.global.form.error.empty") : null);
}

/**
 * Shows the preview of the editor's content in a dialog or displays an error if the
 * message is empty or has been rejected.
 *
 * @since 6.3
 */
export async function showPreview(
  messageFieldId: string,
  ckeditor: CKEditor,
  objectType: string,
  objectId: number,
): Promise<void> {
  const message = ckeditor.getHtml();
  if (message === "") {
    setEmptyMessageError(messageFieldId, ckeditor, true);
    return;
  }

  setEmptyMessageError(messageFieldId, ckeditor, false);

  // Templates pass the object id as a string that is empty if there is no object.
  const response = await renderMessagePreview(message, objectType, Number(objectId));
  if (!response.ok) {
    const validationError = response.error.getValidationError();
    if (validationError?.param === "message") {
      setMessageError(messageFieldId, ckeditor, validationError.code);
      return;
    }
  }

  const dialog = dialogFactory()
    .fromHtml('<div class="htmlContent">' + response.unwrap().message + "</div>")
    .withoutControls();
  dialog.show(getPhrase("wcf.global.preview"));
}

export function setup(messageFieldId: string, previewButtonId: string, objectType: string, objectId: number): void {
  listenToCkeditor(document.getElementById(messageFieldId)!).ready(({ ckeditor }) => {
    document.getElementById(previewButtonId)?.addEventListener(
      "click",
      promiseMutex(() => showPreview(messageFieldId, ckeditor, objectType, objectId)),
    );
  });
}
