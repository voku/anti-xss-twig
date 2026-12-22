<?php

declare(strict_types=1);

namespace voku\twig;

use Twig\Environment;
use Twig\Node\BlockNode;
use Twig\Node\BlockReferenceNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\InlinePrint;
use Twig\Node\IfNode;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\NodeOutputInterface;
use Twig\Node\PrintNode;
use Twig\Node\TextNode;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\TwigFilter;

/**
 * Class AntiXssNodeVisitor
 *
 * AntiXSS returns HTML for the text between tags, so its output can contain quotes. This visitor finds the filter, the
 * function and the tag in quoted attribute values, e.g. `title="{{ input | xss_clean }}"`, and escapes the quotes of
 * the output there: otherwise the output could end the value and add other attributes.
 *
 * It only sees the HTML of the template itself, so it does not know if e.g. an included template or the result of a
 * macro is used in an attribute.
 */
final class AntiXssNodeVisitor implements NodeVisitorInterface
{
  /**
   * The start of an attribute: a name can contain quotes and also start with a "=".
   */
  private const REGEX_ATTRIBUTE_NAME = '[^\s/>][^\s/>=]*+';

  /**
   * All complete attributes of a tag: an unquoted value can contain quotes, too.
   */
  private const REGEX_ATTRIBUTES = '(?:[\s/]++|' . self::REGEX_ATTRIBUTE_NAME
      . '(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+|(?=>))|(?!\s*+=)))*+';

  /**
   * Text, a comment, an element that contains only text, a tag or something else in "<...>".
   */
  private const REGEX_COMPLETE_HTML = '~\G(?:'
      . '[^<]++'
      . '|<!--(?:-?+>|(?:[^-]++|-(?!-!?+>))*+--!?+>)'
      . '|<(script|style|textarea|title)(?=[\s/>])' . self::REGEX_ATTRIBUTES . '>(?:[^<]++|<(?!/\1[\s/>]))*+</\1'
      . '|<(?!(?:script|style|textarea|title)[\s/>])/?+[a-z][^\s/>]*+' . self::REGEX_ATTRIBUTES . '>'
      . '|<(?!!--|/[a-z])[!?/][^>]*+>'
      . '|<(?=[^a-z!?/])'
      . ')~i';

  private const REGEX_OPEN_QUOTED_VALUE = '~^<[a-z][^\s/>]*+' . self::REGEX_ATTRIBUTES
      . self::REGEX_ATTRIBUTE_NAME . '\s*+=\s*+(?:"[^"]*+|\'[^\']*+)$~iD';

  /**
   * The HTML before the current node, without everything that is complete, e.g. '<a class="x" title="'.
   */
  private string $openHtml = '';

  /**
   * @var array<string, string> the open HTML before a block, by the name of the block
   */
  private array $openHtmlOfBlocks = [];

  /**
   * @var \WeakMap<Node, string> the open HTML before the "if", for each of its branches
   */
  private \WeakMap $openHtmlOfBranches;

  private bool $printsCleanedHtml = false;

  public function __construct()
  {
    $this->openHtmlOfBranches = new \WeakMap();
  }

  public function enterNode(Node $node, Environment $env): Node
  {
    if ($node instanceof ModuleNode) {
      $this->openHtml = '';
      $this->openHtmlOfBlocks = [];
    } elseif ($node instanceof BlockNode) {
      // the blocks are visited after the body of the template
      /** @var string $name */
      $name = $node->getAttribute('name');
      $this->openHtml = $this->openHtmlOfBlocks[$name] ?? '';
    } elseif ($node instanceof MacroNode) {
      $this->openHtml = '';
    } elseif (isset($this->openHtmlOfBranches[$node])) {
      $this->openHtml = $this->openHtmlOfBranches[$node];
    }

    if ($node instanceof BlockReferenceNode) {
      /** @var string $name */
      $name = $node->getAttribute('name');
      $this->openHtmlOfBlocks[$name] = $this->openHtml;
    } elseif ($node instanceof IfNode) {
      // condition, result, condition, result, ...
      foreach ($node->getNode('tests') as $i => $test) {
        if ((int) $i % 2 === 1) {
          $this->openHtmlOfBranches[$test] = $this->openHtml;
        }
      }
      if ($node->hasNode('else')) {
        $this->openHtmlOfBranches[$node->getNode('else')] = $this->openHtml;
      }
    } elseif ($node instanceof PrintNode || $node instanceof InlinePrint) {
      $this->printsCleanedHtml = false;
    }

    // Twig < 3.16 replaces e.g. `{{ a ? b | xss_clean : c }}` by an "InlinePrint" for each result
    if ($node instanceof NodeOutputInterface || $node instanceof InlinePrint) {
      /** @var string $html the output of the other nodes is unknown: "x" stands for a part of a name, a value or a text */
      $html = $node instanceof TextNode ? $node->getAttribute('data') : 'x';
      $this->openHtml = (string) \preg_replace(self::REGEX_COMPLETE_HTML, '', $this->openHtml . $html);
    }

    return $node;
  }

  public function leaveNode(Node $node, Environment $env): Node
  {
    if (
        ($node instanceof FilterExpression || $node instanceof FunctionExpression)
        &&
        $node->getAttribute('name') === 'xss_clean'
    ) {
      $this->printsCleanedHtml = true;
    } elseif (
        (
            $node instanceof AntiXssNode
            ||
            ($this->printsCleanedHtml && ($node instanceof PrintNode || $node instanceof InlinePrint))
        )
        &&
        \preg_match(self::REGEX_OPEN_QUOTED_VALUE, $this->openHtml) === 1
    ) {
      if ($node instanceof AntiXssNode) {
        $node->setAttribute('escape_quotes', true);
      } else {
        $name = $node instanceof PrintNode ? 'expr' : 'node';
        /** @var AbstractExpression $expression */
        $expression = $node->getNode($name);
        $line = $node->getTemplateLine();
        $filter = new TwigFilter('xss_clean_escape_quotes', [AntiXssExtension::class, 'escapeQuotes']);
        $node->setNode($name, new FilterExpression($expression, $filter, new ArrayExpression([], $line), $line));
      }
    }

    return $node;
  }

  /**
   * After Twig's escaper (0): quotes that it already escaped (e.g. `{{ input | xss_clean | e }}`) are not changed.
   */
  public function getPriority(): int
  {
    return 10;
  }
}
