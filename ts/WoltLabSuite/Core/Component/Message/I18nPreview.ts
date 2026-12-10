/**
 * Provides previews for mulitple CKEditor 5 message fields.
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
import { setEmptyMessageError } from "WoltLabSuite/Core/Component/Message/Preview";
import { CKEditor } from "WoltLabSuite/Core/Component/Ckeditor";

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

function getEditorMap(messageFieldIds: string[]): Map<string, CKEditor> {
  const map = new Map<string, CKEditor>();
  messageFieldIds.forEach((messageFieldId) => {
    listenToCkeditor(document.getElementById(messageFieldId)!).ready(({ ckeditor }) => {
      map.set(messageFieldId, ckeditor);
    });
  });

  return map;
}

function getActiveEditor(map: Map<string, CKEditor>): [string, CKEditor] | undefined {
  let activeEditor: [string, CKEditor] | undefined = undefined;
  map.forEach((editor, messageFieldId) => {
    if (editor.isVisible()) {
      activeEditor = [messageFieldId, editor];
    }
  });

  return activeEditor;
}

export function setup(messageFieldIds: string[], previewButtonId: string, objectType: string, objectId: number): void {
  const map = getEditorMap(messageFieldIds);

  document.getElementById(previewButtonId)?.addEventListener(
    "click",
    promiseMutex(() => {
      const active = getActiveEditor(map);
      if (active === undefined) {
        return Promise.resolve();
      }

      const [messageFieldId, activeEditor] = active;
      if (activeEditor.getHtml() === "") {
        setEmptyMessageError(messageFieldId, activeEditor, true);
        return Promise.resolve();
      } else {
        setEmptyMessageError(messageFieldId, activeEditor, false);
      }

      return loadPreview(activeEditor.getHtml(), objectType, objectId);
    }),
  );
}
