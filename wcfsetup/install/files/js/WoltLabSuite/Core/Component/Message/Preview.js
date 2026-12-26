/**
 * Provides previews for CKEditor 5 message fields.
 *
 * @author Marcel Werk
 * @copyright 2001-2024 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.2
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Api/Messages/RenderMessagePreview", "WoltLabSuite/Core/Component/Ckeditor/Event", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Form/Builder/Field/Error"], function (require, exports, tslib_1, PromiseMutex_1, RenderMessagePreview_1, Event_1, Dialog_1, Language_1, Util_1, Error_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setEmptyMessageError = setEmptyMessageError;
    exports.showPreview = showPreview;
    exports.setup = setup;
    Util_1 = tslib_1.__importDefault(Util_1);
    function setMessageError(messageFieldId, ckeditor, message) {
        if (document.getElementById(messageFieldId + "Container")?.classList.contains("formField")) {
            (0, Error_1.setFieldError)(messageFieldId, message);
        }
        else {
            Util_1.default.innerError(ckeditor.element, message);
        }
    }
    /**
     * Displays or removes the error for an empty message, using the form builder error markup
     * if the editor belongs to a form builder field.
     */
    function setEmptyMessageError(messageFieldId, ckeditor, hasError) {
        setMessageError(messageFieldId, ckeditor, hasError ? (0, Language_1.getPhrase)("wcf.global.form.error.empty") : null);
    }
    /**
     * Shows the preview of the editor's content in a dialog or displays an error if the
     * message is empty or has been rejected.
     *
     * @since 6.3
     */
    async function showPreview(messageFieldId, ckeditor, objectType, objectId) {
        const message = ckeditor.getHtml();
        if (message === "") {
            setEmptyMessageError(messageFieldId, ckeditor, true);
            return;
        }
        setEmptyMessageError(messageFieldId, ckeditor, false);
        // Templates pass the object id as a string that is empty if there is no object.
        const response = await (0, RenderMessagePreview_1.renderMessagePreview)(message, objectType, Number(objectId));
        if (!response.ok) {
            const validationError = response.error.getValidationError();
            if (validationError?.param === "message") {
                setMessageError(messageFieldId, ckeditor, validationError.code);
                return;
            }
        }
        const dialog = (0, Dialog_1.dialogFactory)()
            .fromHtml('<div class="htmlContent">' + response.unwrap().message + "</div>")
            .withoutControls();
        dialog.show((0, Language_1.getPhrase)("wcf.global.preview"));
    }
    function setup(messageFieldId, previewButtonId, objectType, objectId) {
        (0, Event_1.listenToCkeditor)(document.getElementById(messageFieldId)).ready(({ ckeditor }) => {
            document.getElementById(previewButtonId)?.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => showPreview(messageFieldId, ckeditor, objectType, objectId)));
        });
    }
});
