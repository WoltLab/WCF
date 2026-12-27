/**
 * Prepares the installation or update of packages and starts it. Prompts for the
 * authentication credentials on rejection and reports conflicting packages.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage", "WoltLabSuite/Core/Acp/Component/Package/Installation", "WoltLabSuite/Core/Api/Packages/PreparePackages", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Dom/Util", "WoltLabSuite/Core/Language"], function (require, exports, tslib_1, ErrorMessage_1, Installation_1, PreparePackages_1, Dialog_1, Util_1, Language_1) {
    "use strict";
    Util_1 = tslib_1.__importDefault(Util_1);
    class AcpUiPackagePrepareInstallation {
        #pending = false;
        async start(identifier, version, redirectLocation) {
            await this.startMultiple({ [identifier]: version }, redirectLocation);
        }
        /**
         * Prepares the installation of several packages in a single run and starts
         * it. `packages` maps the package identifier to the version, an empty string
         * selects the newest version. Resolves with `true` once the installation has
         * been started, or with `false` if it was aborted, rejected due to a conflict
         * or there was nothing to install.
         */
        async startMultiple(packages, redirectLocation) {
            const outcome = await this.#prepare("install", packages);
            if (outcome.type !== "queue") {
                return false;
            }
            void (0, Installation_1.startInstallation)(outcome.queueId, { redirectLocation });
            return true;
        }
        /**
         * Prepares the installation of the package of a StoreCode from the official
         * package servers and starts it. The caller is responsible for reporting
         * `nothingToDo` and `unknownPackage`.
         */
        async startFromStoreCode(storeCode) {
            const outcome = await this.#prepare("install", { [storeCode.package]: "" }, storeCode);
            if (outcome.type === "queue") {
                void (0, Installation_1.startInstallation)(outcome.queueId);
            }
            return outcome.type;
        }
        /**
         * Prepares the update of installed packages and starts it, see `startMultiple()`.
         */
        async startUpdate(packages) {
            const outcome = await this.#prepare("update", packages);
            if (outcome.type !== "queue") {
                return false;
            }
            void (0, Installation_1.startInstallation)(outcome.queueId, { isUpdate: true });
            return true;
        }
        async #prepare(action, packages, storeCode) {
            if (this.#pending) {
                throw new Error("There is already a pending installation.");
            }
            this.#pending = true;
            const isStoreCode = storeCode !== undefined;
            let authData = undefined;
            if (isStoreCode) {
                const { password, username } = storeCode;
                authData = { isStoreCode, password, saveCredentials: false, username };
            }
            let credentialsDialog = undefined;
            try {
                while (true) {
                    let result;
                    try {
                        result = await (0, PreparePackages_1.preparePackages)(action, packages, authData);
                    }
                    finally {
                        credentialsDialog?.close();
                        credentialsDialog = undefined;
                    }
                    // The request was aborted by leaving the page.
                    if (result === undefined) {
                        return { type: "aborted" };
                    }
                    if (!result.ok) {
                        if (result.error.param === "unknownPackage" && isStoreCode) {
                            return { type: "unknownPackage" };
                        }
                        if (result.error.param === "unknownPackage" || result.error.param === "preparation") {
                            (0, ErrorMessage_1.showErrorMessage)(result.error.code);
                            return { type: "aborted" };
                        }
                    }
                    const response = result.unwrap();
                    switch (response.type) {
                        case "authorizationRequired": {
                            const credentials = await this.#promptCredentials(response.template);
                            if (credentials === undefined) {
                                return { type: "aborted" };
                            }
                            // The retry must not fall back to unofficial package servers.
                            authData = { ...credentials.authData, isStoreCode };
                            credentialsDialog = credentials.dialog;
                            break;
                        }
                        case "conflict":
                            await this.#showConflict(response.template);
                            return { type: "aborted" };
                        case "queue":
                            if (response.queueID === null) {
                                return { type: "nothingToDo" };
                            }
                            return { queueId: response.queueID, type: "queue" };
                        default:
                            throw new Error("Unexpected response type");
                    }
                }
            }
            finally {
                this.#pending = false;
            }
        }
        /**
         * Resolves with the submitted credentials and their dialog, which stays open
         * until the caller closes it, or with `undefined` if the dialog was closed.
         */
        #promptCredentials(template) {
            const dialog = (0, Dialog_1.dialogFactory)().fromHtml(template).withoutControls();
            return new Promise((resolve) => {
                dialog.addEventListener("afterClose", () => resolve(undefined));
                // The templates for a paid upgrade or a required purchase do not offer a form.
                const submitButton = dialog.content.querySelector('.formSubmit > button[data-type="submit"]');
                submitButton?.addEventListener("click", () => {
                    const authData = this.#getAuthData(dialog, parseInt(submitButton.dataset.packageUpdateServerId, 10));
                    if (authData === undefined) {
                        return;
                    }
                    submitButton.disabled = true;
                    dialog.addEventListener("close", (event) => event.preventDefault());
                    resolve({ authData, dialog });
                });
                dialog.show((0, Language_1.getPhrase)("wcf.acp.package.update.unauthorized"));
            });
        }
        #getAuthData(dialog, packageUpdateServerID) {
            const usernameInput = dialog.content.querySelector("#packageUpdateServerUsername");
            const passwordInput = dialog.content.querySelector("#packageUpdateServerPassword");
            // The option is only available to users who can edit package servers.
            const saveCredentials = dialog.content.querySelector("#packageUpdateServerSaveCredentials");
            Util_1.default.innerError(usernameInput, false);
            Util_1.default.innerError(passwordInput, false);
            const username = usernameInput.value.trim();
            if (username === "") {
                Util_1.default.innerError(usernameInput, (0, Language_1.getPhrase)("wcf.global.form.error.empty"));
                return undefined;
            }
            const password = passwordInput.value.trim();
            if (password === "") {
                Util_1.default.innerError(passwordInput, (0, Language_1.getPhrase)("wcf.global.form.error.empty"));
                return undefined;
            }
            return {
                packageUpdateServerID,
                password,
                saveCredentials: saveCredentials?.checked ?? false,
                username,
            };
        }
        #showConflict(template) {
            const dialog = (0, Dialog_1.dialogFactory)().fromHtml(template).asAlert();
            return new Promise((resolve) => {
                dialog.addEventListener("afterClose", () => resolve());
                dialog.show((0, Language_1.getPhrase)("wcf.acp.package.update.excludedPackages"));
            });
        }
    }
    return AcpUiPackagePrepareInstallation;
});
