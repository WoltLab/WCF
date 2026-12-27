define(["require", "exports", "tslib", "./Entry", "../Ckeditor/Event", "../Message/MessageTabMenu", "sortablejs", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Api/PostObject", "WoltLabSuite/Core/Core", "../Ckeditor", "../File/Helper", "../File/DropZone", "WoltLabSuite/Core/Api/Files/DeleteFile"], function (require, exports, tslib_1, Entry_1, Event_1, MessageTabMenu_1, sortablejs_1, PromiseMutex_1, PostObject_1, Core_1, Ckeditor_1, Helper_1, DropZone_1, DeleteFile_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    exports.deleteUnsavedAttachments = deleteUnsavedAttachments;
    sortablejs_1 = tslib_1.__importDefault(sortablejs_1);
    function fileToAttachment(fileList, file, editor, uploaderToken) {
        fileList.append((0, Entry_1.createAttachmentFromFile)(file, editor, uploaderToken));
    }
    function setup(editorId) {
        const container = document.getElementById(`attachments_${editorId}`);
        if (container === null) {
            throw new Error(`The attachments container for '${editorId}' does not exist.`);
        }
        const tabMenu = (0, MessageTabMenu_1.getTabMenu)(editorId);
        const editor = document.getElementById(editorId);
        if (editor === null) {
            throw new Error(`The editor element for '${editorId}' does not exist.`);
        }
        const uploadButton = container.querySelector("woltlab-core-file-upload");
        if (uploadButton === null) {
            throw new Error("Expected the container to contain an upload button", {
                cause: {
                    container,
                },
            });
        }
        const dropZone = container.querySelector(".fileDropZone");
        if (dropZone !== null) {
            (0, DropZone_1.setupDropZone)(dropZone, container, uploadButton);
        }
        let fileList = container.querySelector(".fileList");
        if (fileList === null) {
            fileList = document.createElement("ol");
            fileList.classList.add("fileList");
            if (dropZone !== null) {
                dropZone.before(fileList);
            }
            else {
                uploadButton.insertAdjacentElement("afterend", fileList);
            }
        }
        fileList.classList.add("fileList--sortable");
        new sortablejs_1.default(fileList, {
            direction: "vertical",
            dragClass: ".fileList__item",
            ghostClass: "fileList__item--ghost",
            handle: ".fileList__item__file",
            animation: 150,
            fallbackOnBody: true,
            onChange(event) {
                const file = event.item.querySelector("woltlab-core-file");
                const thumbnail = file.thumbnails.find((thumbnail) => thumbnail.identifier === "tiny");
                if (thumbnail !== undefined) {
                    file.thumbnail = thumbnail;
                }
                else if (file.link) {
                    file.previewUrl = file.link;
                }
            },
            onEnd: (0, PromiseMutex_1.promiseMutex)(async (event) => {
                if (event.oldIndex === event.newIndex) {
                    return;
                }
                const attachmentIDs = Array.from(fileList.querySelectorAll("woltlab-core-file"))
                    .map((file) => file.data?.attachmentID)
                    .filter((attachmentID) => attachmentID !== undefined);
                const context = JSON.parse(uploadButton.dataset.context);
                delete context.showOrder;
                await (0, PostObject_1.postObject)(`${window.WSC_RPC_API_URL}core/attachments/show-order`, { ...context, attachmentIDs });
            }),
        });
        let showOrder = -1;
        uploadButton.addEventListener("uploadStart", (event) => {
            fileToAttachment(fileList, event.detail, editor, (0, Helper_1.getUploaderToken)(uploadButton));
            const context = JSON.parse(uploadButton.dataset.context);
            context.showOrder = ++showOrder;
            uploadButton.dataset.context = JSON.stringify(context);
        });
        (0, Event_1.listenToCkeditor)(editor)
            .uploadAttachment((payload) => {
            const event = new CustomEvent("ckeditorDrop", {
                detail: payload,
            });
            uploadButton.dispatchEvent(event);
            const messageTabMenu = document.querySelector(`.messageTabMenu[data-wysiwyg-container-id="${editorId}"]`);
            if (messageTabMenu === null) {
                return;
            }
            const menu = (0, MessageTabMenu_1.getTabMenu)(editorId);
            if (menu !== undefined && menu.activeTabName !== "attachments") {
                menu.setActiveTab("attachments");
            }
        })
            .collectMetaData((payload) => {
            let context = undefined;
            try {
                if (uploadButton.dataset.context !== undefined) {
                    context = JSON.parse(uploadButton.dataset.context);
                }
            }
            catch (e) {
                if (window.ENABLE_DEBUG_MODE) {
                    console.warn("Unable to parse the context.", e);
                }
            }
            if (context !== undefined) {
                payload.metaData.tmpHash = context.tmpHash;
            }
        })
            .reset(() => {
            fileList.querySelectorAll(".fileList__item").forEach((element) => element.remove());
        });
        const existingFiles = container.querySelector(".attachment__list__existingFiles");
        if (existingFiles !== null) {
            existingFiles.querySelectorAll("woltlab-core-file").forEach((file) => {
                fileToAttachment(fileList, file, editor, (0, Helper_1.getUploaderToken)(uploadButton));
                const attachmentShowOrder = file.data?.showOrder;
                if (typeof attachmentShowOrder === "number") {
                    showOrder = Math.max(showOrder, attachmentShowOrder);
                }
            });
            existingFiles.remove();
        }
        const files = fileList.getElementsByTagName("woltlab-core-file");
        const observer = new MutationObserver(() => {
            let counter = 0;
            for (const file of files) {
                if (!file.isFailedUpload()) {
                    counter++;
                }
            }
            tabMenu?.setTabCounter("attachments", counter);
        });
        observer.observe(fileList, {
            childList: true,
            subtree: true,
        });
        (0, Event_1.listenToCkeditor)(editor)
            .changeData((0, Core_1.debounce)(() => {
            observeInsertedAttachments(editor, files);
        }, 500))
            .ready(() => {
            observeInsertedAttachments(editor, files);
        });
    }
    /**
     * Deletes the attachments of the editor that have been uploaded but not yet
     * been assigned to an object. The attachments must be deleted explicitly
     * when a message is discarded, because the temporary hash of the attachments
     * is stable and they would otherwise reappear in the form.
     *
     * Resetting the editor is not sufficient, because a reset only removes the
     * attachments from the list.
     *
     * @since 6.3
     */
    async function deleteUnsavedAttachments(editorId) {
        const container = document.getElementById(`attachments_${editorId}`);
        if (container === null) {
            return;
        }
        const uploadButton = container.querySelector("woltlab-core-file-upload");
        if (uploadButton === null) {
            return;
        }
        const uploaderToken = (0, Helper_1.getUploaderToken)(uploadButton);
        const editor = document.getElementById(editorId);
        for (const file of container.querySelectorAll(".fileList woltlab-core-file")) {
            const fileId = file.fileId;
            if (fileId === undefined || file.isFailedUpload()) {
                continue;
            }
            const { attachmentID, messageObjectID } = file.data;
            if (messageObjectID) {
                // The attachment belongs to an existing message.
                continue;
            }
            (await (0, DeleteFile_1.deleteFile)(fileId, uploaderToken)).unwrap();
            (0, Event_1.dispatchToCkeditor)(editor).removeAttachment({
                attachmentId: attachmentID,
            });
            file.closest(".fileList__item")?.remove();
        }
    }
    function observeInsertedAttachments(element, files) {
        const editor = (0, Ckeditor_1.getCkeditor)(element);
        if (editor === undefined) {
            throw new Error(`Could not find the CKEditor for element '${element.id}'.`);
        }
        const embeddedAttachments = new Set();
        editor.element.querySelectorAll(".woltlabAttachment[data-attachment-id]").forEach((img) => {
            const attachmentId = parseInt(img.dataset.attachmentId);
            embeddedAttachments.add(attachmentId);
        });
        const bbcodeMatches = editor.element.innerText.matchAll(/\[attach=(?:'|")?(\d+)(?:'|")?(?:,[^]]+?)?\]\[\/attach\]/g);
        for (const match of bbcodeMatches) {
            const attachmentId = parseInt(match[1]);
            embeddedAttachments.add(attachmentId);
        }
        for (const file of files) {
            if (file.isFailedUpload()) {
                continue;
            }
            const wrapper = file.closest(".fileList__item");
            if (wrapper === null) {
                continue;
            }
            const { attachmentID } = file.data;
            if (embeddedAttachments.has(attachmentID)) {
                wrapper.classList.add("fileList__item--inserted");
            }
            else {
                wrapper.classList.remove("fileList__item--inserted");
            }
        }
    }
});
