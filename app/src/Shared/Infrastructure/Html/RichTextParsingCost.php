<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Html;

/**
 * Estimates, in one pass over the text and without parsing it, how much memory the HTML parser needs for the
 * elements it creates again, together with their sanitized HTML. The estimate is never lower than the real cost.
 * Elements created once per tag are not counted: the length limit of the texts bounds them.
 *
 * By the HTML standard, a formatting element (b, font, a…) that is still open when an enclosing element ends is
 * created again before the next text ("reconstruct the active formatting elements"). Hundreds of such tags with
 * different attributes followed by hundreds of paragraphs make the parser create hundreds of thousands of elements
 * and run out of memory before the sanitizer gets the tree (T-031).
 *
 * The pass follows the tokenizer exactly and the tree builder only where that is cheap; elsewhere it assumes the
 * worst case:
 * - a formatting element stays in the list of active formatting elements until a tag that certainly removes it;
 * - at most three identical elements stay in the list (the "Noah's Ark" clause);
 * - after each token that can pop elements off the stack, every element of the list is created once more by the
 *   next token that reconstructs the list: text or a start tag other than a block, list item, table part, form
 *   or an element of the head;
 * - an adoption agency run clones every element of the list once, and the formatting element once per special
 *   element opened after it, up to eight times.
 */
final class RichTextParsingCost
{
    /** Memory of one created element and of each of its attributes, with a margin over the measured 0.7 KB and 0.2 KB. */
    private const int ELEMENT_COST = 1024;
    private const int ATTRIBUTE_COST = 256;

    /**
     * Each byte of a tag takes 2.3 bytes in the parser, and the sanitizer writes up to 5 bytes for it:
     * "@" becomes "&#64;".
     */
    private const int TAG_BYTE_COST = 8;

    private const int IDENTICAL_ELEMENTS_KEPT = 3;
    private const int ADOPTION_AGENCY_ITERATIONS = 8;

    /** A formatting tag inside a comment or an attribute is weighed by its own length when it ends within this many bytes. */
    private const int HIDDEN_TAG_LOOKAHEAD = 1024;

    /**
     * A start or end tag as the tokenizer reads it: the tag ends at the first ">" outside a quoted attribute value.
     * No match means that the text ends inside the tag, and the tokenizer emits nothing more.
     */
    private const string TAG = '~\G</?+([a-zA-Z][^\t\n\f />]*+)(?:[\t\n\f /]++|(?>[^\t\n\f />][^\t\n\f />=]*+)(?>[\t\n\f ]*+=[\t\n\f ]*+(?>"[^"]*+"|\'[^\']*+\'|[^\t\n\f >"\'][^\t\n\f >]*+|(?=>))|(?![\t\n\f ]*+=)))*+>~';

    private const string FORMATTING_TAG = '~\G<(/?)(a|b|big|code|em|font|i|nobr|s|small|strike|strong|tt|u)(?=[\t\n\f />])~i';

    private const array FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];

    /** Formatting start tags that run the adoption agency algorithm for an open element of the same name. */
    private const array ADOPTING = ['a', 'nobr'];

    /** In the body they pop elements only to close an open paragraph. */
    private const array CLOSING_PARAGRAPH = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset',
        'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p', 'search', 'section',
        'summary', 'ul', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'listing', 'hr',
    ];

    private const array INSERTING_MARKER = ['td', 'th', 'caption', 'applet', 'object', 'marquee', 'template'];

    /** Start tags that may also open implied special parents (tbody, tr, colgroup) or, in old parsers, a form. */
    private const array OPENING_SEVERAL = ['caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'isindex'];

    /** Void elements that the body inserts and pops right away. */
    private const array VOID_INLINE = ['br', 'img', 'wbr'];

    /**
     * Elements with their own rules in the body, special elements and obsolete ones that a parser may still treat
     * specially. Other elements are ordinary: their start tag pops nothing, their end tag pops only elements opened
     * after them, and they never end a scope.
     */
    private const array WITH_OWN_RULES = [
        'html', 'head', 'body', 'frameset', 'frame', 'base', 'basefont', 'bgsound', 'link', 'meta', 'noframes', 'script',
        'style', 'template', 'title', 'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir',
        'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p',
        'search', 'section', 'summary', 'ul', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'listing', 'form', 'li', 'dd',
        'dt', 'plaintext', 'button', 'a', 'b', 'big', 'code', 'em', 'font', 'i', 's', 'small', 'strike', 'strong', 'tt',
        'u', 'nobr', 'applet', 'marquee', 'object', 'table', 'area', 'br', 'embed', 'img', 'keygen', 'wbr', 'input',
        'param', 'source', 'track', 'hr', 'image', 'textarea', 'xmp', 'iframe', 'noembed', 'noscript', 'select',
        'optgroup', 'option', 'rb', 'rtc', 'rp', 'rt', 'math', 'svg', 'caption', 'col', 'colgroup', 'tbody', 'td',
        'tfoot', 'th', 'thead', 'tr', 'isindex', 'menuitem',
    ];

    /**
     * Start tags that the body and the table modes process without reconstructing the list of active formatting
     * elements.
     */
    private const array NOT_RECONSTRUCTING = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset',
        'figcaption', 'figure', 'footer', 'header', 'hgroup', 'main', 'menu', 'nav', 'ol', 'p', 'search', 'section',
        'summary', 'ul', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'listing', 'hr', 'li', 'dd', 'dt', 'form',
        'plaintext', 'table', 'textarea', 'iframe', 'noembed', 'html', 'body', 'frameset', 'base', 'basefont',
        'bgsound', 'link', 'meta', 'noframes', 'script', 'style', 'template', 'title', 'rb', 'rtc', 'rp', 'rt',
        'caption', 'col', 'colgroup', 'frame', 'head', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr',
    ];

    /** Their content is text up to their end tag. */
    private const array RAW_TEXT = ['style', 'xmp', 'iframe', 'noembed', 'noframes', 'textarea', 'title'];

    /**
     * After them the tokenizer may read the text differently than this pass does: the end of a script depends
     * on comments in it, a noscript depends on the scripting flag, foreign content has CDATA sections, and the
     * select, frameset and template column group modes ignore raw text elements.
     */
    private const array CHANGING_TOKENIZER = ['script', 'noscript', 'svg', 'math', 'select', 'frameset', 'template'];

    private int $cost = 0;

    /** Upper bound of the memory of the elements in the list of active formatting elements. */
    private int $listCost = 0;

    private int $largestElementCost = 0;

    /** @var array<string, string> the same string for each tag name, so that the lists below stay small */
    private array $names = [];

    /** @var array<string, int> */
    private array $tagIds = [];

    /** @var list<int> by tag id */
    private array $tagCosts = [];

    /** @var array<int, int> elements that may be in the list, by tag id */
    private array $openByTag = [];

    /** @var array<string, int> elements that may be in the list, by name */
    private array $openByName = [];

    private int $specialStartCount = 0;

    private int $markerStartCount = 0;

    /** @var array<string, int> special start tags before the first element of this name that may still be in the list */
    private array $specialStartsBeforeOpen = [];

    /** @var array{tagId: int, startTagCount: int, specialStarts: int, markerStarts: int}|null */
    private ?array $lastLink = null;

    /** @var array<string, int> */
    private array $startTagCount = [];

    /**
     * Elements that the end tag of their name certainly removes from the list: since their start tag, only
     * ordinary and formatting tags, text and comments came. Their start tag numbers and tag ids by name.
     *
     * @var array<string, list<int>>
     */
    private array $closableStarts = [];

    /** @var array<string, list<int>> */
    private array $closableTags = [];

    /**
     * Until a tag that changes how the tokenizer reads the text, every tag found by this pass is a real token,
     * and no tag is hidden in comments and attributes.
     */
    private bool $exact = true;

    /**
     * While the pass is exact: ordinary and formatting elements opened since the last token that could pop
     * elements and still open, so the last one is the current node.
     *
     * @var list<string>
     */
    private array $openSincePop = [];

    private bool $paragraphMayBeOpen = false;

    /** A token since the last reconstruction may have popped elements of the list off the stack. */
    private bool $mayHavePopped = false;

    /** @var array<string, int|false> */
    private array $occurrences = [];

    private function __construct(
        private readonly string $html,
        private readonly int $limit,
    ) {
    }

    public static function exceeds(string $html, int $limit): bool
    {
        return new self(str_replace(["\r\n", "\r"], "\n", $html), $limit)->scan();
    }

    private function scan(): bool
    {
        $position = 0;

        while ($this->cost <= $this->limit) {
            $tagOpen = strpos($this->html, '<', $position);

            if (false === $tagOpen) {
                break;
            }

            if ($tagOpen > $position) {
                $this->reconstruct();
            }

            $position = $this->token($tagOpen);
        }

        if ($position < \strlen($this->html)) {
            $this->reconstruct();
        }

        return $this->cost > $this->limit;
    }

    /**
     * @return int position after the token
     */
    private function token(int $tagOpen): int
    {
        $next = $this->html[$tagOpen + 1] ?? '';

        if (self::isAsciiLetter($next)) {
            return $this->tag($tagOpen, false);
        }

        if ('?' === $next) {
            return $this->bogusComment($tagOpen + 1);
        }

        if ('!' === $next) {
            return '--' === substr($this->html, $tagOpen + 2, 2) ? $this->comment($tagOpen + 4) : $this->bogusComment($tagOpen + 2);
        }

        if ('/' !== $next) {
            // "<" is text.
            $this->reconstruct();

            return $tagOpen + 1;
        }

        $afterSlash = $this->html[$tagOpen + 2] ?? '';

        if ('' === $afterSlash) {
            $this->reconstruct();

            return $tagOpen + 2;
        }

        return match (true) {
            self::isAsciiLetter($afterSlash) => $this->tag($tagOpen, true),
            '>' === $afterSlash => $tagOpen + 3,
            default => $this->bogusComment($tagOpen + 2),
        };
    }

    private function tag(int $tagOpen, bool $isEndTag): int
    {
        $found = preg_match(self::TAG, $this->html, $match, 0, $tagOpen);

        if (false === $found) {
            $this->cost = $this->limit + 1;

            return \strlen($this->html);
        }

        if (0 === $found) {
            $this->hidden($tagOpen + 1, \strlen($this->html));

            return \strlen($this->html);
        }

        $tag = $match[0];
        $name = strtolower($match[1]);
        $name = $this->names[$name] ??= $name;
        $tagEnd = $tagOpen + \strlen($tag);
        $this->hidden($tagOpen + 1, $tagEnd);

        if ($isEndTag) {
            $this->endTag($name);

            return $tagEnd;
        }

        $this->startTag($name, $tag);

        if (\in_array($name, self::CHANGING_TOKENIZER, true)) {
            $this->exact = false;
        }

        $textEnd = match (true) {
            \in_array($name, self::RAW_TEXT, true) => $this->rawTextEnd($name, $tagEnd),
            'plaintext' === $name => \strlen($this->html),
            default => $tagEnd,
        };
        $this->hidden($tagEnd, $textEnd);

        // The body inserts the text of a plaintext element as ordinary text.
        if ('plaintext' === $name && $textEnd > $tagEnd) {
            $this->reconstruct();
        }

        return $textEnd;
    }

    private function startTag(string $name, string $tag): void
    {
        if (\in_array($name, self::FORMATTING, true)) {
            if (\in_array($name, self::ADOPTING, true) && $this->mayBeInList($name)) {
                // A nobr start tag reconstructs the list before the adoption agency algorithm too.
                $this->reconstruct();
                $this->mayPopElements();
                $this->adoptionAgency($name);

                if ('a' === $name) {
                    $this->closePreviousLink();
                }
            }

            $this->reconstruct();
            $startTagCount = ($this->startTagCount[$name] ?? 0) + 1;
            $this->startTagCount[$name] = $startTagCount;
            $tagId = $this->openElement($name, $tag);
            $this->closableStarts[$name][] = $startTagCount;
            $this->closableTags[$name][] = $tagId;
            $this->openSincePop[] = $name;

            if ('a' === $name) {
                $this->lastLink = [
                    'tagId' => $tagId,
                    'startTagCount' => $startTagCount,
                    'specialStarts' => $this->specialStartCount,
                    'markerStarts' => $this->markerStartCount,
                ];
            }

            return;
        }

        if (\in_array($name, self::VOID_INLINE, true)) {
            $this->reconstruct();

            return;
        }

        if (!\in_array($name, self::WITH_OWN_RULES, true)) {
            $this->reconstruct();
            $this->openSincePop[] = $name;

            return;
        }

        $this->specialStartCount += \in_array($name, self::OPENING_SEVERAL, true) ? 3 : 1;

        if (\in_array($name, self::INSERTING_MARKER, true)) {
            ++$this->markerStartCount;
        }

        $isClosingParagraph = \in_array($name, self::CLOSING_PARAGRAPH, true);

        if (!$isClosingParagraph || !$this->exact || $this->paragraphMayBeOpen) {
            $this->mayPopElements();
        }

        if (!\in_array($name, self::NOT_RECONSTRUCTING, true)) {
            $this->reconstruct();
        }

        $this->closableStarts = [];
        $this->closableTags = [];
        $this->openSincePop = [];
        $this->paragraphMayBeOpen = !$isClosingParagraph || 'p' === $name;
    }

    private function endTag(string $name): void
    {
        // The current node has this name: only it is popped.
        $endsCurrentNode = $this->exact && [] !== $this->openSincePop && $name === $this->openSincePop[array_key_last($this->openSincePop)];

        if ($endsCurrentNode) {
            array_pop($this->openSincePop);
        } else {
            $this->mayPopElements();
        }

        if (\in_array($name, self::FORMATTING, true)) {
            $startTagCount = isset($this->closableStarts[$name]) ? array_pop($this->closableStarts[$name]) : null;
            $tagId = isset($this->closableTags[$name]) ? array_pop($this->closableTags[$name]) : null;

            // With no special element after the formatting element there is no furthest block and nothing to clone.
            if (!$this->exact || null === $startTagCount || $startTagCount !== $this->startTagCount[$name]) {
                $this->adoptionAgency($name);
            }

            if (null !== $startTagCount && null !== $tagId) {
                if ('a' === $name && $startTagCount === ($this->lastLink['startTagCount'] ?? null)) {
                    $this->lastLink = null;
                }

                $this->closeElement($name, $tagId);
            }

            return;
        }

        if (!\in_array($name, self::WITH_OWN_RULES, true)) {
            return;
        }

        // The body reads </br> as <br>.
        if ('br' === $name) {
            $this->reconstruct();
        }

        $this->closableStarts = [];
        $this->closableTags = [];
        // Other end tags may pop an element that hides an open paragraph from the button scope.
        $this->paragraphMayBeOpen = 'p' !== $name;
    }

    /**
     * An a start tag removes the last link of the list, unless a marker hides it or the adoption agency algorithm
     * leaves its clone in the list, which takes eight special elements after it. If the last link that may be in
     * the list is already gone, the link the parser removes stays counted.
     */
    private function closePreviousLink(): void
    {
        $link = $this->lastLink;

        if (!$this->exact || null === $link) {
            return;
        }

        if ($link['markerStarts'] !== $this->markerStartCount || $this->specialStartCount - $link['specialStarts'] >= self::ADOPTION_AGENCY_ITERATIONS) {
            return;
        }

        $this->lastLink = null;
        $closable = $this->closableStarts['a'] ?? [];

        if ([] !== $closable && $link['startTagCount'] === $closable[array_key_last($closable)]) {
            array_pop($this->closableStarts['a']);
            array_pop($this->closableTags['a']);
        }

        $this->closeElement('a', $link['tagId']);
    }

    private function rawTextEnd(string $name, int $textStart): int
    {
        $found = preg_match('~</'.$name.'(?=[\t\n\f />])~i', $this->html, $endTag, \PREG_OFFSET_CAPTURE, $textStart);

        return 1 === $found ? $endTag[0][1] : \strlen($this->html);
    }

    /**
     * @param int $bodyStart position after "<!--"
     */
    private function comment(int $bodyStart): int
    {
        if ('>' === ($this->html[$bodyStart] ?? '')) {
            return $bodyStart + 1;
        }

        if ('->' === substr($this->html, $bodyStart, 2)) {
            return $bodyStart + 2;
        }

        $ends = array_filter(
            [$this->nextOccurrence('-->', $bodyStart), $this->nextOccurrence('--!>', $bodyStart)],
            static fn (int|false $end): bool => false !== $end,
        );

        if ([] === $ends) {
            $this->hidden($bodyStart, \strlen($this->html));

            return \strlen($this->html);
        }

        $end = min($ends);
        $this->hidden($bodyStart, $end);

        return $end + ('!' === $this->html[$end + 2] ? 4 : 3);
    }

    /**
     * Positions only grow, so the last answer is reused while it is not behind the position: a missing comment
     * end is searched for once, not for every comment.
     */
    private function nextOccurrence(string $needle, int $from): int|false
    {
        $last = $this->occurrences[$needle] ?? null;

        if (null === $last || (false !== $last && $last < $from)) {
            $last = strpos($this->html, $needle, $from);
            $this->occurrences[$needle] = $last;
        }

        return $last;
    }

    private function bogusComment(int $bodyStart): int
    {
        $end = strpos($this->html, '>', $bodyStart);

        if (false === $end) {
            $this->hidden($bodyStart, \strlen($this->html));

            return \strlen($this->html);
        }

        $this->hidden($bodyStart, $end);

        return $end + 1;
    }

    /**
     * Text this pass does not read as tags: inside a tag, a comment or raw text. Once the pass is not exact,
     * the parser may read tags there, so they count as tags that pop elements, and formatting start tags as
     * elements that are never closed.
     */
    private function hidden(int $from, int $to): void
    {
        if ($this->exact || $to <= $from) {
            return;
        }

        // The parser may read it as text.
        $this->reconstruct();
        preg_match_all('~</?[a-zA-Z]~', substr($this->html, $from, $to - $from), $matches, \PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [, $offset]) {
            $position = $from + $offset;
            $this->mayPopElements();
            $this->reconstruct();

            if (1 === preg_match(self::FORMATTING_TAG, $this->html, $formatting, 0, $position)) {
                $isStartTag = '' === $formatting[1];

                if (!$isStartTag || \in_array(strtolower($formatting[2]), self::ADOPTING, true)) {
                    $this->adoptionAgency(strtolower($formatting[2]));
                }

                if ($isStartTag) {
                    $this->addToList($this->hiddenElementCost($position));
                }
            }

            if ($this->cost > $this->limit) {
                return;
            }
        }
    }

    private function hiddenElementCost(int $position): int
    {
        if (1 === preg_match(self::TAG, substr($this->html, $position, self::HIDDEN_TAG_LOOKAHEAD), $match)) {
            return self::elementCost($match[0]);
        }

        $rest = \strlen($this->html) - $position;

        return self::ELEMENT_COST + (self::ATTRIBUTE_COST + self::TAG_BYTE_COST) * $rest;
    }

    /**
     * @return int tag id
     */
    private function openElement(string $name, string $tag): int
    {
        $tagId = $this->tagIds[$tag] ?? null;

        if (null === $tagId) {
            $tagId = \count($this->tagCosts);
            $this->tagIds[$tag] = $tagId;
            $this->tagCosts[] = self::elementCost($tag);
            $this->openByTag[] = 0;
        }

        $openOfName = $this->openByName[$name] ?? 0;

        if (0 === $openOfName) {
            $this->specialStartsBeforeOpen[$name] = $this->specialStartCount;
        }

        $this->openByName[$name] = $openOfName + 1;
        $count = $this->openByTag[$tagId] + 1;
        $this->openByTag[$tagId] = $count;

        if ($count <= self::IDENTICAL_ELEMENTS_KEPT) {
            $this->addToList($this->tagCosts[$tagId]);
        }

        return $tagId;
    }

    private function closeElement(string $name, int $tagId): void
    {
        --$this->openByName[$name];
        $count = $this->openByTag[$tagId];
        $this->openByTag[$tagId] = $count - 1;

        if ($count <= self::IDENTICAL_ELEMENTS_KEPT) {
            $this->listCost -= $this->tagCosts[$tagId];
        }
    }

    private function addToList(int $elementCost): void
    {
        $this->listCost += $elementCost;
        $this->largestElementCost = max($this->largestElementCost, $elementCost);
    }

    private function mayPopElements(): void
    {
        $this->mayHavePopped = true;
        $this->openSincePop = [];
    }

    /**
     * A reconstruction creates again the elements of the list that are not on the stack. They are all on it
     * afterwards, until a token pops elements.
     */
    private function reconstruct(): void
    {
        if ($this->mayHavePopped) {
            $this->cost += $this->listCost;
            $this->mayHavePopped = false;
        }
    }

    /**
     * Each iteration with a furthest block moves the formatting element past one special element opened after
     * it, and an element between them is cloned at most once per run.
     */
    private function adoptionAgency(string $name): void
    {
        $iterations = self::ADOPTION_AGENCY_ITERATIONS;

        if ($this->exact) {
            $iterations = $this->mayBeInList($name) ? min($iterations, $this->specialStartCount - $this->specialStartsBeforeOpen[$name]) : 0;
        }

        if ($iterations > 0) {
            $this->cost += $this->listCost + $iterations * $this->largestElementCost;
        }

        // The algorithm pops elements, even with no furthest block.
        $this->mayPopElements();
    }

    private function mayBeInList(string $name): bool
    {
        return !$this->exact || 0 < ($this->openByName[$name] ?? 0);
    }

    /**
     * The tokenizer drops duplicate attributes, so the count of names and quotes is not lower than the count of
     * attributes.
     */
    private static function elementCost(string $tag): int
    {
        $words = preg_match_all('~[^\t\n\f />]++~', $tag);
        $attributes = false === $words ? \strlen($tag) : $words - 1 + substr_count($tag, '"') + substr_count($tag, "'");

        return self::ELEMENT_COST + self::ATTRIBUTE_COST * $attributes + self::TAG_BYTE_COST * \strlen($tag);
    }

    private static function isAsciiLetter(string $character): bool
    {
        return 1 === preg_match('/^[a-zA-Z]$/', $character);
    }
}
