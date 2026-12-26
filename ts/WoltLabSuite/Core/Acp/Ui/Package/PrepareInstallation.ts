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
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import type WoltlabCoreDialogElement from "WoltLabSuite/Core/Element/woltlab-core-dialog";
import { getPhrase } from "WoltLabSuite/Core/Language";

type Credentials = {
  authData: AuthData;
  dialog: WoltlabCoreDialogElement;
};

type RedirectLocation = "license";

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
    const queueId = await this.#prepare("install", packages);
    if (queueId === undefined) {
      return false;
    }

    void startInstallation(queueId, { redirectLocation });

    return true;
  }

  /**
   * Prepares the update of installed packages and starts it, see `startMultiple()`.
   */
  async startUpdate(packages: Record<string, string>): Promise<boolean> {
    const queueId = await this.#prepare("update", packages);
    if (queueId === undefined) {
      return false;
    }

    void startInstallation(queueId, { isUpdate: true });

    return true;
  }

  /**
   * Resolves with the ID of the queue or with `undefined` if there is nothing
   * to be started.
   */
  async #prepare(action: Action, packages: Record<string, string>): Promise<number | undefined> {
    if (this.#pending) {
      throw new Error("There is already a pending installation.");
    }

    this.#pending = true;

    let authData: AuthData | undefined = undefined;
    let credentialsDialog: WoltlabCoreDialogElement | undefined = undefined;
    try {
      while (true) {
        let response: Response | undefined;
        try {
          response = await this.#request(action, packages, authData);
        } finally {
          credentialsDialog?.close();
          credentialsDialog = undefined;
        }

        if (response === undefined) {
          return undefined;
        }

        switch (response.type) {
          case "authorizationRequired": {
            const credentials = await this.#promptCredentials(response.template);
            if (credentials === undefined) {
              return undefined;
            }

            authData = credentials.authData;
            credentialsDialog = credentials.dialog;
            break;
          }

          case "conflict":
            await this.#showConflict(response.template);
            return undefined;

          case "queue":
            return response.queueID ?? undefined;

          default:
            throw new Error("Unexpected response type");
        }
      }
    } finally {
      this.#pending = false;
    }
  }

  /**
   * Resolves with `undefined` if the request was aborted by leaving the page or
   * failed with an error that has been shown to the user.
   */
  async #request(
    action: Action,
    packages: Record<string, string>,
    authData: AuthData | undefined,
  ): Promise<Response | undefined> {
    const result = await preparePackages(action, packages, authData);
    if (result === undefined) {
      return undefined;
    }

    if (!result.ok && (result.error.param === "unknownPackage" || result.error.param === "preparation")) {
      showErrorMessage(result.error.code);

      return undefined;
    }

    return result.unwrap();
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

  #getAuthData(dialog: WoltlabCoreDialogElement, packageUpdateServerID: number): AuthData | undefined {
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
