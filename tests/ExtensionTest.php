<?php

use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use voku\helper\AntiXSS;
use voku\twig\AntiXssExtension;

/**
 * Class ExtensionTest
 */
class ExtensionTest extends \PHPUnit\Framework\TestCase
{
  /**
   * @return array<string, array{0: string, 1: string, 2: string}>
   */
  public static function htmlWithStylesProvider(): array
  {
    $original = '<a style="color: red;" href="' . "\x0java\00script:alert(1)" . '">CLICK<a>';
    // anti-xss >= 4.2 empties a quoted href that contains XSS (it kept "(1)" before)
    $cleanHtmlTag = '<a style="color: red;" href="">CLICK<a>';
    $cleanHtml = '<a style="color: red;" href="">CLICK<a>';

    $testData = [];
    $testMethods = [
        'Twig tag'      => '{% xss_clean %}%s{% end_xss_clean %}',
        'Twig function' => "{{ xss_clean('%s') }}",
        'Twig filter'   => "{{ '%s' | xss_clean }}",
    ];

    foreach ($testMethods as $testMethod => $testTemplate) {
      $testData[$testMethod] = [
          str_replace('%s', $original, $testTemplate),
          $original,
          ($testMethod === 'Twig tag' ? $cleanHtmlTag : $cleanHtml),
      ];
    }

    return $testData;
  }

  /**
   * @return array<string, array{0: string, 1: string, 2: string}>
   */
  public static function htmlProvider(): array
  {
    $originalTag = '<a style="color: red;" href="' . "\x0java\0script:alert(1)" . '">CLICK<a><p>lall</p> \'Hello, i try to <script>alert(\'Hack\');</script> your site" ads="onClick();" 555-666-0606" K696=TobD([!+!]) ody=\"\'';
    $original = '<a style="color: red;" href="\u0001java\u0003script:alert(1)\">CLICK<a>';
    $cleanHtmlTag = '<a  href="">CLICK<a><p>lall</p> \'Hello, i try to  your site" ads="();" 555-666-0606" K696=TobD([!+!]) ody=\"\'';
    $cleanHtml = '<a  href="">CLICK<a>';

    $testData = [];
    $testMethods = [
        'Twig tag'      => '{% xss_clean %}%s{% end_xss_clean %}',
        'Twig function' => "{{ xss_clean('%s') }}",
        'Twig filter'   => "{{ '%s' | xss_clean }}",
    ];

    foreach ($testMethods as $testMethod => $testTemplate) {
      $test = str_replace('%s', $original, $testTemplate);
      $testTag = str_replace('%s', $originalTag, $testTemplate);

      $testData[$testMethod] = [
          ($testMethod === 'Twig tag' ? $testTag : $test),
          $original,
          ($testMethod === 'Twig tag' ? $cleanHtmlTag : $cleanHtml),
      ];
    }

    return $testData;
  }

  /**
   * @return array<string, array{0: string, 1: null, 2: string}>
   */
  public static function nullInputProvider(): array
  {
    return [
        'Twig function' => ['{{ xss_clean(input) }}', null, ''],
        'Twig filter'   => ['{{ input | xss_clean }}', null, ''],
    ];
  }

  #[DataProvider('htmlProvider')]
  public function testExtensionMethod(string $template, string $original, string $cleanHtml): void
  {
    $loader = new ArrayLoader(['test' => $template]);
    $twig = new Environment($loader);
    $antiXss = new AntiXSS();
    $twig->addExtension(new AntiXssExtension($antiXss));
    static::assertSame($cleanHtml, $twig->render('test'));
  }

  #[DataProvider('htmlWithStylesProvider')]
  public function testAntiXssKeepStyles(string $template, string $original, string $cleanHtml): void
  {
    $loader = new ArrayLoader(['test' => $template]);
    $twig = new Environment($loader, ['debug' => true]);
    $antiXss = new AntiXSS();
    $antiXss->removeEvilAttributes(['style']); // allow style-attributes
    $twig->addExtension(new AntiXssExtension($antiXss));
    static::assertSame($cleanHtml, $twig->render('test'));
  }

  #[DataProvider('nullInputProvider')]
  public function testNullInputReturnsEmptyString(string $template, ?string $input, string $cleanHtml): void
  {
    $loader = new ArrayLoader(['test' => $template]);
    $twig = new Environment($loader);
    $twig->addExtension(new AntiXssExtension(new AntiXSS()));

    static::assertSame($cleanHtml, $twig->render('test', ['input' => $input]));
  }

  /**
   * @return array<string, array{0: bool}>
   */
  public static function useYieldProvider(): array
  {
    return [
        'use_yield off' => [false],
        'use_yield on'  => [true],
    ];
  }

  #[DataProvider('useYieldProvider')]
  public function testTagCompilesWithoutDeprecations(bool $useYield): void
  {
    $template = '{% block content %}{% xss_clean %}{% for i in 1..2 %}<p onmouseover="x()">{{ i }}{{ input }}</p>{% endfor %}{% end_xss_clean %}{% endblock %}';
    $twig = new Environment(new ArrayLoader(['test' => $template]), ['use_yield' => $useYield]);
    $twig->addExtension(new AntiXssExtension(new AntiXSS()));

    $deprecations = [];
    set_error_handler(
        static function (int $errno, string $errstr) use (&$deprecations): bool {
          $deprecations[] = $errstr;

          return true;
        },
        E_USER_DEPRECATED
    );
    try {
      $html = $twig->render('test', ['input' => '<i>i</i>']);
    } finally {
      restore_error_handler();
    }

    static::assertSame('<p >1&lt;i&gt;i&lt;/i&gt;</p><p >2&lt;i&gt;i&lt;/i&gt;</p>', $html);
    static::assertSame([], $deprecations);
  }

  #[DataProvider('useYieldProvider')]
  public function testMacroImportedInsideTagStaysCallable(bool $useYield): void
  {
    $templates = [
        'macros.twig' => '{% macro hello() %}<b>hi</b>{% endmacro %}',
        'in block'    => "{% block content %}{% xss_clean %}{% import 'macros.twig' as m %}{% end_xss_clean %}{{ m.hello() }}{% endblock %}",
        'top level'   => "{% xss_clean %}{% import 'macros.twig' as m %}{% end_xss_clean %}{{ m.hello() }}",
        'outside'     => "{% import 'macros.twig' as m %}{% block content %}{% xss_clean %}{{ m.hello() }}{% end_xss_clean %}{% endblock %}",
    ];
    $twig = new Environment(new ArrayLoader($templates), ['use_yield' => $useYield]);
    $twig->addExtension(new AntiXssExtension(new AntiXSS()));

    static::assertSame('<b>hi</b>', $twig->render('in block'));
    static::assertSame('<b>hi</b>', $twig->render('top level'));
    static::assertSame('<b>hi</b>', $twig->render('outside'));
  }

  /**
   * @return array<string, array{0: string, 1: string}>
   */
  public static function quotedAttributeProvider(): array
  {
    $clean = 'a&quot; src=&quot;/x.png&quot; b=&#039;c&#039; <b class=&quot;d&quot;>e</b> &amp;';
    $raw = 'a" src="/x.png" b=\'c\' <b class="d">e</b> &amp;';
    $escaped = 'a&quot; src=&quot;/x.png&quot; b=&#039;c&#039; &lt;b class=&quot;d&quot;&gt;e&lt;/b&gt; &amp;amp;';

    return [
        'filter'                   => ['<p title="{{ input | xss_clean }}">', '<p title="' . $clean . '">'],
        'function'                 => ['<p title="{{ xss_clean(input) }}">', '<p title="' . $clean . '">'],
        'tag'                      => ['<p title="{% xss_clean %}{{ input | raw }}{% end_xss_clean %}">', '<p title="' . $clean . '">'],
        'tag with decoded text'    => ['<p title="{% xss_clean %}{{ \'" src="/x.png" onclick=x\' }}{% end_xss_clean %}">', '<p title="&quot; src=&quot;/x.png&quot; =x">'],
        'single quotes'            => ["<p title = '{{ input | xss_clean }}'>", "<p title = '" . $clean . "'>"],
        'other output before it'   => ['<{{ tag }} id={{ tag }} class="a > b {{ tag }}" title="{{ tag }}: {{ input | xss_clean }}">', '<i id=i class="a > b i" title="i: ' . $clean . '">'],
        'condition before it'      => ['<a href={{ tag ? tag | xss_clean : input }} title="{{ input | xss_clean }}">', '<a href=i title="' . $clean . '">'],
        'other raw output'         => ['<p title="{{ input | xss_clean }}" class="{{ "it\'s" | raw }}">', '<p title="' . $clean . '" class="it\'s">'],
        'after the attribute'      => ['<p title="{{ tag }}">{{ input | xss_clean }}<b title="{{ input | xss_clean }}">', '<p title="i">' . $raw . '<b title="' . $clean . '">'],
        'after text with quotes'   => ['<!-- it\'s <p title="x --> it\'s "<3"<script>if (1<i && "a=\'") {}</script><p title="{{ input | xss_clean }}">{{ input | xss_clean }}', '<!-- it\'s <p title="x --> it\'s "<3"<script>if (1<i && "a=\'") {}</script><p title="' . $clean . '">' . $raw],
        'text'                     => ['<p>title="{{ input | xss_clean }}"</p>', '<p>title="' . $raw . '"</p>'],
        'raw'                      => ['<p title="{{ input | xss_clean | raw }}">', '<p title="' . $clean . '">'],
        'already escaped'          => ['<p title="{{ input | xss_clean | e }}">', '<p title="' . $escaped . '">'],
        'not only the filter'      => ['<p title="{{ input | xss_clean ~ tag }}">', '<p title="' . $escaped . 'i">'],
        'condition'                => ['<p title="{{ tag ? input | xss_clean : tag }}">', '<p title="' . $clean . '">'],
        'without autoescaping'     => ['{% autoescape false %}<p title="{{ input | xss_clean }}">{% endautoescape %}', '<p title="' . $clean . '">'],
        'if / else'                => ['{% if tag %}<i title="{{ input | xss_clean }}"{% else %}<b title="{{ input | xss_clean }}"{% endif %}>{{ input | xss_clean }}', '<i title="' . $clean . '">' . $raw],
        'if / else in a value'     => ['{% if not tag %}<b title="{% else %}<i title="{% endif %}{{ input | xss_clean }}">{{ input | xss_clean }}', '<i title="' . $clean . '">' . $raw],
        'block'                    => ['<p title="{% block a %}{{ input | xss_clean }}{% endblock %}">{% block b %}{{ input | xss_clean }}{% endblock %}</p>', '<p title="' . $clean . '">' . $raw . '</p>'],
        'macro'                    => ['{% macro m(x) %}<p title="{{ x | xss_clean }}">{{ x | xss_clean }}</p>{% endmacro %}{{ _self.m(input) }}', '<p title="' . $clean . '">' . $raw . '</p>'],
        'macro and open attribute' => ['{% macro m(x) %}{{ x | xss_clean }}{% endmacro %}<p title="{% block a %}{% endblock %}">{{ _self.m(input) }}', '<p title="">' . $raw],
    ];
  }

  #[DataProvider('quotedAttributeProvider')]
  public function testQuotesAreEscapedInQuotedAttributes(string $template, string $html): void
  {
    foreach ([false, true] as $useYield) {
      $twig = new Environment(new ArrayLoader(['test' => $template]), ['use_yield' => $useYield]);
      $twig->addExtension(new AntiXssExtension(new AntiXSS()));

      static::assertSame($html, $twig->render('test', [
          'input' => 'a" src="/x.png" b=\'c\' <b class="d">e</b> &amp;',
          'tag'   => 'i',
      ]));
    }
  }
}
