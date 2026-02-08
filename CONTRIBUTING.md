# Contributing to OpenUptime PHP Agent

Thanks for your interest in contributing to the OpenUptime PHP monitoring agent.

## Development Setup

1. Clone the repository:
   ```bash
   git clone https://github.com/openuptime/agent-php.git
   cd agent-php
   ```

2. Create a test configuration:
   ```bash
   cp openuptime.cfg.example openuptime.cfg
   ```

3. Set your test platform URL, server UUID, and API key in `openuptime.cfg`.

## Testing Changes

Run the agent manually:
```bash
php openuptime_agent.php
```

Enable debug mode in `openuptime.cfg` to see the JSON payload:
```ini
DEBUG=1
```

Check `openuptime_agent.log` for debug output.

## Coding Standards

- This agent targets PHP 5.4+ for maximum shared hosting compatibility.
- Do not use features introduced after PHP 5.4 (short array syntax `[]` is fine, but avoid generators, `finally`, etc.).
- Do not add external dependencies — this agent must run standalone without Composer.
- Keep the agent lightweight. It intentionally collects fewer metrics than the Linux/macOS/Windows agents.
- Do not add monitoring features beyond what the original PHP agent collects — use the full agents for comprehensive monitoring.
- Add comments for non-obvious logic, especially around `/proc` filesystem parsing.
- Preserve the existing retry logic (3 retries, exponential backoff: 5s, 15s, 45s).
- All HTTP requests must include the `Authorization: Bearer` header via cURL.

## Pull Request Process

1. Fork the repository and create a feature branch from `main`.
2. Make your changes following the coding standards above.
3. Test on a Linux host with PHP 5.4+ and the cURL extension enabled.
4. Write a clear commit message using conventional prefixes: `feat`, `fix`, `docs`, `refactor`, `chore`.
5. Open a pull request targeting `main` with a description of what changed and why.

## Upstream Sync

This agent is forked from [HetrixTools PHP Agent](https://github.com/hetrixtools/agent-php). When syncing upstream changes:

- Upstream changes are merged into a staging branch first.
- Conflicts in branding or URL handling are resolved in favor of OpenUptime's modifications.
- Document the upstream commit range in the CHANGELOG.

## Reporting Issues

Open an issue with:
- A clear title and description
- Steps to reproduce (for bugs)
- PHP version (`php -v`)
- Linux distribution and version
- Relevant log output

## License

By contributing, you agree that your contributions will be licensed under the project's MIT license.
