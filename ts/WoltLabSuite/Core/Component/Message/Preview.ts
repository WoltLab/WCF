/**
 * Provides previews for CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */

import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { dboAction } from "WoltLabSuite/Core/Ajax";
import { listenToCkeditor } from "WoltLabSuite/Core/Component/Ckeditor/Event";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import { CKEditor } from "WoltLabSuite/Core/Component/Ckeditor";
import { setFieldError } from "WoltLabSuite/Core/Form/Builder/Field/Error";

type ResponseGetMessagePreview = {
  message: string;
  raw: string;
};

async function loadPreview(message: string, objectType: string, objectId: number): Promise<void> {
  const response = (await dboAction("getMessagePreview", "wcf\\data\\bbcode\\MessagePreviewAction")
    .payload({
      data: {
        message,
      },
      messageObjectType: objectType,
      messageObjectID: objectId,
    })
    .dispatch()) as ResponseGetMessagePreview;

  const dialog = dialogFactory()
    .fromHtml('<div class="htmlContent">' + response.message + "</div>")
    .withoutControls();
  dialog.show(getPhrase("wcf.global.preview"));
}

/**
 * Displays or removes the error for an empty message, using the form builder error markup
 * if the editor belongs to a form builder field.
 */
export function setEmptyMessageError(messageFieldId: string, ckeditor: CKEditor, hasError: boolean): void {
  const message = hasError ? getPhrase("wcf.global.form.error.empty") : null;

  if (document.getElementById(messageFieldId + "Container")?.classList.contains("formField")) {
    setFieldError(messageFieldId, message);
  } else {
    DomUtil.innerError(ckeditor.element, message);
  }
}

export function setup(messageFieldId: string, previewButtonId: string, objectType: string, objectId: number): void {
  listenToCkeditor(document.getElementById(messageFieldId)!).ready(({ ckeditor }) => {
    document.getElementById(previewButtonId)?.addEventListener(
      "click",
      promiseMutex(() => {
        if (ckeditor.getHtml() === "") {
          setEmptyMessageError(messageFieldId, ckeditor, true);
          return Promise.resolve();
        } else {
          setEmptyMessageError(messageFieldId, ckeditor, false);
        }

        return loadPreview(ckeditor.getHtml(), objectType, objectId);
      }),
    );
  });
}
