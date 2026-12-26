/**
 * Initiates a package installation based on the StoreCode provided in the
 * package installation screen.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "tslib", "../../../Ajax", "../../../Ajax/Status", "../../../Core", "WoltLabSuite/Core/Language", "../../../Dom/Util", "../../../Ui/Dialog", "WoltLabSuite/Core/Ajax/Error", "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage", "WoltLabSuite/Core/Acp/Component/Package/Installation", "WoltLabSuite/Core/Api/Packages/RefreshPackageDatabase"], function (require, exports, tslib_1, Ajax_1, AjaxStatus, Core_1, Language_1, Util_1, Dialog_1, Error_1, ErrorMessage_1, Installation_1, RefreshPackageDatabase_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    AjaxStatus = tslib_1.__importStar(AjaxStatus);
    Dialog_1 = tslib_1.__importDefault(Dialog_1);
    let codeInput;
    function detectCode(versionNumber) {
        const value = codeInput.value.trim();
        if (value === "") {
            (0, Util_1.innerError)(codeInput, false);
            return;
        }
        let isValid = false;
        if (value.startsWith("WoltLab_StoreCode_Do_Not_Share_")) {
            const decodedValue = window.atob(value.replace(/^WoltLab_StoreCode_Do_Not_Share_/, ""));
            let maybeJson;
            try {
                maybeJson = JSON.parse(decodedValue);
            }
            catch {
                // Skip invalid values.
            }
            if ((0, Core_1.isPlainObject)(maybeJson)) {
                const json = maybeJson;
                if (json.package && json.password && json.username) {
                    isValid = true;
                    void prepareInstallation(json, versionNumber);
                }
            }
        }
        if (isValid) {
            (0, Util_1.innerError)(codeInput, false);
        }
        else {
            (0, Util_1.innerError)(codeInput, (0, Language_1.getPhrase)("wcf.acp.package.quickInstallation.code.error.invalid"));
        }
    }
    let refreshedPackageDatabase = undefined;
    async function refreshPackageDatabase() {
        let isRefreshed = false;
        try {
            refreshedPackageDatabase ??= (0, RefreshPackageDatabase_1.refreshPackageDatabase)();
            const result = await refreshedPackageDatabase;
            isRefreshed = result.ok;
            return result;
        }
        finally {
            if (!isRefreshed) {
                refreshedPackageDatabase = undefined;
            }
        }
    }
    async function prepareInstallation(data, versionNumber) {
        let refreshResult;
        try {
            AjaxStatus.show();
            refreshResult = await refreshPackageDatabase();
        }
        finally {
            AjaxStatus.hide();
        }
        if (!refreshResult.ok && refreshResult.error.param === "benchmark") {
            (0, ErrorMessage_1.showErrorMessage)(refreshResult.error.code);
            return;
        }
        refreshResult.unwrap();
        let response;
        try {
            response = (await (0, Ajax_1.dboAction)("prepareInstallation", "wcf\\data\\package\\update\\PackageUpdateAction")
                .payload({
                packages: {
                    [data.package]: "",
                },
                authData: {
                    username: data.username,
                    password: data.password,
                    saveCredentials: false,
                    isStoreCode: true,
                },
            })
                .dispatch());
        }
        catch (e) {
            if (e instanceof Error_1.StatusNotOk) {
                try {
                    const json = await e.response.clone().json();
                    if (typeof json.message === "string" && json.message.startsWith("Cannot find the package '")) {
                        codeInput.value = "";
                        (0, Util_1.innerError)(codeInput, (0, Language_1.getPhrase)("wcf.acp.package.error.incompatibleStoreProduct", { versionNumber }));
                        return;
                    }
                }
                catch {
                    throw e;
                }
            }
            throw e;
        }
        if ("queueID" in response) {
            if (response.queueID === null) {
                codeInput.value = "";
                (0, Util_1.innerError)(codeInput, (0, Language_1.getPhrase)("wcf.acp.package.error.uniqueAlreadyInstalled"));
            }
            else {
                void (0, Installation_1.startInstallation)(response.queueID);
            }
        }
        else if ("template" in response) {
            Dialog_1.default.open({
                _dialogSetup() {
                    return {
                        id: "quickInstallationError",
                        options: {
                            title: (0, Language_1.getPhrase)("wcf.global.error.title"),
                        },
                        source: null,
                    };
                },
            }, response.template);
        }
        else {
            throw new Error("Unreachable");
        }
    }
    function setup(versionNumber) {
        codeInput = document.getElementById("quickInstallationCode");
        codeInput.addEventListener("focus", () => {
            // Refresh the package database when focusing the input to hide the latency of the package
            // server querying from the user, because the refresh runs, while the user is busy with
            // pasting the StoreCode into the input.
            refreshPackageDatabase().catch(() => {
                // Errors are reported once a StoreCode has been entered, which repeats the request.
            });
        });
        codeInput.addEventListener("input", () => {
            detectCode(versionNumber);
        });
    }
});
