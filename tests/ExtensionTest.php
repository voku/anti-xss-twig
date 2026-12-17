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
}
