# Databowl VAPI PHP Client

## Introduction

This package contains a PHP library to communicate with the Databowl's VAPI service.

## Requirements

- PHP 7.4 to 8.6
- Guzzle 6.5.8+ or 7.4+ (`guzzlehttp/guzzle ^6.5.8 || ^7.4`)

## Installation

The recommended way to install databowl/databowl-vapi is through [Composer](http://getcomposer.org).

```bash
composer require databowl/databowl-vapi
```

## Example

First create your client:

```php
$configArray = [
    'privateKey' => '',
    'publicKey' => '',
];
 
$config = \Databowl\Vapi\ClientConfig::createFromArray($configArray);
$client = new \Databowl\Vapi\Client($config);
```

Then create your request and send it using the client:

```php
$request = new \Databowl\Vapi\Validators\Hlr();
$request->setMobile('your-mobile-number');
 
$result = $client->sendRequest($request);
```

Further examples are available in the `./examples` folder.

## Running the tests

There is no `composer.lock`, so resolve the dependencies with the PHP version you test on:

```sh
composer update                  # or: composer update --prefer-lowest --no-blocking
php -d error_reporting=-1 vendor/bin/phpunit
```

`phpunit.xml.dist` turns deprecations into errors. Every Guzzle 6 release now has security
advisories, so recent versions of Composer won't install Guzzle 6.5.8 with `--prefer-lowest`
unless you add `--no-blocking`.

`.github/workflows/tests.yml` runs the suite on PHP 7.4 (lowest and highest dependencies), 8.5 and
8.6 (highest), and lints `src`, `tests` and `examples` on 8.5 and 8.6.

## Version History

See [CHANGELOG.md](CHANGELOG.md).
