/**
 * Initiates a package installation based on the StoreCode provided in the
 * package installation screen.
 *
 * @author Alexander Ebert
 * @copyright 2001-2022 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import { dboAction } from "../../../Ajax";
import * as AjaxStatus from "../../../Ajax/Status";
import { isPlainObject } from "../../../Core";
import { getPhrase } from "WoltLabSuite/Core/Language";
import { innerError } from "../../../Dom/Util";
import UiDialog from "../../../Ui/Dialog";
import { StatusNotOk } from "WoltLabSuite/Core/Ajax/Error";
import { showErrorMessage } from "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage";
import { startInstallation } from "WoltLabSuite/Core/Acp/Component/Package/Installation";
import { refreshPackageDatabase as apiRefreshPackageDatabase } from "WoltLabSuite/Core/Api/Packages/RefreshPackageDatabase";
import type { ApiResult } from "WoltLabSuite/Core/Api/Result";

let codeInput: HTMLInputElement;

type InstallationCode = {
  package: string;
  password: string;
  username: string;
};

type Response =
  | {
      queueID: number | null;
      type: "queue";
    }
  | {
      template: string;
      type: string;
    };

function detectCode(versionNumber: string): void {
  const value = codeInput.value.trim();
  if (value === "") {
    innerError(codeInput, false);
    return;
  }

  let isValid = false;
  if (value.startsWith("WoltLab_StoreCode_Do_Not_Share_")) {
    const decodedValue = window.atob(value.replace(/^WoltLab_StoreCode_Do_Not_Share_/, ""));

    let maybeJson: unknown;
    try {
      maybeJson = JSON.parse(decodedValue);
    } catch {
      // Skip invalid values.
    }

    if (isPlainObject(maybeJson)) {
      const json = maybeJson as InstallationCode;
      if (json.package && json.password && json.username) {
        isValid = true;

        void prepareInstallation(json, versionNumber);
      }
    }
  }

  if (isValid) {
    innerError(codeInput, false);
  } else {
    innerError(codeInput, getPhrase("wcf.acp.package.quickInstallation.code.error.invalid"));
  }
}

let refreshedPackageDatabase: Promise<ApiResult<[]>> | undefined = undefined;
async function refreshPackageDatabase(): Promise<ApiResult<[]>> {
  let isRefreshed = false;
  try {
    refreshedPackageDatabase ??= apiRefreshPackageDatabase();

    const result = await refreshedPackageDatabase;
    isRefreshed = result.ok;

    return result;
  } finally {
    if (!isRefreshed) {
      refreshedPackageDatabase = undefined;
    }
  }
}

async function prepareInstallation(data: InstallationCode, versionNumber: string): Promise<void> {
  let refreshResult: ApiResult<[]>;
  try {
    AjaxStatus.show();
    refreshResult = await refreshPackageDatabase();
  } finally {
    AjaxStatus.hide();
  }

  if (!refreshResult.ok && refreshResult.error.param === "benchmark") {
    showErrorMessage(refreshResult.error.code);
    return;
  }

  refreshResult.unwrap();

  let response: Response;
  try {
    response = (await dboAction("prepareInstallation", "wcf\\data\\package\\update\\PackageUpdateAction")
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
      .dispatch()) as Response;
  } catch (e) {
    if (e instanceof StatusNotOk) {
      try {
        const json = await e.response.clone().json();
        if (typeof json.message === "string" && json.message.startsWith("Cannot find the package '")) {
          codeInput.value = "";
          innerError(codeInput, getPhrase("wcf.acp.package.error.incompatibleStoreProduct", { versionNumber }));

          return;
        }
      } catch {
        throw e;
      }
    }

    throw e;
  }

  if ("queueID" in response) {
    if (response.queueID === null) {
      codeInput.value = "";

      innerError(codeInput, getPhrase("wcf.acp.package.error.uniqueAlreadyInstalled"));
    } else {
      void startInstallation(response.queueID);
    }
  } else if ("template" in response) {
    UiDialog.open(
      {
        _dialogSetup() {
          return {
            id: "quickInstallationError",
            options: {
              title: getPhrase("wcf.global.error.title"),
            },
            source: null,
          };
        },
      },
      response.template,
    );
  } else {
    throw new Error("Unreachable");
  }
}

export function setup(versionNumber: string): void {
  codeInput = document.getElementById("quickInstallationCode") as HTMLInputElement;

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
