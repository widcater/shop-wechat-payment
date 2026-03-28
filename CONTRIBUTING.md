# Contributing

Contributions are welcome! Here's how you can help.

## Code of Conduct

By participating in this project, you agree to keep discussions constructive and respectful.

## How to Contribute

### Reporting Issues

- Check existing issues before creating a new one
- Include Shopware version, PHP version, and WeChat Pay configuration when reporting bugs
- Describe steps to reproduce the issue
- Include relevant error messages and logs

### Pull Requests

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/my-new-feature`
3. Make your changes
4. Follow Shopware coding standards
5. Commit your changes with clear commit messages
6. Push to your fork and open a pull request

### Development Setup

```bash
# Clone your fork
git clone https://github.com/[your-username]/shopware-wechat-payment.git
cd shopware-wechat-payment

# Install dependencies
composer install

# Run in your Shopware development environment
ln -s $(pwd) path/to/shopware/custom/plugins/
```

## Coding Guidelines

- Follow [Shopware Coding Standards](https://developer.shopware.com/docs/guides/faq/code-standard.html)
- Use PHPStan for static analysis
- Add proper PHPDoc comments for all classes and methods
- Keep compatibility with Shopware 6.4+, 6.5+ and 6.6+
- Use WeChat Pay API v3 exclusively (API v2 is not supported)

## Security

If you discover a security vulnerability, please email the maintainer directly instead of opening a public issue.

## License

By contributing, you agree that your contributions will be licensed under the MIT license.
