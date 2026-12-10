/**
 * Provides previews for mulitple CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Ajax", "WoltLabSuite/Core/Component/Ckeditor/Event", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Component/Message/Preview"], function (require, exports, PromiseMutex_1, Ajax_1, Event_1, Dialog_1, Language_1, Preview_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    async function loadPreview(message, objectType, objectId) {
        const response = (await (0, Ajax_1.dboAction)("getMessagePreview", "wcf\\data\\bbcode\\MessagePreviewAction")
            .payload({
            data: {
                message,
            },
            messageObjectType: objectType,
            messageObjectID: objectId,
        })
            .dispatch());
        const dialog = (0, Dialog_1.dialogFactory)()
            .fromHtml('<div class="htmlContent">' + response.message + "</div>")
            .withoutControls();
        dialog.show((0, Language_1.getPhrase)("wcf.global.preview"));
    }
    function getEditorMap(messageFieldIds) {
        const map = new Map();
        messageFieldIds.forEach((messageFieldId) => {
            (0, Event_1.listenToCkeditor)(document.getElementById(messageFieldId)).ready(({ ckeditor }) => {
                map.set(messageFieldId, ckeditor);
            });
        });
        return map;
    }
    function getActiveEditor(map) {
        let activeEditor = undefined;
        map.forEach((editor, messageFieldId) => {
            if (editor.isVisible()) {
                activeEditor = [messageFieldId, editor];
            }
        });
        return activeEditor;
    }
    function setup(messageFieldIds, previewButtonId, objectType, objectId) {
        const map = getEditorMap(messageFieldIds);
        document.getElementById(previewButtonId)?.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => {
            const active = getActiveEditor(map);
            if (active === undefined) {
                return Promise.resolve();
            }
            const [messageFieldId, activeEditor] = active;
            if (activeEditor.getHtml() === "") {
                (0, Preview_1.setEmptyMessageError)(messageFieldId, activeEditor, true);
                return Promise.resolve();
            }
            else {
                (0, Preview_1.setEmptyMessageError)(messageFieldId, activeEditor, false);
            }
            return loadPreview(activeEditor.getHtml(), objectType, objectId);
        }));
    }
});
