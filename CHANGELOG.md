# Changelog

## 3.5.1 — 2026-12-18

- Require EasySMS ^3.5.1 so Guzzle resolves to security-patched versions (^7.19.1 or ^8.8.1).
- Run Composer security audits in every PHP / Laravel CI combination.
- No notification API changes from 3.5.0.

## 3.5.0 — 2026-12-14

This release aligns its version number with EasySMS 3.5.0 and includes breaking changes. Review the upgrade guide before updating.

### Requirements

- Require PHP ^8.4, Laravel 12 / 13, and EasySMS ^3.5.
- Drop support for older PHP and Laravel releases.

### Changed

- Inject EasySMS into the channel constructor; manually constructed channels must now receive an EasySMS instance.
- Use `easySms` as the recommended on-demand route name, with the previous channel-class route retained as a fallback.
- Support non-model notifiables, skip missing phone numbers, and return gateway responses to `NotificationSent`.
- Convert phone-number objects for the EasySMS 3.5 send boundary.
- Normalize empty gateway settings to `Config`, including runtime extensions and per-message settings.
- Disable gateways by default and load gateway selection and credentials from environment variables.
- Redact log messages by default. Logging no longer reports successful SMS delivery unless explicit development dry-run mode is enabled.
- Validate Winic responses and pass the gateway to message-content callbacks.

### Removed

- Remove the no-op `CouldNotSendNotification` exception wrapper. Original EasySMS exceptions propagate to the caller or queue worker.

### Validation

- Add Laravel Testbench integration tests and a PHP 8.4 / 8.5 × Laravel 12 / 13 CI matrix.
- Test configuration publishing, preservation of existing edits, cached configuration loading and sending in isolated Laravel application processes.
- Verify notification cancellation and per-message gateway selection.
- Exercise real database queues and Laravel workers for delayed retry, notification attempt limits, and `failed()` callbacks.

See [UPGRADING.md](UPGRADING.md) before upgrading an existing application.
