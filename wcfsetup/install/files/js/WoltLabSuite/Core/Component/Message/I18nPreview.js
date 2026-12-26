/**
 * Provides previews for mulitple CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Component/Ckeditor/Event", "WoltLabSuite/Core/Component/Message/Preview"], function (require, exports, PromiseMutex_1, Event_1, Preview_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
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
            return (0, Preview_1.showPreview)(messageFieldId, activeEditor, objectType, objectId);
        }));
    }
});
