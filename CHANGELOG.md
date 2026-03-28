# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Initial plugin structure for Shopware 6
- WeChat Pay API v3 integration
- Payment handler base class
- Webhook controller for asynchronous payment notifications
- Automatic signature verification for WeChat Pay callbacks
- Refund integration with Shopware refund system
- Configuration page in Shopware admin
- Support for multiple payment types:
  - Native (QR code) payment for PC checkout
  - JSAPI payment for WeChat official account/miniprogram
  - H5 payment for mobile browser
  - App payment for native apps
- Environment based configuration
- Sandbox mode support

### In Progress
- Complete payment flow testing
- Admin configuration UI Polish
- Refund webhook handling

## [0.1.0] - 2026-03-26

### Added
- Project skeleton created
- composer.json configuration
- PSR-4 autoload setup
- Basic directory structure following Shopware 6 standards

## [Planned] - Future

### Upcoming
- Add logging for payment webhook events
- Add payment status webhook debugging tools
- Add unit tests
- Add documentation for multishop setup
- Add support for WeChat Pay red packets
- Add support for profit sharing
