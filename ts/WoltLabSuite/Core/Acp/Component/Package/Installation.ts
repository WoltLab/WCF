/**
 * Processes the installation, update or uninstallation of packages step by step.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { resolveSuggestedPackages } from "WoltLabSuite/Core/Api/Packages/Suggestions/ResolveSuggestedPackages";
import { confirmationFactory } from "WoltLabSuite/Core/Component/Confirmation";
import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import type WoltlabCoreDialogElement from "WoltLabSuite/Core/Element/woltlab-core-dialog";
import { wheneverFirstSeen } from "WoltLabSuite/Core/Helper/Selector";
import { getPhrase } from "WoltLabSuite/Core/Language";

type ActionName = "DevtoolsInstallPackage" | "InstallPackage" | "UninstallPackage";

type Response = {
  currentAction?: string;
  innerTemplate?: string;
  node?: string;
  packageID?: number;
  progress?: number;
  queueID?: number | null;
  redirectLocation?: string;
  step: "install" | "rollback" | "success" | "suggestedPackages" | "uninstall";
  success?: Response;
  suggestedPackages?: SuggestedPackages;
  template?: string;
};

type SuggestedPackages = {
  packageIDs: number[];
  suggestions: string[];
};

type Parameters = Record<string, number | string>;

type InstallationOptions = {
  allowRollback: boolean;
  isUpdate: boolean;
  redirectLocation: "license";
};

declare global {
  interface Window {
    // Used internally for automation purposes.
    _trackPackageStep?: (actionName: ActionName, data: Response) => void;
  }
}

const controllers: Record<ActionName, string> = {
  DevtoolsInstallPackage: "devtools-install-package",
  InstallPackage: "install-package",
  UninstallPackage: "uninstall-package",
};

class PackageInstallation {
  readonly #actionName: ActionName;
  readonly #additionalParameters: Parameters;
  readonly #allowRollback: boolean;
  #dialog?: WoltlabCoreDialogElement;
  #queueId = 0;
  readonly #returnToCurrentPage: boolean;
  readonly #title: string;

  constructor(
    actionName: ActionName,
    title: string,
    allowRollback: boolean,
    additionalParameters: Parameters,
    returnToCurrentPage = false,
  ) {
    this.#actionName = actionName;
    this.#additionalParameters = additionalParameters;
    this.#allowRollback = allowRollback;
    this.#returnToCurrentPage = returnToCurrentPage;
    this.#title = title;
  }

  async start(parameters: Parameters): Promise<void> {
    await this.#run({ ...parameters, step: "prepare" });
  }

  async #run(parameters: Parameters, formData?: FormData): Promise<void> {
    let nextParameters: Parameters | undefined = parameters;
    while (nextParameters !== undefined) {
      const response = await this.#request(nextParameters, formData);
      if (response === undefined) {
        return;
      }

      formData = undefined;
      nextParameters = this.#handleResponse(response);
    }
  }

  async #request(parameters: Parameters, formData?: FormData): Promise<Response | undefined> {
    const query = new URLSearchParams(
      Object.entries(parameters).map(([key, value]) => [key, value.toString()]),
    ).toString();

    // The controller name must not be encoded, which `URL.searchParams` would do.
    const request = prepareRequest(`${window.WSC_API_URL}index.php?${controllers[this.#actionName]}/&${query}`).post(
      formData,
    );

    // The dialog shows the progress once it is open.
    if (this.#dialog !== undefined) {
      request.disableLoadingIndicator();
    }

    try {
      return (await request.fetchAsJson()) as Response | undefined;
    } catch (error) {
      this.#failure();

      throw error;
    }
  }

  #handleResponse(data: Response, suggestedPackagesTemplate = ""): Parameters | undefined {
    if (typeof window._trackPackageStep === "function") {
      window._trackPackageStep(this.#actionName, data);
    }

    const dialog = this.#getDialog(data);
    this.#setIcon("spinner");

    if (data.step === "rollback") {
      dialog.close();

      void startUninstallation(data.packageID!);

      return undefined;
    }

    if (data.queueID) {
      this.#queueId = data.queueID;
    }

    const progress = dialog.content.querySelector<HTMLProgressElement>("#packageInstallationProgress")!;
    if (data.progress !== undefined) {
      progress.value = data.progress;
      progress.textContent = `${data.progress}%`;
      dialog.content.querySelector("#packageInstallationProgressLabel")!.textContent = `${data.progress}%`;
    }

    if (data.currentAction) {
      dialog.content.querySelector("#packageInstallationAction")!.innerHTML = data.currentAction;
    }

    if (data.step === "suggestedPackages") {
      this.#clearInnerContent();

      void this.#resolveSuggestedPackages(data.suggestedPackages!, data.success!);

      return undefined;
    }

    if (data.step === "success") {
      this.#showSuccess(data, suggestedPackagesTemplate);

      return undefined;
    }

    if (data.innerTemplate !== undefined) {
      this.#showForm(data.innerTemplate, data.step, data.node!);

      return undefined;
    }

    this.#clearInnerContent();

    if (data.node) {
      return this.#getStepParameters(data.step, data.node);
    }

    return undefined;
  }

  #getDialog(data: Response): WoltlabCoreDialogElement {
    if (this.#dialog === undefined) {
      this.#dialog = dialogFactory().fromHtml(data.template!).withoutControls();

      // The installation cannot be interrupted, the role suppresses the close button.
      this.#dialog.dialog.setAttribute("role", "alertdialog");
      this.#dialog.addEventListener("close", (event) => {
        event.preventDefault();
      });

      this.#dialog.show(getPhrase(this.#title));
    }

    return this.#dialog;
  }

  #showForm(html: string, step: string, node: string): void {
    const content = this.#getInnerContent();
    content.innerHTML = html;

    const submit = () => {
      button.disabled = true;
      this.#setIcon("spinner");

      void this.#run(this.#getStepParameters(step, node), this.#getFormData(content));
    };

    content.querySelectorAll("input").forEach((input) => {
      input.addEventListener("keyup", (event) => {
        if (event.key === "Enter" && !button.disabled) {
          submit();
        }
      });
    });

    this.#dialog!.content.querySelector("#packageInstallationProgress")!.removeAttribute("value");
    this.#setIcon("question");

    const button = this.#appendButton(getPhrase("wcf.global.button.next"), () => submit());
    this.#showInnerContent();
  }

  #showSuccess(data: Response, suggestedPackagesTemplate: string): void {
    this.#setIcon("check");

    if (suggestedPackagesTemplate !== "") {
      this.#showSuggestedPackages(suggestedPackagesTemplate, data.redirectLocation!);

      return;
    }

    this.#clearInnerContent();
    const button = this.#appendButton(getPhrase("wcf.global.button.next"), () => {
      if (this.#returnToCurrentPage) {
        // The grid view keeps its pagination, sorting and filters in the URL.
        window.location.reload();
      } else {
        window.location.href = data.redirectLocation!;
      }
    });
    this.#showInnerContent();
    button.focus();
  }

  /**
   * Looks up the suggested packages that can be installed and completes the
   * process afterwards. Failures are tolerated on purpose, the installation
   * has finished and the dialog then shows the "Next" button instead.
   */
  async #resolveSuggestedPackages(suggestedPackages: SuggestedPackages, success: Response): Promise<void> {
    let template: string;
    try {
      const result = await resolveSuggestedPackages(suggestedPackages.packageIDs, suggestedPackages.suggestions);
      template = result.ok ? result.value.template : "";
    } catch {
      template = "";
    }

    this.#handleResponse(success, template);
  }

  #showSuggestedPackages(template: string, redirectLocation: string): void {
    const content = this.#getInnerContent();
    content.innerHTML = template;

    const checkboxes = Array.from(content.querySelectorAll<HTMLInputElement>('input[type="checkbox"]'));
    const submitButton = content.querySelector<HTMLButtonElement>('.formSubmit button[data-type="submit"]')!;
    const skipButton = content.querySelector<HTMLButtonElement>('.formSubmit button[data-type="skip"]')!;

    const updateControls = (pending: boolean) => {
      checkboxes.forEach((checkbox) => {
        checkbox.disabled = pending;
      });
      skipButton.disabled = pending;
      submitButton.disabled = pending || !checkboxes.some((checkbox) => checkbox.checked);
    };

    checkboxes.forEach((checkbox) => {
      checkbox.addEventListener("change", () => updateControls(false));
    });

    skipButton.addEventListener("click", () => {
      updateControls(true);

      window.location.href = redirectLocation;
    });

    submitButton.addEventListener("click", () => {
      const packages: Record<string, string> = {};
      checkboxes.forEach((checkbox) => {
        if (checkbox.checked) {
          packages[checkbox.value] = checkbox.dataset.packageVersion!;
        }
      });

      updateControls(true);

      void this.#installSuggestedPackages(packages, () => updateControls(false));
    });

    this.#showInnerContent();
    skipButton.focus();
  }

  async #installSuggestedPackages(packages: Record<string, string>, restore: () => void): Promise<void> {
    let started = false;
    try {
      const { default: PrepareInstallation } = await import("WoltLabSuite/Core/Acp/Ui/Package/PrepareInstallation");
      const redirectLocation = this.#additionalParameters.redirectLocation === "license" ? "license" : undefined;

      started = await new PrepareInstallation().startMultiple(packages, redirectLocation);
    } finally {
      if (started) {
        this.#dialog!.close();
      } else {
        restore();
      }
    }
  }

  #getFormData(content: HTMLElement): FormData {
    const formData = new FormData();
    content.querySelectorAll("input").forEach((input) => {
      if ((input.type !== "checkbox" && input.type !== "radio") || input.checked) {
        formData.append(input.name, input.value);
      }
    });

    return formData;
  }

  #failure(): void {
    if (this.#dialog === undefined) {
      return;
    }

    this.#dialog.content.querySelector("#packageInstallationProgress")!.removeAttribute("value");
    this.#setIcon("xmark");

    if (!this.#allowRollback) {
      return;
    }

    this.#clearInnerContent();
    this.#appendButton(getPhrase("wcf.acp.package.installation.rollback"), () => {
      this.#setIcon("spinner");

      void this.#run(this.#getStepParameters("rollback"));
    });
    this.#showInnerContent();
  }

  #getStepParameters(step: string, node?: string): Parameters {
    const parameters: Parameters = {
      ...this.#additionalParameters,
      queueID: this.#queueId,
      step,
    };
    if (node !== undefined) {
      parameters.node = node;
    }

    return parameters;
  }

  #appendButton(label: string, callback: () => void): HTMLButtonElement {
    const button = document.createElement("button");
    button.type = "button";
    button.classList.add("button", "buttonPrimary");
    button.textContent = label;
    button.addEventListener("click", () => {
      button.disabled = true;

      callback();
    });

    const formSubmit = document.createElement("div");
    formSubmit.classList.add("formSubmit");
    formSubmit.append(button);

    this.#getInnerContent().append(formSubmit);

    return button;
  }

  #getInnerContent(): HTMLElement {
    return this.#dialog!.content.querySelector("#packageInstallationInnerContent")!;
  }

  #clearInnerContent(): void {
    this.#dialog!.content.querySelector<HTMLElement>("#packageInstallationInnerContentContainer")!.hidden = true;
    this.#getInnerContent().innerHTML = "";
  }

  #showInnerContent(): void {
    this.#dialog!.content.querySelector<HTMLElement>("#packageInstallationInnerContentContainer")!.hidden = false;
  }

  #setIcon(name: string): void {
    this.#dialog?.content.querySelector<FaIcon>(".jsPackageInstallationStatus fa-icon")?.setIcon(name);
  }
}

/**
 * Installs or updates the packages of the queue.
 */
export async function startInstallation(queueId: number, options: Partial<InstallationOptions> = {}): Promise<void> {
  const additionalParameters: Parameters = {};
  if (options.redirectLocation !== undefined) {
    additionalParameters.redirectLocation = options.redirectLocation;
  }

  const installation = new PackageInstallation(
    "InstallPackage",
    options.isUpdate ? "wcf.acp.package.update.title" : "wcf.acp.package.install.title",
    options.allowRollback === true,
    additionalParameters,
  );

  await installation.start({ ...additionalParameters, queueID: queueId });
}

/**
 * Installs a devtools project as a package.
 */
export async function startDevtoolsInstallation(queueId: number, projectId: number): Promise<void> {
  const additionalParameters: Parameters = { projectID: projectId };
  const installation = new PackageInstallation(
    "DevtoolsInstallPackage",
    "wcf.acp.package.install.title",
    false,
    additionalParameters,
  );

  await installation.start({ ...additionalParameters, queueID: queueId });
}

/**
 * Uninstalls the package.
 */
export async function startUninstallation(packageId: number, returnToCurrentPage = false): Promise<void> {
  const uninstallation = new PackageInstallation(
    "UninstallPackage",
    "wcf.acp.package.uninstallation.title",
    false,
    {},
    returnToCurrentPage,
  );

  await uninstallation.start({ packageID: packageId });
}

/**
 * Handles the buttons on the confirmation page of a package installation.
 */
export function setupConfirmation(
  queueId: number,
  cancelEndpoint: string,
  options: Pick<InstallationOptions, "allowRollback" | "isUpdate">,
): void {
  const submitButton = document.getElementById("submitButton") as HTMLInputElement | null;
  submitButton?.addEventListener("click", () => {
    submitButton.disabled = true;

    void startInstallation(queueId, options);
  });

  const backButton = document.getElementById("backButton") as HTMLInputElement;
  backButton.addEventListener("click", () => {
    backButton.disabled = true;

    void prepareRequest(cancelEndpoint)
      .post()
      .fetchAsJson()
      .then((response) => {
        window.location.href = (response as { redirectUrl: string }).redirectUrl;
      });
  });
}

/**
 * Handles the buttons to uninstall a package.
 */
export function setupUninstallButtons(
  options: { returnToCurrentPage: boolean } = { returnToCurrentPage: false },
): void {
  wheneverFirstSeen(".jsUninstallButton", (button: HTMLButtonElement) => {
    button.addEventListener("click", () => {
      // The message is a phrase that contains HTML.
      const message = new DOMParser().parseFromString(button.dataset.confirmMessage!, "text/html");

      void confirmationFactory()
        .custom(message.body.textContent)
        .withoutMessage()
        .then((result) => {
          if (result) {
            void startUninstallation(parseInt(button.dataset.objectId!, 10), options.returnToCurrentPage);
          }
        });
    });
  });
}
