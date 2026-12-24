<?php

namespace wcf\system\form\builder\field;

use wcf\system\form\builder\field\validation\FormFieldValidationError;

/**
 * Implementation of a form field to enter source code.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2021 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.5
 */
final class SourceCodeFormField extends AbstractFormField implements
    IAttributeFormField,
    IAutoFocusFormField,
    ICssClassFormField,
    IImmutableFormField,
    IMaximumLengthFormField,
    IMinimumLengthFormField
{
    use TAttributeFormField;
    use TAutoFocusFormField;
    use TCssClassFormField;
    use TImmutableFormField;
    use TMaximumLengthFormField;
    use TMinimumLengthFormField;

    protected ?string $language = null;

    private int $scrollOffset = 0;

    private bool $supportCmsToolbar = false;

    /**
     * @inheritDoc
     */
    protected $templateName = 'shared_sourceCodeFormField';

    public const LANGUAGES = [
        // Mode names of CodeMirror 5, mapped to CodeMirror 6 by `@woltlab/codemirror`.
        // `haml`, `haskell-literate`, `rst` and `slim` have no counterpart and
        // fall back to plain text.
        'apl',
        'asciiarmor',
        'asn.1',
        'asterisk',
        'brainfuck',
        'clike',
        'clojure',
        'cmake',
        'cobol',
        'coffeescript',
        'commonlisp',
        'crystal',
        'css',
        'cypher',
        'd',
        'dart',
        'diff',
        'django',
        'dockerfile',
        'dtd',
        'dylan',
        'ebnf',
        'ecl',
        'eiffel',
        'elm',
        'erlang',
        'factor',
        'fcl',
        'forth',
        'fortran',
        'gas',
        'gfm',
        'gherkin',
        'go',
        'groovy',
        'haml',
        'handlebars',
        'haskell',
        'haskell-literate',
        'haxe',
        'htmlembedded',
        'htmlmixed',
        'http',
        'idl',
        'javascript',
        'jinja2',
        'jsx',
        'julia',
        'livescript',
        'lua',
        'markdown',
        'mathematica',
        'mbox',
        'mirc',
        'mllike',
        'modelica',
        'mscgen',
        'mumps',
        'nginx',
        'nsis',
        'ntriples',
        'octave',
        'oz',
        'pascal',
        'pegjs',
        'perl',
        'php',
        'pig',
        'powershell',
        'properties',
        'protobuf',
        'pug',
        'puppet',
        'python',
        'q',
        'r',
        'rpm',
        'rst',
        'ruby',
        'rust',
        'sas',
        'sass',
        'scheme',
        'shell',
        'sieve',
        'slim',
        'smalltalk',
        'smarty',
        'solr',
        'soy',
        'sparql',
        'spreadsheet',
        'sql',
        'stex',
        'stylus',
        'swift',
        'tcl',
        'textile',
        'tiddlywiki',
        'tiki',
        'toml',
        'tornado',
        'troff',
        'ttcn',
        'ttcn-cfg',
        'turtle',
        'twig',
        'vb',
        'vbscript',
        'velocity',
        'verilog',
        'vhdl',
        'vue',
        'wast',
        'webidl',
        'xml',
        'xquery',
        'yacas',
        'yaml',
        'yaml-frontmatter',
        'z80',

        // Additional languages added/supported by us.
        'smartymixed',
        'text/x-scss',
    ];

    /**
     * Returns the source code language used or `null` if no language is specified.
     *
     * By default, `null` is returned.
     */
    public function getLanguage(): ?string
    {
        return $this->language;
    }

    /**
     * Sets the source code language used or unset a previously set language if `null` is given.
     *
     * @throws  \InvalidArgumentException   if given language is unsupported
     */
    public function language(?string $language): self
    {
        if (!\in_array($language, self::LANGUAGES, true)) {
            throw new \InvalidArgumentException(
                "Unsupported language '{$language}' given for field '{$this->getId()}'."
            );
        }

        $this->language = $language;

        return $this;
    }

    #[\Override]
    public function readValue(): static
    {
        if ($this->getDocument()->hasRequestData($this->getPrefixedId())) {
            $this->value = $this->getDocument()->getRequestData($this->getPrefixedId());
        }

        $scrollOffsetId = $this->getPrefixedId() . '_scrollOffset';
        if ($this->getDocument()->hasRequestData($scrollOffsetId)) {
            $this->scrollOffset = (int)$this->getDocument()->getRequestData($scrollOffsetId);
        }

        return $this;
    }

    /**
     * Returns the scroll offset of the editor at the time the form was submitted.
     *
     * @since 6.3
     */
    public function getScrollOffset(): int
    {
        return $this->scrollOffset;
    }

    /**
     * Sets if buttons to insert media files and links to pages are shown above
     * the editor and returns this field. The inserted placeholders are only
     * supported by content that is processed by `HtmlSimpleParser`.
     *
     * @since 6.3
     */
    public function supportCmsToolbar(bool $supportCmsToolbar = true): static
    {
        $this->supportCmsToolbar = $supportCmsToolbar;

        return $this;
    }

    /**
     * Returns `true` if buttons to insert media files and links to pages are
     * shown above the editor. By default, the buttons are not shown.
     *
     * @since 6.3
     */
    public function supportsCmsToolbar(): bool
    {
        return $this->supportCmsToolbar;
    }

    #[\Override]
    public function validate(): void
    {
        if ($this->value === null || $this->value === '') {
            if ($this->isRequired()) {
                $this->addValidationError(new FormFieldValidationError('empty'));
            }
        } else {
            $this->validateMinimumLength($this->value);
            $this->validateMaximumLength($this->value);
        }

        parent::validate();
    }
}
