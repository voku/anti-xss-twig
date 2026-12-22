<?php

declare(strict_types=1);

namespace voku\twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/**
 * Class AntiXssNode
 *
 * Compiles `{% xss_clean %}...{% end_xss_clean %}`: captures the output of the body and yields it cleaned by AntiXSS.
 */
#[YieldReady]
class AntiXssNode extends Node
{
  /**
   * AntiXssNode constructor.
   *
   * @param array<string, Node> $nodes
   * @param array<string, mixed> $attributes
   */
  public function __construct(array $nodes = [], array $attributes = [], int $lineno = 0)
  {
    parent::__construct($nodes, $attributes, $lineno);
  }

  /** @noinspection PhpMissingParentCallCommonInspection */
  public function compile(Compiler $compiler): void
  {
    $useYield = $compiler->getEnvironment()->useYield();
    $varName = $compiler->getVarName();
    // set by AntiXssNodeVisitor, if the tag is used in a quoted attribute value
    $escapeQuotes = $this->hasAttribute('escape_quotes');

    // Like Twig's CaptureNode, but "$macros" is passed by reference, so a macro imported inside the tag
    // stays callable after "end_xss_clean" (as with the ob_start() / echo code before Twig 3.9).
    $compiler
        ->addDebugInfo($this)
        ->write('$' . $varName . ' = ')
        ->raw($useYield ? "implode('', iterator_to_array(" : '\\Twig\\Extension\\CoreExtension::captureOutput(')
        ->raw("(function () use (&\$context, &\$macros, \$blocks) {\n")
        ->indent()
        ->subcompile($this->getNode('body'))
        ->write("return; yield;\n")
        ->outdent()
        ->write('})()')
        ->raw($useYield ? ", false));\n" : ");\n")
        ->write('yield ')
        ->raw($escapeQuotes ? '\\' . AntiXssExtension::class . '::escapeQuotes(' : '')
        ->raw('$this->env->getExtension(\'' . AntiXssExtension::class . '\')->xss_clean($' . $varName . ')')
        ->raw($escapeQuotes ? ");\n" : ";\n");
  }
}
