# Contributing to Flotille Bridge to Fluent

Thank you for looking. Flotille Bridge to Fluent is young, written with AI help, and I maintain it mostly alone: reviews from human developers are the most useful contribution right now.

## Ways to help

- **Review the code**: security, performance, accessibility, WordPress best practices, multisite edge cases. Open an issue describing what you found, with file and line.
- **Test on your setup**, especially what I do not test daily: single sites and subdomain networks, Nginx, object caches, many members and contacts, and the Fluent plugins (FluentCRM, FluentCommunity, FluentAffiliate, FluentCart, Fluent Forms) in versions and combinations I do not use.
- **Report bugs**: what you did, what you expected, what happened, WordPress and PHP versions, the Fluent plugins active (with versions), other active plugins, and anything in `debug.log`.
- **Suggest features**: open an issue first. The plugin adds only what the Fluent plugins and WordPress core lack, so the first question is often "can one of them already do this?".

**Security issues are never reported in public issues.** See [SECURITY.md](SECURITY.md).

## Before a pull request

Please open an issue first, so we can agree on the approach. Then:

- Target WordPress 7.2+ and PHP 8.4+.
- Never modify WordPress core or third-party plugins (the Fluent plugins included): hooks, filters and public APIs only.
- Follow the naming conventions (prefix `flotille_bridge_to_fluent`, `Flotille\Bridge_To_Fluent` namespace, `flotille-bridge-to-fluent` text domain).
- Every REST route through `Routes::rest()` with a policy (README, Security conventions).
- All user-facing strings translatable, US English, `sprintf` with numbered placeholders and `/* translators: */` comments.
- No external request without the site owner's opt-in; no telemetry; no new custom tables (the points table is the only one).
- Check capabilities on the target site for every cross-site action; nonces; sanitize input, escape output.

## Checks

Every pull request must pass the repository's CI (`.github/workflows/ci.yml`). [README.md](README.md) says what it runs and how to run the same checks locally.

## AI-assisted contributions

My own work is written with Claude Code and says so in each commit (`Co-Authored-By`). If you use AI tools, please say so in your pull request too. Either way, you are responsible for having read, run and understood what you submit.

## License

By contributing, you agree that your contribution is licensed under GPL-2.0-or-later, like the rest of the project.
