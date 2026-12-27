<?php

namespace wcf\system\html\output\node;

use wcf\system\bbcode\BBCodeParser;
use wcf\system\bbcode\KeywordHighlighter;
use wcf\system\event\EventHandler;
use wcf\system\html\node\AbstractHtmlNodeProcessor;
use wcf\system\html\node\IHtmlNode;
use wcf\system\html\output\HtmlOutputProcessor;
use wcf\system\html\toc\HtmlToc;
use wcf\util\DOMUtil;
use wcf\util\StringUtil;

/**
 * Processes a HTML string and renders the final output for display.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @method      HtmlOutputProcessor     getHtmlProcessor()
 */
class HtmlOutputNodeProcessor extends AbstractHtmlNodeProcessor
{
    /**
     * @inheritDoc
     */
    protected $nodeInterface = IHtmlOutputNode::class;

    /**
     * Matches a run of one or more consecutive emojis, including keycaps, flags,
     * skin tone modifiers, tag sequences and ZWJ sequences. Pictographs with a
     * default text presentation (e.g. `©` or `™`) only qualify when they are
     * explicitly requested as an emoji through a variation selector or modifier.
     */
    private const EMOJI_PATTERN = <<<'REGEX'
        ~(
            (?:
                \p{Regional_Indicator}{2}
                | [0-9\#*]\x{FE0F}?\x{20E3}
                | (?:\p{Emoji_Presentation}|\p{Extended_Pictographic}(?=\x{FE0F}|\p{Emoji_Modifier}))
                    \x{FE0F}?\p{Emoji_Modifier}?
                    (?:[\x{E0020}-\x{E007E}]+\x{E007F})?
                    (?:\x{200D}\p{Extended_Pictographic}\x{FE0F}?\p{Emoji_Modifier}?)*
            )+
        )~ux
        REGEX;

    /**
     * Cheap pre-check for code points that are part of an emoji. The full
     * `EMOJI_PATTERN` is considerably slower and is only evaluated for text
     * that contains at least one of these code points. Covers all code points
     * with the `Extended_Pictographic` or `Emoji_Presentation` property while
     * skipping common non-emoji ranges such as currency symbols and CJK text.
     */
    private const EMOJI_CANDIDATE_PATTERN = '~[\x{A9}\x{AE}\x{203C}\x{2049}\x{20E3}\x{2122}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F000}-\x{1FFFF}]~u';

    /**
     * desired output type
     * @var string
     */
    protected $outputType = 'text/html';

    /**
     * enables keyword highlighting
     * @var bool
     */
    protected $keywordHighlighting = true;

    /**
     * @var string[]
     */
    protected $sourceBBCodes = [];

    /**
     * list of HTML tags that should have a trailing newline when converted
     * to text/plain content
     * @var string[]
     */
    public static $plainTextNewlineTags = ['br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'td', 'tr'];

    public function __construct()
    {
        $this->sourceBBCodes = BBCodeParser::getInstance()->getSourceBBCodes();
    }

    /**
     * Sets the desired output type.
     *
     * @return void
     */
    public function setOutputType(string $outputType)
    {
        $this->outputType = $outputType;
    }

    /**
     * Returns the current output type.
     *
     * @return string
     */
    public function getOutputType()
    {
        return $this->outputType;
    }

    #[\Override]
    public function process()
    {
        EventHandler::getInstance()->fireAction($this, 'beforeProcess');

        $this->removeTextFormatting();

        $this->highlightKeywords();

        if ($this->outputType === 'text/html') {
            $this->wrapEmojis();
        }

        $this->invokeHtmlNode(new HtmlOutputNodeWoltlabMetacode());

        if (\MODULE_URL_UNFURLING !== 0) {
            $this->invokeHtmlNode(new HtmlOutputUnfurlUrlNode());
        }

        new HtmlOutputNodeNormalizer()->normalize($this->getDocument());

        // dynamic node handlers
        $this->invokeNodeHandlers('wcf\system\html\output\node\HtmlOutputNode', ['woltlab-metacode']);

        if ($this->outputType !== 'text/html') {
            // convert `<p>...</p>` into `...<br><br>`
            foreach (DOMUtil::getElements($this->getDocument(), 'p') as $paragraph) {
                $isLastNode = true;
                $sibling = $paragraph;
                while ($sibling = $sibling->nextSibling) {
                    if ($sibling->nodeType === \XML_ELEMENT_NODE) {
                        if ($sibling->nodeName !== 'br') {
                            $isLastNode = false;
                            break;
                        }
                    } elseif ($sibling->nodeType === \XML_TEXT_NODE) {
                        if (StringUtil::trim($sibling->textContent) !== '') {
                            $isLastNode = false;
                            break;
                        }
                    }
                }

                if (!$isLastNode) {
                    // Add an extra `<br>` unless the paragraph already contains a `<br>`.
                    if ($paragraph->childNodes->length !== 1 || $paragraph->childNodes->item(0)->nodeName !== 'br') {
                        $br = $this->getDocument()->createElement('br');
                        $paragraph->appendChild($br);
                    }

                    $br = $this->getDocument()->createElement('br');
                    $paragraph->appendChild($br);
                }

                DOMUtil::removeNode($paragraph, true);
            }
            // Add a whitespace before and after each `<wcfNode-*>`.
            // This is necessary to avoid concatenation with neighbouring text.
            foreach (DOMUtil::getElements($this->getDocument(), '*') as $childNode) {
                if (!\str_starts_with($childNode->nodeName, 'wcfNode-')) {
                    continue;
                }

                $childNode->parentNode->insertBefore(
                    $this->getDocument()->createTextNode(" "),
                    $childNode
                );
                $childNode->parentNode->insertBefore(
                    $this->getDocument()->createTextNode(" "),
                    $childNode->nextSibling
                );
            }

            if ($this->outputType === 'text/plain') {
                // remove all `\n` first
                $nodes = [];
                /** @var \DOMText $node */
                foreach ($this->getXPath()->query('//text()') as $node) {
                    if (\strpos($node->textContent, "\n") !== false) {
                        $nodes[] = $node;
                    }
                }
                foreach ($nodes as $node) {
                    $textNode = $this->getDocument()->createTextNode(\preg_replace('~\r?\n~', '', $node->textContent));
                    $node->parentNode->insertBefore($textNode, $node);
                    $node->parentNode->removeChild($node);
                }

                // insert a trailing newline for certain elements, such as `<br>` or `<li>`
                foreach (self::$plainTextNewlineTags as $tagName) {
                    foreach (DOMUtil::getElements($this->getDocument(), $tagName) as $element) {
                        $newline = $this->getDocument()->createTextNode("\n");
                        $element->parentNode->insertBefore($newline, $element->nextSibling);
                        DOMUtil::removeNode($element, true);
                    }
                }

                // remove all other elements
                foreach (DOMUtil::getElements($this->getDocument(), '*') as $element) {
                    DOMUtil::removeNode($element, true);
                }
            }
        }
    }

    #[\Override]
    public function getHtml()
    {
        $toc = '';
        if (\MESSAGE_ENABLE_TOC !== 0 && $this->getHtmlProcessor()->enableToc && $this->outputType === 'text/html') {
            $context = $this->getHtmlProcessor()->getContext();
            $idPrefix = \substr(\sha1($context['objectType'] . '-' . $context['objectID']), 0, 8);

            $toc = HtmlToc::forMessage($this->getDocument(), $idPrefix);
        }

        $html = $toc . parent::getHtml();

        if ($this->outputType === 'text/plain') {
            $html = StringUtil::trim($html);
            $html = StringUtil::decodeHTML($html);
        }

        return $html;
    }

    /**
     * Enables the keyword highlighting.
     *
     * @return void
     */
    public function enableKeywordHighlighting(bool $enable = true)
    {
        $this->keywordHighlighting = $enable;
    }

    /**
     * Executes the keyword highlighting.
     *
     * @return void
     */
    protected function highlightKeywords()
    {
        if (!$this->keywordHighlighting) {
            return;
        }
        if (\count(KeywordHighlighter::getInstance()->getKeywords()) === 0) {
            return;
        }
        $keywordPattern = '(' . \implode('|', KeywordHighlighter::getInstance()->getKeywords()) . ')';

        $nodes = [];
        foreach ($this->getXPath()->query('//text()') as $node) {
            \assert($node instanceof \DOMText);
            $value = StringUtil::trim($node->textContent);
            if (empty($value)) {
                // skip empty nodes
                continue;
            }

            // check if node is within a code element or link
            if ($this->hasCodeParent($node)) {
                continue;
            }

            $nodes[] = $node;
        }
        foreach ($nodes as $node) {
            $split = \preg_split('+' . $keywordPattern . '+i', $node->textContent, -1, \PREG_SPLIT_DELIM_CAPTURE);
            $count = \count($split);
            if ($count === 1) {
                continue;
            }

            for ($i = 0; $i < $count; $i++) {
                // text
                if ($i % 2 === 0) {
                    $node->parentNode->insertBefore($node->ownerDocument->createTextNode($split[$i]), $node);
                } // match
                else {
                    /** @var \DOMElement $element */
                    $element = $node->ownerDocument->createElement('span');
                    $element->setAttribute('class', 'highlight');
                    $element->appendChild($node->ownerDocument->createTextNode($split[$i]));
                    $node->parentNode->insertBefore($element, $node);
                }
            }

            DOMUtil::removeNode($node);
        }
    }

    /**
     * Wraps emojis in a `<span class="emoji">` to render them at a larger size
     * than the surrounding text.
     */
    protected function wrapEmojis(): void
    {
        // Checking the entire text at once avoids visiting every text node.
        if (\preg_match(self::EMOJI_CANDIDATE_PATTERN, $this->getDocument()->textContent) !== 1) {
            return;
        }

        $nodes = [];
        foreach ($this->getXPath()->query('//text()') as $node) {
            \assert($node instanceof \DOMText);
            $text = $node->textContent;
            if (\preg_match(self::EMOJI_CANDIDATE_PATTERN, $text) !== 1) {
                continue;
            }

            if (\preg_match(self::EMOJI_PATTERN, $text) !== 1) {
                continue;
            }

            if ($this->hasCodeParent($node)) {
                continue;
            }

            $nodes[] = $node;
        }

        foreach ($nodes as $node) {
            $split = \preg_split(self::EMOJI_PATTERN, $node->textContent, -1, \PREG_SPLIT_DELIM_CAPTURE);
            foreach ($split as $i => $value) {
                if ($value === '') {
                    continue;
                }

                if ($i % 2 === 0) {
                    $node->parentNode->insertBefore($node->ownerDocument->createTextNode($value), $node);
                } else {
                    $node->parentNode->insertBefore(self::createEmojiElement($node->ownerDocument, $value), $node);
                }
            }

            DOMUtil::removeNode($node);
        }
    }

    /**
     * Creates the element that is used to render one or more emojis.
     */
    public static function createEmojiElement(\DOMDocument $document, string $emoji): \DOMElement
    {
        $element = $document->createElement('span');
        $element->setAttribute('class', 'emoji');
        $element->appendChild($document->createTextNode($emoji));

        return $element;
    }

    /**
     * Returns true if text node is inside a code element, suppressing any
     * auto-detection of content.
     *
     * @param \DOMText $text text node
     * @return      bool         true if text node is inside a code element
     */
    protected function hasCodeParent(\DOMText $text)
    {
        $parent = $text;
        while ($parent = $parent->parentNode) {
            $nodeName = $parent->nodeName;
            if ($nodeName === 'code' || $nodeName === 'kbd' || $nodeName === 'pre') {
                return true;
            } elseif (
                $nodeName === 'woltlab-metacode'
                && $parent instanceof \DOMElement
                && \in_array($parent->getAttribute('data-name'), $this->sourceBBCodes, true)
            ) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    protected function invokeHtmlNode(IHtmlNode $htmlNode)
    {
        /** @var IHtmlOutputNode $htmlNode */
        $htmlNode->setOutputType($this->outputType);

        parent::invokeHtmlNode($htmlNode);
    }

    protected function removeTextFormatting(): void
    {
        if (\FORMATTING_REMOVE_COLOR === 0 && \FORMATTING_REMOVE_FONT === 0 && \FORMATTING_REMOVE_SIZE === 0) {
            return;
        }

        foreach (DOMUtil::getElements($this->getDocument(), '*') as $element) {
            if (!$element->hasAttribute("style")) {
                continue;
            }

            $style = $element->getAttribute("style");
            $values = \array_map(
                static fn(string $value) => StringUtil::trim($value),
                \explode(";", $style)
            );

            $values = \array_filter($values, static function (string $value) {
                [$keyword] = \explode(":", $value, 2);

                switch (StringUtil::trim($keyword)) {
                    case "color":
                        return \FORMATTING_REMOVE_COLOR === 0;

                    case "font-family":
                        return \FORMATTING_REMOVE_FONT === 0;

                    case "font-size":
                        return \FORMATTING_REMOVE_SIZE === 0;
                }

                return true;
            });

            $style = \implode(";", $values);
            if ($style !== "") {
                $element->setAttribute("style", $style);
                continue;
            }

            if ($element->tagName === "span") {
                $parent = $element->parentNode;
                while ($element->hasChildNodes()) {
                    $parent->insertBefore($element->childNodes->item(0), $element);
                }
                $element->remove();
            } else {
                $element->removeAttribute("style");
            }
        }
    }
}
