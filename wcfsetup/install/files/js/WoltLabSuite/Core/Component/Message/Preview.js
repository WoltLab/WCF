/**
 * Provides previews for CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Ajax", "WoltLabSuite/Core/Component/Ckeditor/Event", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Form/Builder/Field/Error"], function (require, exports, tslib_1, PromiseMutex_1, Ajax_1, Event_1, Dialog_1, Language_1, Util_1, Error_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setEmptyMessageError = setEmptyMessageError;
    exports.setup = setup;
    Util_1 = tslib_1.__importDefault(Util_1);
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
    /**
     * Displays or removes the error for an empty message, using the form builder error markup
     * if the editor belongs to a form builder field.
     */
    function setEmptyMessageError(messageFieldId, ckeditor, hasError) {
        const message = hasError ? (0, Language_1.getPhrase)("wcf.global.form.error.empty") : null;
        if (document.getElementById(messageFieldId + "Container")?.classList.contains("formField")) {
            (0, Error_1.setFieldError)(messageFieldId, message);
        }
        else {
            Util_1.default.innerError(ckeditor.element, message);
        }
    }
    function setup(messageFieldId, previewButtonId, objectType, objectId) {
        (0, Event_1.listenToCkeditor)(document.getElementById(messageFieldId)).ready(({ ckeditor }) => {
            document.getElementById(previewButtonId)?.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => {
                if (ckeditor.getHtml() === "") {
                    setEmptyMessageError(messageFieldId, ckeditor, true);
                    return Promise.resolve();
                }
                else {
                    setEmptyMessageError(messageFieldId, ckeditor, false);
                }
                return loadPreview(ckeditor.getHtml(), objectType, objectId);
            }));
        });
    }
});
