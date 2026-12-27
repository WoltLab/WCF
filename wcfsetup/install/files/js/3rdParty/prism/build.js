const fs = require("fs");
const path = require("path");

const meta = JSON.parse(fs.readFileSync("./components.json"));

fs.readdirSync("components").forEach(function (component) {
	component = path.basename(component, ".js").replace(/^prism-/, "");
	const filename = `components/prism-${component}.js`;
	const contents = fs.readFileSync(filename, { encoding: "utf8" });
	if (/^define/.test(contents)) {
		console.log(`Skipping ${component}`);
		return;
	}
	let requirements = meta.languages[component].require || [];
	if (typeof requirements === "string") requirements = [requirements];
	let peerDependencies = meta.languages[component].peerDependencies || [];
	if (typeof peerDependencies === "string") peerDependencies = [peerDependencies];
	requirements = requirements.concat(peerDependencies).map((item) => `prism/components/prism-${item}`);

	const header = `define(${JSON.stringify(["prism/prism"].concat(requirements))}, function () {\n`;
	const footer = `\nreturn Prism; })`;
	fs.writeFileSync(filename, `${header}${contents}${footer}`, "utf8");
});

const languages = Object.entries(meta.languages).reduce(function (acc, [key, value]) {
	if (key === "meta") return acc;

	acc[key] = {
		title: value.title,
		file: key,
	};
	if (value.alias && value.alias.forEach != null && value.aliasTitles) {
		value.alias.forEach(function (alias) {
			if (!value.aliasTitles[alias]) return;
			acc[alias] = {
				title: value.aliasTitles[alias],
				file: key,
			};
		});
	}
	return acc;
}, {});

{
	const contents = `/**
 * Exposes information about the available Prism languages.
 *
 * @author Tim Duesterhus
 * @copyright 2001-2023 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @woltlabExcludeBundle tiny
 */

export interface LanguageData {
  title: string;
  file: string;
}
export type LanguageIdentifier = string;
export type PrismMeta = Record<LanguageIdentifier, LanguageData>;
// prettier-ignore
const metadata: PrismMeta = ${JSON.stringify(languages)};
export default metadata;
`;
	fs.writeFileSync("../../../../../../ts/WoltLabSuite/Core/prism-meta.ts", contents, "utf8");
}

{
	const quote = (value) => `'${value.replace(/[\\']/g, "\\$&")}'`;
	const contents = `<?php

return [
${Object.entries(languages)
	.map(([key, { title, file }]) => `    ${quote(key)} => ['title' => ${quote(title)}, 'file' => ${quote(file)}],`)
	.join("\n")}
];
`;
	fs.writeFileSync("../../../lib/system/bbcode/prism-metadata.php", contents, "utf8");
}
