<?php

declare(strict_types=1);

namespace voku\twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\CaptureNode;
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
    if (isset($nodes['body']) && !$nodes['body'] instanceof CaptureNode) {
      $nodes['body'] = new CaptureNode($nodes['body'], $lineno);
    }
    if (isset($nodes['body'])) {
      // compile the capture as a plain string assignment
      $nodes['body']->setAttribute('raw', true);
    }

    parent::__construct($nodes, $attributes, $lineno);
  }

  /** @noinspection PhpMissingParentCallCommonInspection */
  public function compile(Compiler $compiler): void
  {
    $varName = $compiler->getVarName();

    $compiler
        ->addDebugInfo($this)
        ->write('$' . $varName . ' = ')
        ->subcompile($this->getNode('body'))
        ->raw("\n")
        ->write('yield $this->env->getExtension(\'' . AntiXssExtension::class . '\')->xss_clean($' . $varName . ');' . "\n");
  }
}
