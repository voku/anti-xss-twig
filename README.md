[![CI](https://github.com/voku/anti-xss-twig/actions/workflows/ci.yml/badge.svg)](https://github.com/voku/anti-xss-twig/actions/workflows/ci.yml)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/voku/anti-xss-twig/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/voku/anti-xss-twig/?branch=master)
[![Codacy Badge](https://api.codacy.com/project/badge/Grade/c6e5213d2fc0421fa0923c992b6035c1)](https://www.codacy.com/app/voku/anti-xss-twig?utm_source=github.com&amp;utm_medium=referral&amp;utm_content=voku/anti-xss-twig&amp;utm_campaign=Badge_Grade)
[![SensioLabsInsight](https://insight.sensiolabs.com/projects/7841fd87-ea3e-4ce2-9be8-e0100fbc1c25/mini.png)](https://insight.sensiolabs.com/projects/7841fd87-ea3e-4ce2-9be8-e0100fbc1c25)[![Latest Stable Version](https://poser.pugx.org/voku/anti-xss-twig/v/stable)](https://packagist.org/packages/voku/anti-xss-twig) 
[![Total Downloads](https://poser.pugx.org/voku/anti-xss-twig/downloads)](https://packagist.org/packages/voku/anti-xss-twig) 
[![Latest Unstable Version](https://poser.pugx.org/voku/anti-xss-twig/v/unstable)](https://packagist.org/packages/voku/anti-xss-twig)
[![License](https://poser.pugx.org/voku/anti-xss-twig/license)](https://packagist.org/packages/voku/anti-xss-twig)

# AntiXSS for Twig

## Description

A [Twig](https://twig.symfony.com/) extension for [voku/anti-xss](https://github.com/voku/anti-xss).

Currently supported Twig features are:

* Tag (*recommended*)
    * `{% xss_clean %} <foo>bar</foo> {% end_xss_clean %}`
* Function
    * `{{ xss_clean(' <foo>bar</foo>') }}`
* Filter
    * `{{ '<foo>bar</foo>' | xss_clean }}`

* [Installation](#installation)
* [Usage](#usage)
* [History](#history)

## Installation

1. Install and use [composer](https://getcomposer.org/doc/00-intro.md) in your project.
2. Require this package via composer:

```sh
composer require voku/anti-xss-twig
```

## Usage

This package targets modern PHP and Twig 3.x setups.

First register the extension with Twig:

```php
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use voku\helper\AntiXSS;
use voku\twig\AntiXssExtension;

$loader = new FilesystemLoader('/path/to/templates');
$twig = new Environment($loader);
$antiXss = new AntiXSS();
$twig->addExtension(new AntiXssExtension($antiXss));
```

Then use it in your templates:

```
{% xss_clean %} <foo>bar</foo> {% end_xss_clean %}
```

```php
$twig->addExtension(new AntiXssExtension($antiXss));
```

### Where the output can be used

AntiXSS returns HTML for the text between tags. In a quoted attribute value, the extension also escapes the quotes of
the output, so that it can not end the value:

```twig
<p title="{{ input | xss_clean }}">{{ input | xss_clean }}</p>
```

The extension only sees the HTML of the template itself. If the output of an included template, a macro, an overridden
block or a `{% set %}` block is used in an attribute value, add Twig's `e` filter there:

```twig
{{ input | xss_clean | e }}
```

The output is not safe in unquoted attribute values, in `<script>` and `<style>`, and in attributes that contain
JavaScript or CSS (e.g. `onclick`, `style`).

Run the test suite with:

```sh
composer test
```

## History
See [CHANGELOG](CHANGELOG.md) for the full history of changes.
