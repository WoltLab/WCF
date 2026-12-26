/**
 * Prepares the installation or update of packages and starts it. Prompts for the
 * authentication credentials on rejection and reports conflicting packages.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import { showErrorMessage } from "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage";
import { startInstallation } from "WoltLabSuite/Core/Acp/Component/Package/Installation";
import { Action, AuthData, preparePackages, Response } from "WoltLabSuite/Core/Api/Packages/PreparePackages";
import type { ApiResult } from "WoltLabSuite/Core/Api/Result";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import type WoltlabCoreDialogElement from "WoltLabSuite/Core/Element/woltlab-core-dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";

type Credentials = {
  authData: Omit<AuthData, "isStoreCode">;
  dialog: WoltlabCoreDialogElement;
};

type RedirectLocation = "license";

type StoreCode = {
  package: string;
  password: string;
  username: string;
};

/**
 * `aborted` includes conflicts and errors that have already been shown to the user.
 */
type Outcome =
  | {
      type: "aborted" | "nothingToDo" | "unknownPackage";
    }
  | {
      queueId: number;
      type: "queue";
    };

class AcpUiPackagePrepareInstallation {
  #pending = false;

  async start(identifier: string, version: string, redirectLocation?: RedirectLocation): Promise<void> {
    await this.startMultiple({ [identifier]: version }, redirectLocation);
  }

  /**
   * Prepares the installation of several packages in a single run and starts
   * it. `packages` maps the package identifier to the version, an empty string
   * selects the newest version. Resolves with `true` once the installation has
   * been started, or with `false` if it was aborted, rejected due to a conflict
   * or there was nothing to install.
   */
  async startMultiple(packages: Record<string, string>, redirectLocation?: RedirectLocation): Promise<boolean> {
    const outcome = await this.#prepare("install", packages);
    if (outcome.type !== "queue") {
      return false;
    }

    void startInstallation(outcome.queueId, { redirectLocation });

    return true;
  }

  /**
   * Prepares the installation of the package of a StoreCode from the official
   * package servers and starts it. The caller is responsible for reporting
   * `nothingToDo` and `unknownPackage`.
   */
  async startFromStoreCode(storeCode: StoreCode): Promise<Outcome["type"]> {
    const outcome = await this.#prepare("install", { [storeCode.package]: "" }, storeCode);
    if (outcome.type === "queue") {
      void startInstallation(outcome.queueId);
    }

    return outcome.type;
  }

  /**
   * Prepares the update of installed packages and starts it, see `startMultiple()`.
   */
  async startUpdate(packages: Record<string, string>): Promise<boolean> {
    const outcome = await this.#prepare("update", packages);
    if (outcome.type !== "queue") {
      return false;
    }

    void startInstallation(outcome.queueId, { isUpdate: true });

    return true;
  }

  async #prepare(action: Action, packages: Record<string, string>, storeCode?: StoreCode): Promise<Outcome> {
    if (this.#pending) {
      throw new Error("There is already a pending installation.");
    }

    this.#pending = true;

    const isStoreCode = storeCode !== undefined;
    let authData: AuthData | undefined = undefined;
    if (isStoreCode) {
      const { password, username } = storeCode;
      authData = { isStoreCode, password, saveCredentials: false, username };
    }

    let credentialsDialog: WoltlabCoreDialogElement | undefined = undefined;
    try {
      while (true) {
        let result: ApiResult<Response> | undefined;
        try {
          result = await preparePackages(action, packages, authData);
        } finally {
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
            showErrorMessage(result.error.code);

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
    } finally {
      this.#pending = false;
    }
  }

  /**
   * Resolves with the submitted credentials and their dialog, which stays open
   * until the caller closes it, or with `undefined` if the dialog was closed.
   */
  #promptCredentials(template: string): Promise<Credentials | undefined> {
    const dialog = dialogFactory().fromHtml(template).withoutControls();

    return new Promise((resolve) => {
      dialog.addEventListener("afterClose", () => resolve(undefined));

      // The templates for a paid upgrade or a required purchase do not offer a form.
      const submitButton = dialog.content.querySelector<HTMLButtonElement>('.formSubmit > button[data-type="submit"]');
      submitButton?.addEventListener("click", () => {
        const authData = this.#getAuthData(dialog, parseInt(submitButton.dataset.packageUpdateServerId!, 10));
        if (authData === undefined) {
          return;
        }

        submitButton.disabled = true;
        dialog.addEventListener("close", (event) => event.preventDefault());

        resolve({ authData, dialog });
      });

      dialog.show(getPhrase("wcf.acp.package.update.unauthorized"));
    });
  }

  #getAuthData(
    dialog: WoltlabCoreDialogElement,
    packageUpdateServerID: number,
  ): Omit<AuthData, "isStoreCode"> | undefined {
    const usernameInput = dialog.content.querySelector<HTMLInputElement>("#packageUpdateServerUsername")!;
    const passwordInput = dialog.content.querySelector<HTMLInputElement>("#packageUpdateServerPassword")!;
    // The option is only available to users who can edit package servers.
    const saveCredentials = dialog.content.querySelector<HTMLInputElement>("#packageUpdateServerSaveCredentials");

    DomUtil.innerError(usernameInput, false);
    DomUtil.innerError(passwordInput, false);

    const username = usernameInput.value.trim();
    if (username === "") {
      DomUtil.innerError(usernameInput, getPhrase("wcf.global.form.error.empty"));
      return undefined;
    }

    const password = passwordInput.value.trim();
    if (password === "") {
      DomUtil.innerError(passwordInput, getPhrase("wcf.global.form.error.empty"));
      return undefined;
    }

    return {
      packageUpdateServerID,
      password,
      saveCredentials: saveCredentials?.checked ?? false,
      username,
    };
  }

  #showConflict(template: string): Promise<void> {
    const dialog = dialogFactory().fromHtml(template).asAlert();

    return new Promise((resolve) => {
      dialog.addEventListener("afterClose", () => resolve());

      dialog.show(getPhrase("wcf.acp.package.update.excludedPackages"));
    });
  }
}

export = AcpUiPackagePrepareInstallation;
