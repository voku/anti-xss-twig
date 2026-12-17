# Change log
All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).

## [4.0.0] - 2026-12-17

### Changed
- breaking: requires PHP >= 8.2 and Twig 3 (`^3.14`); PHP 7 and Twig 1 / 2 are no longer supported
- require AntiXSS v4.2 (`^4.2`), which fixes several XSS-filter bypasses; it empties a quoted `href` / `src` that contains XSS (e.g. `href="(1)"` -> `href=""`), so the expected test outputs changed
- replace legacy Travis CI / CircleCI setup with GitHub Actions for PHPUnit and PHPStan
- modernize dependency stack (Twig 3, PHPUnit 11, PHPStan 2, PHP >= 8.2)
- the `{% xss_clean %}` tag is ready for Twig's `use_yield` option (`#[YieldReady]`) and no longer triggers the Twig 3.9 / 3.12 deprecations (`echo` in a node, `tag` constructor argument)

## [3.0.1] - 2018-10-28
### Changed
- update AntiXSS from v4.0 -> v4.1


## [3.0.0] - 2017-12-23
### Changed
- update AntiXSS from v3 -> v4

  -> this is a breaking change without API-changes - but the requirement 
  from "Portable UTF8" has been changed (it no longer requires all polyfills from Symfony)


## [2.0.1] - 2017-12-03
### Changed
- allow usage of old twig (v1)


## [2.0.0] - 2017-11-19
### Changed
- drop support for PHP < 7.0
- use "strict_types"


## [1.0.0] - 2017-03-22
### Changed
- init 
